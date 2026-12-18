<?php
declare(strict_types=1);

/**
 * Crea (o actualiza) la base de datos y las tablas de Sopa Downloader.
 * Uso:  php autoschema.php
 *
 * Es idempotente: se puede ejecutar varias veces sin perder datos.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Solo se puede ejecutar desde la terminal: php autoschema.php\n");
}

require __DIR__ . '/app/bootstrap.php';

use App\Config\Env;
use App\Core\Database;

$dbName = Env::require('DB_NAME');
if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
    fwrite(STDERR, "DB_NAME inválido: solo letras, números y guion bajo.\n");
    exit(1);
}

$tables = [
    'users' => <<<SQL
        CREATE TABLE IF NOT EXISTS users (
            id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            username      VARCHAR(50)  NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_login_at DATETIME     NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL,

    'downloads' => <<<SQL
        CREATE TABLE IF NOT EXISTS downloads (
            id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id         INT UNSIGNED NOT NULL,
            url             TEXT         NOT NULL,
            gid             CHAR(16)     NULL,
            file_name       VARCHAR(255) NULL,
            file_path       VARCHAR(1024) NULL,
            total_bytes     BIGINT UNSIGNED NOT NULL DEFAULT 0,
            completed_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
            download_speed  BIGINT UNSIGNED NOT NULL DEFAULT 0,
            connections     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            max_connections SMALLINT UNSIGNED NOT NULL DEFAULT 16,
            status          ENUM('queued','active','paused','done','error','cancelled') NOT NULL DEFAULT 'queued',
            error_message   VARCHAR(500) NULL,
            created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            completed_at    DATETIME NULL,
            INDEX idx_status (status),
            INDEX idx_gid (gid),
            CONSTRAINT fk_downloads_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL,

    'settings' => <<<SQL
        CREATE TABLE IF NOT EXISTS settings (
            name       VARCHAR(64)  NOT NULL PRIMARY KEY,
            value      VARCHAR(255) NOT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL,

    'login_attempts' => <<<SQL
        CREATE TABLE IF NOT EXISTS login_attempts (
            id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ip           VARCHAR(45) NOT NULL,
            attempted_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ip_time (ip, attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL,
];

// Columnas agregadas después de la primera versión (migraciones idempotentes)
$columns = [
    'downloads' => [
        'kind'        => "ENUM('http','torrent') NOT NULL DEFAULT 'http' AFTER url",
        'subdir'      => "VARCHAR(255) NULL AFTER file_path",
        'speed_limit' => "INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'KB/s, 0 = sin límite' AFTER max_connections",
        'checksum'    => "CHAR(64) NULL COMMENT 'SHA-256 esperado' AFTER speed_limit",
        'notified_event' => "VARCHAR(16) NULL COMMENT 'último aviso de Telegram enviado' AFTER error_message",
    ],
];

try {
    $pdo = Database::connect();
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "✔ Base de datos `{$dbName}` lista\n";

    $pdo->exec("USE `{$dbName}`");
    foreach ($tables as $name => $sql) {
        $pdo->exec($sql);
        echo "✔ Tabla {$name}\n";
    }

    $exists = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    foreach ($columns as $table => $defs) {
        foreach ($defs as $column => $definition) {
            $exists->execute([$dbName, $table, $column]);
            if ((int) $exists->fetchColumn() === 0) {
                $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
                echo "✔ Columna {$table}.{$column} agregada\n";
            }
        }
    }

    $users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($users === 0) {
        $adminUser = Env::get('APP_ADMIN_USER', 'admin');
        $adminPass = Env::get('APP_ADMIN_PASS');
        if ($adminPass === null || strlen($adminPass) < 8) {
            fwrite(STDERR, "✘ No hay usuarios y APP_ADMIN_PASS falta o tiene menos de 8 caracteres.\n");
            exit(1);
        }
        $stmt = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
        $stmt->execute([$adminUser, password_hash($adminPass, PASSWORD_DEFAULT)]);
        echo "✔ Usuario inicial creado: {$adminUser}\n";
        echo "  → Entra, cambia la contraseña en \"Cuenta\" y borra APP_ADMIN_PASS del .env\n";
    } else {
        echo "• Ya existen {$users} usuario(s); no se creó ninguno.\n";
    }

    echo "Listo.\n";
} catch (PDOException $e) {
    fwrite(STDERR, "✘ Error de base de datos: {$e->getMessage()}\n");
    exit(1);
}
