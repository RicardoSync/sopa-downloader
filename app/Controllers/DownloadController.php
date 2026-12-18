<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Env;
use App\DAO\DownloadDAO;
use App\Core\Controller;
use App\DTO\DownloadDTO;
use App\Services\Aria2Exception;
use App\Services\DownloadService;
use App\Services\FileService;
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

        $disk = (new FileService())->diskInfo();
        $this->json([
            'ok'        => true,
            'warning'   => $warning,
            'stat'      => $service->globalStat(),
            'disk'      => $disk,
            'downloads' => array_map(fn(DownloadDTO $d) => $d->toArray(), (new DownloadDAO())->findAll()),
        ]);
    }

    /** POST JSON {urls: "una por línea", connections: 16, file_name: ""} */
    public function add(): void
    {
        $userId = $this->requireAuth();
        $this->requirePost();

        $in = $this->input();
        $urls = preg_split('/\R+/', trim((string) ($in['urls'] ?? ''))) ?: [];
        $urls = array_values(array_unique(array_filter(array_map('trim', $urls))));
        $connections = (int) ($in['connections'] ?? Env::int('DEFAULT_CONNECTIONS', 16));
        $fileName = trim((string) ($in['file_name'] ?? ''));

        if ($urls === []) {
            $this->json(['ok' => false, 'error' => 'Escribe al menos una URL'], 422);
            return;
        }
        if (count($urls) > self::MAX_URLS_PER_REQUEST) {
            $this->json(['ok' => false, 'error' => 'Máximo ' . self::MAX_URLS_PER_REQUEST . ' URLs a la vez'], 422);
            return;
        }

        // El nombre personalizado solo tiene sentido con una URL
        $fileName = count($urls) === 1 && $fileName !== '' ? $fileName : null;

        $service = new DownloadService();
        $results = [];
        foreach ($urls as $url) {
            try {
                $d = $service->add($userId, $url, $connections, $fileName);
                $results[] = ['url' => $url, 'ok' => true, 'id' => $d->id];
            } catch (InvalidArgumentException $e) {
                $results[] = ['url' => $url, 'ok' => false, 'error' => $e->getMessage()];
            } catch (Aria2Exception $e) {
                $msg = $e->unreachable ? 'aria2 no está corriendo' : 'aria2: ' . $e->getMessage();
                $results[] = ['url' => $url, 'ok' => false, 'error' => $msg];
            }
        }

        $added = count(array_filter($results, fn($r) => $r['ok']));
        $this->json(['ok' => $added > 0, 'added' => $added, 'results' => $results], $added > 0 ? 200 : 422);
    }

    /** POST JSON {id, op: pause|resume|cancel|retry|remove} */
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
                default  => throw new InvalidArgumentException('Acción desconocida'),
            };
            $this->json(['ok' => true]);
        } catch (InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (Aria2Exception $e) {
            $msg = $e->unreachable ? 'aria2 no está corriendo' : 'aria2: ' . $e->getMessage();
            $this->json(['ok' => false, 'error' => $msg], 502);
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
}
