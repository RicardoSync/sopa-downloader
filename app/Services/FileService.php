<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Env;
use App\DTO\FileDTO;
use InvalidArgumentException;

/**
 * Gestor de archivos sobre DOWNLOAD_DIR. Nunca toca nada fuera de esa carpeta.
 */
final class FileService
{
    private string $dir;

    public function __construct(?string $dir = null)
    {
        $dir = $dir ?? Env::get('DOWNLOAD_DIR', BASE_PATH . '/storage/downloads');
        $real = realpath($dir);
        if ($real === false || !is_dir($real)) {
            throw new \RuntimeException("La carpeta de descargas no existe: {$dir}");
        }
        $this->dir = $real;
    }

    public function directory(): string
    {
        return $this->dir;
    }

    /**
     * Archivos terminados (se ocultan los .aria2 y los que aún tienen su .aria2 = incompletos).
     * @return FileDTO[]
     */
    public function list(): array
    {
        $files = [];
        foreach (new \DirectoryIterator($this->dir) as $f) {
            if (!$f->isFile() || $f->isDot()) {
                continue;
            }
            $name = $f->getFilename();
            if (str_ends_with($name, '.aria2') || is_file($f->getPathname() . '.aria2')) {
                continue;
            }
            $files[] = new FileDTO($name, $f->getSize(), $f->getMTime());
        }
        usort($files, fn(FileDTO $a, FileDTO $b) => $b->modifiedAt <=> $a->modifiedAt);
        return $files;
    }

    /** Devuelve la ruta absoluta de un archivo terminado, validando que esté dentro de la carpeta. */
    public function resolve(string $name): string
    {
        $name = basename($name);
        if ($name === '' || $name === '.' || $name === '..' || str_ends_with($name, '.aria2')) {
            throw new InvalidArgumentException('Nombre de archivo inválido');
        }
        $path = $this->dir . DIRECTORY_SEPARATOR . $name;
        $real = realpath($path);
        if ($real === false || !is_file($real) || !$this->isInside($real)) {
            throw new InvalidArgumentException('El archivo no existe');
        }
        if (is_file($real . '.aria2')) {
            throw new InvalidArgumentException('El archivo aún se está descargando');
        }
        return $real;
    }

    public function delete(string $name): void
    {
        $path = $this->resolve($name);
        if (!@unlink($path)) {
            throw new \RuntimeException('No se pudo borrar el archivo (¿permisos?)');
        }
    }

    /** Borra un archivo parcial y su archivo de control .aria2 (usado al cancelar). */
    public function deletePartial(?string $path): void
    {
        if (!$path) {
            return;
        }
        foreach ([$path, $path . '.aria2'] as $p) {
            $real = realpath($p);
            if ($real !== false && is_file($real) && $this->isInside($real)) {
                @unlink($real);
            }
        }
    }

    public function isInside(string $realPath): bool
    {
        return str_starts_with($realPath, $this->dir . DIRECTORY_SEPARATOR);
    }

    /** @return array{free:int,total:int,used:int,percent:float} */
    public function diskInfo(): array
    {
        $free  = (int) (@disk_free_space($this->dir) ?: 0);
        $total = (int) (@disk_total_space($this->dir) ?: 0);
        $used  = max(0, $total - $free);
        return [
            'free'    => $free,
            'total'   => $total,
            'used'    => $used,
            'percent' => $total > 0 ? round($used * 100 / $total, 1) : 0.0,
        ];
    }

    /** Limpia un nombre de archivo propuesto por el usuario. */
    public static function sanitizeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', trim($name)));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = ltrim($name, '.');
        if (str_ends_with($name, '.aria2')) {
            $name .= '_';
        }
        return mb_substr($name, 0, 200);
    }
}
