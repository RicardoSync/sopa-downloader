<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Env;
use App\Core\Controller;
use App\DAO\DownloadDAO;
use App\DTO\DownloadDTO;
use App\Services\Aria2Exception;
use App\Services\DownloadService;
use App\Services\FileService;
use App\Services\NetworkService;
use InvalidArgumentException;

final class DownloadController extends Controller
{
    private const MAX_URLS_PER_REQUEST = 50;

    public function index(): void
    {
        $this->requireAuth();
        $this->view('downloads/index', [
            'title'              => 'Descargas',
            'defaultConnections' => max(1, min(16, Env::int('DEFAULT_CONNECTIONS', 16))),
            'folders'            => (new FileService())->allFolders(),
        ]);
    }

    /** GET JSON: lista de descargas + estado global (lo consulta el frontend cada segundo). */
    public function list(): void
    {
        $this->requireAuth();
        session_write_close(); // no bloquear otras peticiones de la misma sesión

        $service = new DownloadService();
        $warning = null;
        try {
            $service->sync();
        } catch (Aria2Exception $e) {
            $warning = $e->unreachable
                ? 'aria2 no está corriendo. Las descargas no avanzarán hasta que lo inicies.'
                : $e->getMessage();
        }

        $this->json([
            'ok'        => true,
            'warning'   => $warning,
            'stat'      => $service->globalStat(),
            'disk'      => (new FileService())->diskInfo(),
            'net'       => (new NetworkService())->snapshot(),
            'downloads' => array_map(fn(DownloadDTO $d) => $d->toArray(), (new DownloadDAO())->findAll()),
        ]);
    }

    /**
     * POST JSON {urls: "una por línea", connections, file_name, subdir, speed_limit, checksum}
     * Acepta http/https/ftp y enlaces magnet.
     */
    public function add(): void
    {
        $userId = $this->requireAuth();
        $this->requirePost();

        $in = $this->input();
        $urls = preg_split('/\R+/', trim((string) ($in['urls'] ?? ''))) ?: [];
        $urls = array_values(array_unique(array_filter(array_map('trim', $urls))));
        $connections = (int) ($in['connections'] ?? Env::int('DEFAULT_CONNECTIONS', 16));
        $fileName = trim((string) ($in['file_name'] ?? ''));
        $checksum = trim((string) ($in['checksum'] ?? ''));
        $subdir = (string) ($in['subdir'] ?? '');
        $limit = max(0, (int) ($in['speed_limit'] ?? 0));

        if ($urls === []) {
            $this->json(['ok' => false, 'error' => 'Escribe al menos un enlace'], 422);
            return;
        }
        if (count($urls) > self::MAX_URLS_PER_REQUEST) {
            $this->json(['ok' => false, 'error' => 'Máximo ' . self::MAX_URLS_PER_REQUEST . ' enlaces a la vez'], 422);
            return;
        }
        // Nombre y SHA-256 solo tienen sentido con un único enlace
        $single = count($urls) === 1;
        if (!$single && $checksum !== '') {
            $this->json(['ok' => false, 'error' => 'El SHA-256 solo se puede usar con un único enlace'], 422);
            return;
        }

        $service = new DownloadService();
        $results = [];
        foreach ($urls as $url) {
            try {
                $d = $service->add(
                    $userId, $url, $connections,
                    fileName: $single && $fileName !== '' ? $fileName : null,
                    subdir: $subdir,
                    speedLimitKb: $limit,
                    checksum: $single ? $checksum : null,
                );
                $results[] = ['url' => $url, 'ok' => true, 'id' => $d->id];
            } catch (InvalidArgumentException $e) {
                $results[] = ['url' => $url, 'ok' => false, 'error' => $e->getMessage()];
            } catch (Aria2Exception $e) {
                $results[] = ['url' => $url, 'ok' => false, 'error' => $this->aria2Error($e)];
            }
        }

        $added = count(array_filter($results, fn($r) => $r['ok']));
        $this->json(['ok' => $added > 0, 'added' => $added, 'results' => $results], $added > 0 ? 200 : 422);
    }

    /** POST multipart: torrents[] (uno o varios .torrent), subdir, speed_limit */
    public function torrent(): void
    {
        $userId = $this->requireAuth();
        $this->requirePost();

        $uploads = $this->normalizeUploads($_FILES['torrents'] ?? null);
        if ($uploads === []) {
            $this->json(['ok' => false, 'error' => 'Selecciona al menos un archivo .torrent'], 422);
            return;
        }

        $service = new DownloadService();
        $subdir = (string) ($_POST['subdir'] ?? '');
        $limit = max(0, (int) ($_POST['speed_limit'] ?? 0));
        $results = [];
        foreach ($uploads as $u) {
            try {
                if ($u['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($u['tmp_name'])) {
                    throw new InvalidArgumentException('Error al subir el archivo');
                }
                $d = $service->addTorrent($userId, (string) file_get_contents($u['tmp_name']), $subdir, $limit);
                $results[] = ['url' => $u['name'], 'ok' => true, 'id' => $d->id];
            } catch (InvalidArgumentException $e) {
                $results[] = ['url' => $u['name'], 'ok' => false, 'error' => $e->getMessage()];
            } catch (Aria2Exception $e) {
                $results[] = ['url' => $u['name'], 'ok' => false, 'error' => $this->aria2Error($e)];
            }
        }

        $added = count(array_filter($results, fn($r) => $r['ok']));
        $this->json(['ok' => $added > 0, 'added' => $added, 'results' => $results], $added > 0 ? 200 : 422);
    }

    /** POST JSON {id, op: pause|resume|cancel|retry|remove|limit, value?} */
    public function action(): void
    {
        $this->requireAuth();
        $this->requirePost();

        $in = $this->input();
        $id = (int) ($in['id'] ?? 0);
        $op = (string) ($in['op'] ?? '');
        $service = new DownloadService();

        try {
            match ($op) {
                'pause'  => $service->pause($id),
                'resume' => $service->resume($id),
                'cancel' => $service->cancel($id),
                'retry'  => $service->retry($id),
                'remove' => $service->remove($id),
                'limit'  => $service->setLimit($id, (int) ($in['value'] ?? 0)),
                default  => throw new InvalidArgumentException('Acción desconocida'),
            };
            $this->json(['ok' => true]);
        } catch (InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (Aria2Exception $e) {
            $this->json(['ok' => false, 'error' => $this->aria2Error($e)], 502);
        }
    }

    /** POST: borra del historial las terminadas y canceladas (los archivos se conservan). */
    public function clear(): void
    {
        $this->requireAuth();
        $this->requirePost();
        $n = (new DownloadService())->clearFinished();
        $this->json(['ok' => true, 'removed' => $n]);
    }

    private function aria2Error(Aria2Exception $e): string
    {
        return $e->unreachable ? 'aria2 no está corriendo' : 'aria2: ' . $e->getMessage();
    }

    /** $_FILES['x'] con múltiples archivos → lista de arrays por archivo. */
    private function normalizeUploads(?array $f): array
    {
        if (!$f || !isset($f['name'])) {
            return [];
        }
        if (!is_array($f['name'])) {
            return [$f];
        }
        $out = [];
        foreach (array_keys($f['name']) as $i) {
            $out[] = [
                'name'     => (string) $f['name'][$i],
                'tmp_name' => (string) $f['tmp_name'][$i],
                'error'    => (int) $f['error'][$i],
            ];
        }
        return array_slice($out, 0, 20);
    }
}
