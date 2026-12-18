<?php
declare(strict_types=1);

namespace App\DAO;

use App\Core\Database;
use PDO;

final class LoginAttemptDAO
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public function countRecent(string $ip, int $minutes): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > (NOW() - INTERVAL ? MINUTE)'
        );
        $stmt->execute([$ip, $minutes]);
        return (int) $stmt->fetchColumn();
    }

    public function record(string $ip): void
    {
        $this->db->prepare('INSERT INTO login_attempts (ip) VALUES (?)')->execute([$ip]);
        // Limpieza oportunista de registros viejos
        $this->db->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
    }

    public function clear(string $ip): void
    {
        $this->db->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);
    }
}
