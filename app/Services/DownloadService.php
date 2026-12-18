<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Env;
use App\DAO\DownloadDAO;
use App\DTO\DownloadDTO;
use InvalidArgumentException;

/**
 * Lógica de negocio de las descargas: habla con aria2 y mantiene MySQL sincronizado.
 */
final class DownloadService
{
    private const ARIA2_STATUS = [
        'active'   => DownloadDTO::ACTIVE,
        'waiting'  => DownloadDTO::QUEUED,
        'paused'   => DownloadDTO::PAUSED,
        'complete' => DownloadDTO::DONE,
        'error'    => DownloadDTO::ERROR,
        'removed'  => DownloadDTO::CANCELLED,
    ];

    public function __construct(
        private readonly DownloadDAO $dao = new DownloadDAO(),
        private readonly Aria2Client $aria2 = new Aria2Client(),
        private readonly UrlValidator $validator = new UrlValidator(),
        private readonly FileService $files = new FileService(),
        private readonly RemoteProbe $probe = new RemoteProbe(),
    ) {
    }

    /**
     * Rechaza la descarga si no cabe en disco dejando la reserva DISK_RESERVE_MB.
     * (aria2 preasigna el archivo completo, así que las activas ya están descontadas del espacio libre;
     *  solo se suman las que siguen en cola.)
     */
    private function assertFits(?int $size): void
    {
        if ($size === null) {
            return; // el servidor no informa tamaño: no se puede comprobar
        }
        $reserve = Env::int('DISK_RESERVE_MB', 512) * 1024 * 1024;
        $queued = 0;
        foreach ($this->dao->findTracked() as $d) {
            if ($d->status === DownloadDTO::QUEUED) {
                $queued += max(0, $d->totalBytes - $d->completedBytes);
            }
        }
        $available = $this->files->diskInfo()['free'] - $reserve - $queued;
        if ($size > $available) {
            throw new InvalidArgumentException(sprintf(
                'No hay espacio: el archivo pesa %s y solo hay %s disponibles (reserva de %s incluida).',
                \App\Core\View::bytes($size),
                \App\Core\View::bytes(max(0, $available)),
                \App\Core\View::bytes($reserve)
            ));
        }
    }

    /**
     * Agrega una descarga.
     * @throws InvalidArgumentException si la URL no es válida
     * @throws Aria2Exception si aria2 la rechaza o no está corriendo
     */
    public function add(int $userId, string $url, int $connections, ?string $fileName = null): DownloadDTO
    {
        $url = $this->validator->validate($url);
        $connections = max(1, min(16, $connections));
        $fileName = $fileName !== null ? FileService::sanitizeName($fileName) : null;
        $this->assertFits($this->probe->size($url));

        $gid = $this->aria2->addUri($url, $this->aria2Options($connections, $fileName ?: null));

        $dto = new DownloadDTO(
            id: null,
            userId: $userId,
            url: $url,
            gid: $gid,
            fileName: $fileName ?: null,
            maxConnections: $connections,
        );
        $dto->id = $this->dao->create($dto);
        return $dto;
    }

    /** @return DownloadDTO[] todas las descargas, con el estado actualizado desde aria2 */
    public function listAll(): array
    {
        $this->sync();
        return $this->dao->findAll();
    }

    /** Copia el estado de aria2 a MySQL para las descargas que siguen vivas. */
    public function sync(): void
    {
        $tracked = $this->dao->findTracked();
        if ($tracked === []) {
            return;
        }

        $statuses = $this->aria2->tellStatusMany(array_map(fn(DownloadDTO $d) => $d->gid, $tracked));

        foreach ($tracked as $d) {
            $s = $statuses[$d->gid] ?? null;
            if ($s === null) {
                $d->status = DownloadDTO::ERROR;
                $d->downloadSpeed = 0;
                $d->connections = 0;
                $d->errorMessage = 'aria2 ya no tiene esta descarga (¿se reinició?). Usa "Reintentar".';
            } else {
                $this->applyStatus($d, $s);
                // Error por falta de espacio: liberar el disco borrando el parcial preasignado
                if ($d->status === DownloadDTO::ERROR && $this->isDiskSpaceError($s)) {
                    $this->files->deletePartial($d->filePath);
                    $d->completedBytes = 0;
                    $d->errorMessage = 'Sin espacio en disco. Se borró el archivo parcial para liberar espacio.';
                }
            }
            $this->dao->update($d);

            // Las terminadas ya no necesitan ocupar memoria en aria2
            if ($s !== null && in_array($d->status, [DownloadDTO::DONE, DownloadDTO::CANCELLED], true)) {
                $this->tryRemoveResult($d->gid);
            }
        }
    }

    public function pause(int $id): void
    {
        $d = $this->getTracked($id);
        $this->aria2->pause($d->gid);
    }

    public function resume(int $id): void
    {
        $d = $this->get($id);
        if ($d->status !== DownloadDTO::PAUSED) {
            throw new InvalidArgumentException('La descarga no está pausada');
        }
        $this->aria2->unpause($d->gid);
    }

    /** Detiene la descarga y borra el archivo parcial. */
    public function cancel(int $id): void
    {
        $d = $this->getTracked($id);
        $this->sync(); // asegura tener file_path
        $d = $this->get($id);

        try {
            $this->aria2->forceRemove($d->gid);
            $this->waitUntilStopped($d->gid);
            $this->tryRemoveResult($d->gid);
        } catch (Aria2Exception $e) {
            if ($e->unreachable) {
                throw $e;
            }
        }

        $this->files->deletePartial($d->filePath);
        $d->status = DownloadDTO::CANCELLED;
        $d->downloadSpeed = 0;
        $d->connections = 0;
        $this->dao->update($d);
    }

    /** Vuelve a lanzar una descarga con error/cancelada; aria2 continúa desde el .aria2 si existe. */
    public function retry(int $id): void
    {
        $d = $this->get($id);
        if (!in_array($d->status, [DownloadDTO::ERROR, DownloadDTO::CANCELLED], true)) {
            throw new InvalidArgumentException('Solo se pueden reintentar descargas con error o canceladas');
        }
        if ($d->gid) {
            $this->tryRemoveResult($d->gid);
        }

        $d->gid = $this->aria2->addUri($d->url, $this->aria2Options($d->maxConnections, $d->fileName));
        $d->status = DownloadDTO::QUEUED;
        $d->errorMessage = null;
        $this->dao->update($d);
    }

    /** Quita la descarga del historial. Si estaba incompleta, borra también el parcial. */
    public function remove(int $id): void
    {
        $d = $this->get($id);
        if ($d->isTracked()) {
            throw new InvalidArgumentException('Cancela la descarga antes de quitarla');
        }
        if ($d->status !== DownloadDTO::DONE && $d->filePath && is_file($d->filePath . '.aria2')) {
            $this->files->deletePartial($d->filePath);
        }
        if ($d->gid) {
            $this->tryRemoveResult($d->gid);
        }
        $this->dao->delete($id);
    }

    public function clearFinished(): int
    {
        return $this->dao->clearFinished();
    }

    /** @return array{alive:bool,speed:int,active:int,waiting:int} */
    public function globalStat(): array
    {
        try {
            $s = $this->aria2->getGlobalStat();
            return [
                'alive'   => true,
                'speed'   => (int) $s['downloadSpeed'],
                'active'  => (int) $s['numActive'],
                'waiting' => (int) $s['numWaiting'],
            ];
        } catch (Aria2Exception) {
            return ['alive' => false, 'speed' => 0, 'active' => 0, 'waiting' => 0];
        }
    }

    // ── Internos ──────────────────────────────────────────

    private function aria2Options(int $connections, ?string $fileName): array
    {
        $opts = [
            'dir'                       => $this->files->directory(),
            'split'                     => $connections,
            'max-connection-per-server' => $connections,
            'min-split-size'            => '1M',
            'continue'                  => 'true',
        ];
        if ($fileName) {
            $opts['out'] = $fileName;
        }
        return $opts;
    }

    private function applyStatus(DownloadDTO $d, array $s): void
    {
        $d->status         = self::ARIA2_STATUS[$s['status']] ?? $d->status;
        $d->totalBytes     = (int) ($s['totalLength'] ?? 0);
        $d->completedBytes = (int) ($s['completedLength'] ?? 0);
        $d->downloadSpeed  = $d->status === DownloadDTO::ACTIVE ? (int) ($s['downloadSpeed'] ?? 0) : 0;
        $d->connections    = $d->status === DownloadDTO::ACTIVE ? (int) ($s['connections'] ?? 0) : 0;

        $path = $s['files'][0]['path'] ?? '';
        if ($path !== '') {
            $d->filePath = $path;
            $d->fileName = basename($path);
        }

        $d->errorMessage = $d->status === DownloadDTO::ERROR
            ? mb_substr(($s['errorMessage'] ?? '') ?: ('Código de error aria2: ' . ($s['errorCode'] ?? '?')), 0, 500)
            : null;
    }

    private function isDiskSpaceError(array $s): bool
    {
        // errorCode 9 = "no hay suficiente espacio"; fallocate reporta ENOSPC en el mensaje
        return ($s['errorCode'] ?? '') === '9'
            || stripos($s['errorMessage'] ?? '', 'No space left') !== false;
    }

    private function get(int $id): DownloadDTO
    {
        $d = $this->dao->findById($id);
        if ($d === null) {
            throw new InvalidArgumentException('La descarga no existe');
        }
        return $d;
    }

    private function getTracked(int $id): DownloadDTO
    {
        $d = $this->get($id);
        if (!$d->isTracked() || !$d->gid) {
            throw new InvalidArgumentException('La descarga ya no está en curso');
        }
        return $d;
    }

    private function waitUntilStopped(string $gid): void
    {
        for ($i = 0; $i < 20; $i++) {
            try {
                $s = $this->aria2->tellStatus($gid);
                if (in_array($s['status'], ['removed', 'complete', 'error'], true)) {
                    return;
                }
            } catch (Aria2Exception) {
                return;
            }
            usleep(100_000);
        }
    }

    private function tryRemoveResult(string $gid): void
    {
        try {
            $this->aria2->removeDownloadResult($gid);
        } catch (Aria2Exception) {
            // Ya no estaba en aria2: no pasa nada
        }
    }
}
