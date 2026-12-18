<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Env;
use App\Core\View;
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

    private const MAX_TORRENT_BYTES = 4 * 1024 * 1024;

    public function __construct(
        private readonly DownloadDAO $dao = new DownloadDAO(),
        private readonly Aria2Client $aria2 = new Aria2Client(),
        private readonly UrlValidator $validator = new UrlValidator(),
        private readonly FileService $files = new FileService(),
        private readonly RemoteProbe $probe = new RemoteProbe(),
        private readonly SettingsService $settings = new SettingsService(),
        private readonly NotificationService $notifier = new NotificationService(),
    ) {
    }

    /**
     * Agrega una descarga por URL (http/https/ftp) o enlace magnet.
     * @throws InvalidArgumentException si los datos no son válidos
     * @throws Aria2Exception si aria2 la rechaza o no está corriendo
     */
    public function add(
        int $userId,
        string $url,
        int $connections,
        ?string $fileName = null,
        ?string $subdir = null,
        int $speedLimitKb = 0,
        ?string $checksum = null,
    ): DownloadDTO {
        $url = $this->validator->validate($url);
        $isMagnet = str_starts_with(strtolower($url), 'magnet:');

        $dto = new DownloadDTO(
            id: null,
            userId: $userId,
            url: $url,
            kind: $isMagnet ? DownloadDTO::KIND_TORRENT : DownloadDTO::KIND_HTTP,
            fileName: $isMagnet ? null : (($fileName !== null ? FileService::sanitizeName($fileName) : '') ?: null),
            subdir: FileService::sanitizePath((string) $subdir) ?: null,
            maxConnections: max(1, min(16, $connections)),
            speedLimit: max(0, $speedLimitKb),
            checksum: $isMagnet ? null : self::normalizeChecksum($checksum),
        );

        if (!$isMagnet) {
            $this->assertFits($this->probe->size($url));
        }

        $dto->gid = $this->aria2->addUri($url, $this->aria2Options($dto));
        $dto->id = $this->dao->create($dto);
        $this->notifier->downloadEvent($dto, 'added');
        return $dto;
    }

    /** Agrega un archivo .torrent subido. */
    public function addTorrent(int $userId, string $binary, ?string $subdir = null, int $speedLimitKb = 0): DownloadDTO
    {
        if ($binary === '' || strlen($binary) > self::MAX_TORRENT_BYTES) {
            throw new InvalidArgumentException('El .torrent está vacío o es demasiado grande (máx. 4 MB)');
        }
        if ($binary[0] !== 'd' || !str_contains($binary, '4:info')) {
            throw new InvalidArgumentException('El archivo no parece un .torrent válido');
        }

        $stored = sha1($binary) . '.torrent';
        $dir = self::torrentDir();
        if (!is_file("{$dir}/{$stored}") && file_put_contents("{$dir}/{$stored}", $binary) === false) {
            throw new \RuntimeException('No se pudo guardar el .torrent (¿permisos en storage/torrents?)');
        }

        $dto = new DownloadDTO(
            id: null,
            userId: $userId,
            url: 'torrent:' . $stored,
            kind: DownloadDTO::KIND_TORRENT,
            subdir: FileService::sanitizePath((string) $subdir) ?: null,
            speedLimit: max(0, $speedLimitKb),
        );
        $dto->gid = $this->aria2->addTorrent($binary, $this->aria2Options($dto));
        $dto->id = $this->dao->create($dto);
        $this->notifier->downloadEvent($dto, 'added');
        return $dto;
    }

    /** Copia el estado de aria2 a MySQL para las descargas que siguen vivas. */
    public function sync(): void
    {
        $this->settings->ensureApplied();

        $tracked = $this->dao->findTracked();
        if ($tracked === []) {
            return;
        }

        $statuses = $this->aria2->tellStatusMany(array_map(fn(DownloadDTO $d) => $d->gid, $tracked));

        foreach ($tracked as $d) {
            $s = $statuses[$d->gid] ?? null;
            $finishedGid = null;

            if ($s === null) {
                $d->status = DownloadDTO::ERROR;
                $d->downloadSpeed = 0;
                $d->connections = 0;
                $d->errorMessage = 'aria2 ya no tiene esta descarga (¿se reinició?). Usa "Reintentar".';
            } elseif ($s['status'] === 'complete' && !empty($s['followedBy'])) {
                // Magnet o URL .torrent: terminó la fase de metadatos y aria2 creó la descarga real
                $finishedGid = $d->gid;
                $d->gid = $s['followedBy'][0];
                $d->kind = DownloadDTO::KIND_TORRENT;
                $d->status = DownloadDTO::QUEUED;
                $d->totalBytes = $d->completedBytes = $d->downloadSpeed = $d->connections = 0;
                $d->errorMessage = null;
                if ($d->speedLimit > 0) {
                    $this->tryChangeOption($d->gid, ['max-download-limit' => SettingsService::limit($d->speedLimit)]);
                }
            } else {
                $this->applyStatus($d, $s);
                if ($d->status === DownloadDTO::ERROR && $this->isDiskSpaceError($s)) {
                    // Liberar el disco borrando el parcial preasignado
                    $this->files->deletePartial($d->filePath);
                    $d->completedBytes = 0;
                    $d->errorMessage = 'Sin espacio en disco. Se borró el archivo parcial para liberar espacio.';
                }
                if (in_array($d->status, [DownloadDTO::DONE, DownloadDTO::CANCELLED], true)) {
                    $finishedGid = $d->gid;
                }
            }
            $this->dao->update($d);

            if (in_array($d->status, [DownloadDTO::DONE, DownloadDTO::ERROR], true)) {
                $this->notifier->downloadEvent($d, $d->status);
            }

            // Las terminadas ya no necesitan ocupar memoria en aria2
            if ($finishedGid !== null) {
                $this->tryRemoveResult($finishedGid);
            }
        }
    }

    public function pause(int $id): void
    {
        $this->aria2->pause($this->getTracked($id)->gid);
    }

    public function resume(int $id): void
    {
        $d = $this->get($id);
        if ($d->status !== DownloadDTO::PAUSED) {
            throw new InvalidArgumentException('La descarga no está pausada');
        }
        $this->aria2->unpause($d->gid);
    }

    /** Límite de velocidad de una descarga en KB/s (0 = sin límite). Se aplica en caliente. */
    public function setLimit(int $id, int $kb): void
    {
        if ($kb < 0 || $kb > 10_000_000) {
            throw new InvalidArgumentException('Límite fuera de rango');
        }
        $d = $this->getTracked($id);
        $this->aria2->changeOption($d->gid, ['max-download-limit' => SettingsService::limit($kb)]);
        $d->speedLimit = $kb;
        $this->dao->update($d);
    }

    /** Detiene la descarga y borra lo descargado. */
    public function cancel(int $id): void
    {
        $this->getTracked($id);
        $this->sync(); // asegura tener file_path
        $d = $this->get($id);

        if ($d->gid) {
            try {
                $this->aria2->forceRemove($d->gid);
                $this->waitUntilStopped($d->gid);
                $this->tryRemoveResult($d->gid);
            } catch (Aria2Exception $e) {
                if ($e->unreachable) {
                    throw $e;
                }
            }
        }

        $this->files->deletePartial($d->filePath);
        $d->status = DownloadDTO::CANCELLED;
        $d->downloadSpeed = 0;
        $d->connections = 0;
        $this->dao->update($d);
        $this->notifier->downloadEvent($d, 'cancelled');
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

        if (str_starts_with($d->url, 'torrent:')) {
            $file = self::torrentDir() . '/' . basename(substr($d->url, 8));
            if (!is_file($file)) {
                throw new InvalidArgumentException('El .torrent original ya no existe; súbelo de nuevo');
            }
            $d->gid = $this->aria2->addTorrent((string) file_get_contents($file), $this->aria2Options($d));
        } else {
            $d->gid = $this->aria2->addUri($d->url, $this->aria2Options($d));
        }
        $d->status = DownloadDTO::QUEUED;
        $d->errorMessage = null;
        $this->dao->update($d);
        $this->notifier->downloadEvent($d, 'retry');
    }

    /** Quita la descarga del historial. Si estaba incompleta, borra también el parcial. */
    public function remove(int $id): void
    {
        $d = $this->get($id);
        if ($d->isTracked()) {
            throw new InvalidArgumentException('Cancela la descarga antes de quitarla');
        }
        if ($d->status !== DownloadDTO::DONE && $d->filePath && file_exists($d->filePath . '.aria2')) {
            $this->files->deletePartial($d->filePath);
        }
        if ($d->gid) {
            $this->tryRemoveResult($d->gid);
        }
        $this->dao->delete($id);
        $this->cleanupTorrentFile($d->url);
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

    /** Valida un SHA-256 en hex; null si viene vacío. */
    public static function normalizeChecksum(?string $checksum): ?string
    {
        $checksum = strtolower(trim((string) $checksum));
        if ($checksum === '') {
            return null;
        }
        if (!preg_match('/^[a-f0-9]{64}$/', $checksum)) {
            throw new InvalidArgumentException('El SHA-256 debe tener 64 caracteres hexadecimales');
        }
        return $checksum;
    }

    // ── Internos ──────────────────────────────────────────

    private function aria2Options(DownloadDTO $d): array
    {
        $opts = [
            'dir'      => $this->files->absolute((string) $d->subdir),
            'continue' => 'true',
        ];
        if ($d->speedLimit > 0) {
            $opts['max-download-limit'] = SettingsService::limit($d->speedLimit);
        }
        if ($d->kind === DownloadDTO::KIND_TORRENT || str_starts_with($d->url, 'magnet:')) {
            return $opts + $this->settings->torrentOptions();
        }

        $opts += [
            'split'                     => $d->maxConnections,
            'max-connection-per-server' => $d->maxConnections,
            'min-split-size'            => '1M',
        ];
        if ($d->fileName) {
            $opts['out'] = $d->fileName;
        }
        if ($d->checksum) {
            // aria2 verifica el archivo al terminar; si no coincide, la descarga queda en error
            $opts['checksum'] = 'sha-256=' . $d->checksum;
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

        $btName = $s['bittorrent']['info']['name'] ?? '';
        $path   = $s['files'][0]['path'] ?? '';
        if ($btName !== '' && !empty($s['dir'])) {
            // Torrent: puede ser una carpeta con varios archivos
            $d->kind = DownloadDTO::KIND_TORRENT;
            $d->filePath = rtrim($s['dir'], '/') . '/' . $btName;
            $d->fileName = $btName;
        } elseif ($path !== '' && !str_starts_with($path, '[METADATA]')) {
            $d->filePath = $path;
            $d->fileName = basename($path);
        }

        if ($d->status === DownloadDTO::ERROR) {
            $code = (string) ($s['errorCode'] ?? '');
            $msg = $code === '32'
                ? 'El SHA-256 no coincide: el archivo descargado está dañado o no es el esperado.'
                : (($s['errorMessage'] ?? '') ?: "Código de error aria2: {$code}");
            $d->errorMessage = mb_substr($msg, 0, 500);
        } else {
            $d->errorMessage = null;
        }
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
                View::bytes($size),
                View::bytes(max(0, $available)),
                View::bytes($reserve)
            ));
        }
    }

    private function isDiskSpaceError(array $s): bool
    {
        // errorCode 9 = "no hay suficiente espacio"; fallocate reporta ENOSPC en el mensaje
        return ($s['errorCode'] ?? '') === '9'
            || stripos($s['errorMessage'] ?? '', 'No space left') !== false;
    }

    private static function torrentDir(): string
    {
        $dir = BASE_PATH . '/storage/torrents';
        if (!is_dir($dir)) {
            @mkdir($dir, 02775, true);
        }
        return $dir;
    }

    private function cleanupTorrentFile(string $url): void
    {
        if (str_starts_with($url, 'torrent:') && $this->dao->countByUrl($url) === 0) {
            @unlink(self::torrentDir() . '/' . basename(substr($url, 8)));
        }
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

    private function tryChangeOption(string $gid, array $options): void
    {
        try {
            $this->aria2->changeOption($gid, $options);
        } catch (Aria2Exception) {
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
