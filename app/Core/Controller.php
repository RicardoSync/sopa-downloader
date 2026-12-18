<?php
declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    protected function view(string $template, array $data = [], ?string $layout = 'layout'): void
    {
        View::render($template, $data, $layout);
    }

    protected function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    protected function redirect(string $route, array $params = []): void
    {
        header('Location: ' . View::url($route, $params));
        exit;
    }

    protected function flash(string $type, string $message): void
    {
        $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
    }

    protected function isPost(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    protected function wantsJson(): bool
    {
        return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
            || isset($_SERVER['HTTP_X_CSRF_TOKEN']);
    }

    protected function requireAuth(): int
    {
        if (!Auth::check()) {
            if ($this->wantsJson()) {
                $this->json(['ok' => false, 'error' => 'Sesión expirada, vuelve a entrar'], 401);
                exit;
            }
            $this->redirect('auth/login');
        }
        return Auth::id();
    }

    /** Exige POST con token CSRF válido. */
    protected function requirePost(): void
    {
        if (!$this->isPost()) {
            http_response_code(405);
            exit('Método no permitido');
        }
        if (!Csrf::valid(Csrf::fromRequest())) {
            if ($this->wantsJson()) {
                $this->json(['ok' => false, 'error' => 'Token CSRF inválido, recarga la página'], 419);
                exit;
            }
            http_response_code(419);
            exit('Token CSRF inválido, recarga la página');
        }
    }

    /** Cuerpo JSON de la petición (fetch) mezclado con $_POST. */
    protected function input(): array
    {
        static $data = null;
        if ($data === null) {
            $raw = file_get_contents('php://input') ?: '';
            $json = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') ? json_decode($raw, true) : null;
            $data = is_array($json) ? $json + $_POST : $_POST;
        }
        return $data;
    }
}
