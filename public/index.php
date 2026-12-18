<?php
declare(strict_types=1);

/**
 * Front controller: todas las peticiones entran por aquí.
 * Rutas: index.php?r=controlador/accion
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Router;

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

Auth::startSession();

try {
    (new Router())->dispatch((string) ($_GET['r'] ?? ''));
} catch (\Throwable $e) {
    error_log('[sopa] ' . $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo App\Config\Env::bool('APP_DEBUG')
        ? '<pre>' . htmlspecialchars((string) $e) . '</pre>'
        : 'Error interno. Revisa el log de Apache.';
}
