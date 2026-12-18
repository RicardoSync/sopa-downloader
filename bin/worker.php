<?php
declare(strict_types=1);

/**
 * Sincroniza aria2 → MySQL en segundo plano para que los avisos de Telegram lleguen
 * aunque nadie tenga la página abierta. Lo corre el servicio systemd sopa-worker.
 *
 *   php bin/worker.php            bucle cada WORKER_INTERVAL segundos (3 por defecto)
 *   php bin/worker.php --once     una sola pasada (para usarlo desde cron)
 */

if (PHP_SAPI !== 'cli') {
    exit("Solo CLI\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Config\Env;
use App\Core\Database;
use App\Services\Aria2Exception;
use App\Services\DownloadService;

$once = in_array('--once', $argv, true);
$interval = max(1, Env::int('WORKER_INTERVAL', 3));
$running = true;
$lastError = null;

if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    $stop = function () use (&$running) { $running = false; };
    pcntl_signal(SIGTERM, $stop);
    pcntl_signal(SIGINT, $stop);
}

$log = function (string $msg) use (&$lastError): void {
    // Solo registra cuando el error cambia, para no llenar el journal
    if ($msg !== $lastError) {
        fwrite(STDERR, date('[Y-m-d H:i:s] ') . $msg . "\n");
        $lastError = $msg;
    }
};

do {
    $wait = $interval;
    try {
        (new DownloadService())->sync();
        if ($lastError !== null) {
            $log('Sincronización restablecida');
            $lastError = null;
        }
    } catch (Aria2Exception $e) {
        $log('aria2: ' . $e->getMessage());
        $wait = max($interval, 10);
    } catch (PDOException $e) {
        $log('MySQL: ' . $e->getMessage());
        Database::reset(); // reconectar en la siguiente vuelta
        $wait = max($interval, 10);
    } catch (Throwable $e) {
        $log(get_class($e) . ': ' . $e->getMessage());
        $wait = max($interval, 10);
    }

    for ($i = 0; $running && !$once && $i < $wait; $i++) {
        sleep(1);
    }
} while ($running && !$once);
