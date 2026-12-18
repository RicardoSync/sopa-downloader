<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Services\FileService;
use InvalidArgumentException;

final class FileController extends Controller
{
    public function index(): void
    {
        $this->requireAuth();
        $files = new FileService();
        $path = FileService::sanitizePath((string) ($_GET['path'] ?? ''));

        try {
            $items = $files->list($path);
        } catch (InvalidArgumentException $e) {
            $this->flash('warning', $e->getMessage());
            $this->redirect('files/index');
        }

        $this->view('files/index', [
            'title' => 'Archivos',
            'items' => $items,
            'path'  => $path,
            'disk'  => $files->diskInfo(),
            'dir'   => $files->directory(),
        ]);
    }

    /** Entrega el archivo al navegador. Soporta Range para que el navegador pueda reanudar. */
    public function download(): void
    {
        $this->requireAuth();
        session_write_close();

        try {
            $path = (new FileService())->resolve((string) ($_GET['path'] ?? $_GET['name'] ?? ''));
        } catch (InvalidArgumentException $e) {
            http_response_code(404);
            exit($e->getMessage());
        }

        $size  = filesize($path);
        $start = 0;
        $end   = $size - 1;

        if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'], $m)) {
            if ($m[1] === '' && $m[2] !== '') {          // bytes=-500 (últimos 500)
                $start = max(0, $size - (int) $m[2]);
            } else {
                $start = (int) $m[1];
                $end   = $m[2] !== '' ? min((int) $m[2], $size - 1) : $end;
            }
            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header("Content-Range: bytes */{$size}");
                exit;
            }
            http_response_code(206);
            header("Content-Range: bytes {$start}-{$end}/{$size}");
        }

        $name = basename($path);
        $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);

        set_time_limit(0);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . ($end - $start + 1));
        header('Accept-Ranges: bytes');
        header("Content-Disposition: attachment; filename=\"{$fallback}\"; filename*=UTF-8''" . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');

        $fp = fopen($path, 'rb');
        fseek($fp, $start);
        $remaining = $end - $start + 1;
        while ($remaining > 0 && !feof($fp) && !connection_aborted()) {
            $chunk = fread($fp, (int) min(1024 * 1024, $remaining));
            if ($chunk === false) {
                break;
            }
            echo $chunk;
            flush();
            $remaining -= strlen($chunk);
        }
        fclose($fp);
        exit;
    }

    /** POST: borra un archivo o una carpeta completa. */
    public function delete(): void
    {
        $this->requireAuth();
        $this->requirePost();
        $rel = (string) ($_POST['path'] ?? '');
        try {
            (new FileService())->delete($rel);
            $this->flash('success', 'Borrado: ' . basename($rel));
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        $this->redirect('files/index', ['path' => $this->parentOf($rel)]);
    }

    /** POST: crea una carpeta dentro de la carpeta actual. */
    public function mkdir(): void
    {
        $this->requireAuth();
        $this->requirePost();
        $parent = (string) ($_POST['parent'] ?? '');
        try {
            $rel = (new FileService())->mkdir($parent, (string) ($_POST['name'] ?? ''));
            $this->flash('success', 'Carpeta creada: ' . $rel);
        } catch (\Throwable $e) {
            $this->flash('danger', $e->getMessage());
        }
        $this->redirect('files/index', ['path' => FileService::sanitizePath($parent)]);
    }

    /** POST JSON {path}: calcula el SHA-256 de un archivo. */
    public function hash(): void
    {
        $this->requireAuth();
        $this->requirePost();
        session_write_close();
        try {
            $hash = (new FileService())->sha256((string) ($this->input()['path'] ?? ''));
            $this->json(['ok' => true, 'sha256' => $hash]);
        } catch (InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    private function parentOf(string $rel): string
    {
        $rel = FileService::sanitizePath($rel);
        $parent = dirname($rel);
        return $parent === '.' ? '' : $parent;
    }
}
