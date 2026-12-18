<?php
declare(strict_types=1);

namespace App\Core;

use App\Config\Env;
use PDO;

final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = self::connect(Env::require('DB_NAME'));
        }
        return self::$pdo;
    }

    /** Descarta la conexión (el worker la recrea si MySQL se reinició o cerró la conexión). */
    public static function reset(): void
    {
        self::$pdo = null;
    }

    /** Conexión con o sin base de datos seleccionada (autoschema la usa sin BD). */
    public static function connect(?string $dbName = null): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;charset=utf8mb4%s',
            Env::require('DB_HOST'),
            Env::int('DB_PORT', 3306),
            $dbName ? ';dbname=' . $dbName : ''
        );

        $pdo = new PDO($dsn, Env::require('DB_USER'), Env::get('DB_PASS', ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // Misma zona horaria que PHP (APP_TIMEZONE) para NOW() y las fechas guardadas
        $pdo->exec("SET time_zone = '" . date('P') . "'");
        return $pdo;
    }
}
