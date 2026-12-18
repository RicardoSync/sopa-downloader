<?php
declare(strict_types=1);

namespace App\Core;

final class View
{
    /** Renderiza una vista dentro del layout. */
    public static function render(string $template, array $data = [], ?string $layout = 'layout'): void
    {
        $content = self::capture($template, $data);
        if ($layout === null) {
            echo $content;
            return;
        }
        echo self::capture($layout, $data + ['content' => $content]);
    }

    private static function capture(string $template, array $data): string
    {
        $file = BASE_PATH . '/app/Views/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("Vista no encontrada: {$template}");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }

    /** Escapa texto para HTML. */
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Ruta web donde vive public/ (ej. "/sopa"), calculada a partir del script actual. */
    public static function basePath(): string
    {
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        return rtrim($dir, '/');
    }

    /** URL a una ruta de la app: url('files/download', ['name' => 'x.iso']) */
    public static function url(string $route, array $params = []): string
    {
        $query = http_build_query(['r' => $route] + $params);
        return self::basePath() . '/index.php?' . $query;
    }

    public static function asset(string $path): string
    {
        $file = BASE_PATH . '/public/assets/' . $path;
        $v = is_file($file) ? filemtime($file) : 0;
        return self::basePath() . '/assets/' . $path . '?v=' . $v;
    }

    public static function bytes(int|float $bytes, int $decimals = 1): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }
        return number_format($bytes, $i === 0 ? 0 : $decimals) . ' ' . $units[$i];
    }
}
