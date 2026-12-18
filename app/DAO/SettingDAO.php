<?php
declare(strict_types=1);

namespace App\DAO;

use App\Core\Database;
use PDO;

/**
 * Ajustes clave/valor guardados en la tabla settings.
 */
final class SettingDAO
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    /** @return array<string,string> */
    public function all(): array
    {
        return $this->db->query('SELECT name, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function get(string $name): ?string
    {
        $stmt = $this->db->prepare('SELECT value FROM settings WHERE name = ?');
        $stmt->execute([$name]);
        $v = $stmt->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    public function set(string $name, string $value): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)'
        );
        $stmt->execute([$name, $value]);
    }
}
