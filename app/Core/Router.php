<?php
declare(strict_types=1);

namespace App\Core;

use App\Controllers\AccountController;
use App\Controllers\AuthController;
use App\Controllers\DownloadController;
use App\Controllers\FileController;
use App\Controllers\SettingsController;

/**
 * Enrutador por parámetro ?r=controlador/accion (no necesita mod_rewrite).
 */
final class Router
{
    private const ROUTES = [
        'auth/login'          => [AuthController::class, 'login'],
        'auth/logout'         => [AuthController::class, 'logout'],

        'downloads/index'     => [DownloadController::class, 'index'],
        'downloads/list'      => [DownloadController::class, 'list'],
        'downloads/add'       => [DownloadController::class, 'add'],
        'downloads/torrent'   => [DownloadController::class, 'torrent'],
        'downloads/action'    => [DownloadController::class, 'action'],
        'downloads/clear'     => [DownloadController::class, 'clear'],

        'files/index'         => [FileController::class, 'index'],
        'files/download'      => [FileController::class, 'download'],
        'files/delete'        => [FileController::class, 'delete'],
        'files/mkdir'         => [FileController::class, 'mkdir'],
        'files/hash'          => [FileController::class, 'hash'],

        'settings/index'      => [SettingsController::class, 'index'],
        'settings/save'       => [SettingsController::class, 'save'],
        'settings/telegram'   => [SettingsController::class, 'telegram'],
        'settings/tgtest'     => [SettingsController::class, 'telegramTest'],
        'settings/tgdetect'   => [SettingsController::class, 'telegramDetect'],

        'account/index'       => [AccountController::class, 'index'],
        'account/password'    => [AccountController::class, 'password'],
    ];

    public function dispatch(string $route): void
    {
        $route = trim($route, '/') ?: 'downloads/index';
        if (!isset(self::ROUTES[$route])) {
            http_response_code(404);
            View::render('partials/404', [], 'layout');
            return;
        }
        [$class, $method] = self::ROUTES[$route];
        (new $class())->$method();
    }
}
