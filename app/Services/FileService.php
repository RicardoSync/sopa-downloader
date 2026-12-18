<?php
declare(strict_types=1);

namespace App\Services;

use App\Config\Env;
use App\DTO\FileDTO;
use InvalidArgumentException;

/**
 * Gestor de archivos sobre DOWNLOAD_DIR. Trabaja con rutas relativas ("isos/ubuntu.iso")
 * y nunca toca nada fuera de esa carpeta.
 */
final class FileService
{
    private const MAX_DEPTH = 6;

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

    /** Carpeta absoluta para una subcarpeta relativa (no tiene que existir todavía). */
    public function absolute(string $relative): string
    {
        $relative = self::sanitizePath($relative);
        return $relative === '' ? $this->dir : $this->dir . '/' . $relative;
    }

    /** Ruta relativa a DOWNLOAD_DIR de una ruta absoluta interna. */
    public function relative(string $absolute): string
    {
        return ltrim(substr($absolute, strlen($this->dir)), '/');
    }

    /**
     * Contenido de una carpeta: subcarpetas primero, luego archivos terminados.
     * Se ocultan los .aria2 y lo que aún tiene su .aria2 (descargas incompletas).
     * @return FileDTO[]
     */
    public function list(string $relative = ''): array
    {
        $base = $this->resolveDir($relative);
        $dirs = $files = [];
        foreach (new \DirectoryIterator($base) as $f) {
            if ($f->isDot() || $f->isLink()) {
                continue;
            }
            $name = $f->getFilename();
            if (str_starts_with($name, '.') || str_ends_with($name, '.aria2') || file_exists($f->getPathname() . '.aria2')) {
                continue;
            }
            $rel = $this->relative($f->getPathname());
            if ($f->isDir()) {
                $count = max(0, count(scandir($f->getPathname()) ?: []) - 2);
                $dirs[] = new FileDTO($name, $rel, 0, $f->getMTime(), true, $count);
            } elseif ($f->isFile()) {
                $files[] = new FileDTO($name, $rel, $f->getSize(), $f->getMTime());
            }
        }
        usort($dirs, fn(FileDTO $a, FileDTO $b) => strnatcasecmp($a->name, $b->name));
        usort($files, fn(FileDTO $a, FileDTO $b) => $b->modifiedAt <=> $a->modifiedAt);
        return [...$dirs, ...$files];
    }

    /** @return string[] todas las subcarpetas (relativas), para sugerirlas al agregar descargas */
    public function allFolders(): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        $it->setMaxDepth(self::MAX_DEPTH - 1);
        foreach ($it as $f) {
            if ($f->isDir() && !$f->isLink() && !file_exists($f->getPathname() . '.aria2')
                && !str_starts_with($f->getFilename(), '.')) {
                $out[] = $this->relative($f->getPathname());
            }
            if (count($out) >= 200) {
                break;
            }
        }
        sort($out, SORT_NATURAL | SORT_FLAG_CASE);
        return $out;
    }

    /** Carpeta existente dentro de DOWNLOAD_DIR ('' = raíz). */
    public function resolveDir(string $relative): string
    {
        $relative = self::sanitizePath($relative);
        if ($relative === '') {
            return $this->dir;
        }
        $real = realpath($this->dir . '/' . $relative);
        if ($real === false || !is_dir($real) || !$this->isInside($real)) {
            throw new InvalidArgumentException('La carpeta no existe');
        }
        return $real;
    }

    /** Archivo terminado dentro de DOWNLOAD_DIR. */
    public function resolve(string $relative): string
    {
        $relative = self::sanitizePath($relative);
        if ($relative === '' || str_ends_with($relative, '.aria2')) {
            throw new InvalidArgumentException('Nombre de archivo inválido');
        }
        $real = realpath($this->dir . '/' . $relative);
        if ($real === false || !is_file($real) || !$this->isInside($real)) {
            throw new InvalidArgumentException('El archivo no existe');
        }
        if (file_exists($real . '.aria2')) {
            throw new InvalidArgumentException('El archivo aún se está descargando');
        }
        return $real;
    }

    /** Borra un archivo o una carpeta completa (si no contiene descargas en curso). */
    public function delete(string $relative): void
    {
        $relative = self::sanitizePath($relative);
        if ($relative === '') {
            throw new InvalidArgumentException('No se puede borrar la carpeta raíz');
        }
        $real = realpath($this->dir . '/' . $relative);
        if ($real === false || !$this->isInside($real)) {
            throw new InvalidArgumentException('No existe');
        }
        if (is_dir($real) && !is_link($real)) {
            if ($this->containsActive($real)) {
                throw new InvalidArgumentException('La carpeta tiene descargas en curso');
            }
            $this->removeTree($real);
            return;
        }
        $this->resolve($relative); // valida que no esté descargándose
        if (!@unlink($real)) {
            throw new \RuntimeException('No se pudo borrar (¿permisos?)');
        }
    }

    public function mkdir(string $parent, string $name): string
    {
        $base = $this->resolveDir($parent);
        $name = self::sanitizeName($name);
        if ($name === '') {
            throw new InvalidArgumentException('Nombre de carpeta inválido');
        }
        $rel = ltrim($this->relative($base) . '/' . $name, '/');
        if (substr_count($rel, '/') >= self::MAX_DEPTH) {
            throw new InvalidArgumentException('Demasiados niveles de carpetas');
        }
        $path = $base . '/' . $name;
        if (file_exists($path)) {
            throw new InvalidArgumentException('Ya existe un archivo o carpeta con ese nombre');
        }
        if (!@mkdir($path, 02775)) {
            throw new \RuntimeException('No se pudo crear la carpeta (¿permisos?)');
        }
        return $rel;
    }

    /** SHA-256 de un archivo terminado (puede tardar en archivos grandes). */
    public function sha256(string $relative): string
    {
        $path = $this->resolve($relative);
        set_time_limit(0);
        return hash_file('sha256', $path);
    }

    /** Borra un archivo/carpeta parcial y su archivo de control .aria2 (al cancelar o por error). */
    public function deletePartial(?string $path): void
    {
        if (!$path) {
            return;
        }
        foreach ([$path . '.aria2', $path] as $p) {
            $real = realpath($p);
            if ($real === false || !$this->isInside($real)) {
                continue;
            }
            if (is_dir($real) && !is_link($real)) {
                $this->removeTree($real);
            } elseif (is_file($real)) {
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

    /** Limpia un nombre de archivo/carpeta propuesto por el usuario. */
    public static function sanitizeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', trim($name)));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = ltrim($name, '.');
        if (str_ends_with($name, '.aria2')) {
            $name .= '_';
        }
        return trim(mb_substr($name, 0, 200));
    }

    /** Limpia una ruta relativa: "a/../b//c" → "a/b/c" (sin .., sin segmentos vacíos ni ocultos). */
    public static function sanitizePath(string $path): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $seg) {
            $seg = self::sanitizeName($seg);
            if ($seg !== '' && $seg !== '.' && $seg !== '..') {
                $parts[] = $seg;
            }
        }
        if (count($parts) > self::MAX_DEPTH + 1) {
            throw new InvalidArgumentException('Demasiados niveles de carpetas');
        }
        return implode('/', $parts);
    }

    private function containsActive(string $dir): bool
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (str_ends_with($f->getFilename(), '.aria2')) {
                return true;
            }
        }
        return false;
    }

    private function removeTree(string $dir): void
    {
        if ($dir === $this->dir || !$this->isInside($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}
