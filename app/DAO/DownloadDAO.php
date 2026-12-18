<?php
declare(strict_types=1);

namespace App\DAO;

use App\Core\Database;
use App\DTO\DownloadDTO;
use PDO;

final class DownloadDAO
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public function create(DownloadDTO $d): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO downloads (user_id, url, gid, file_name, max_connections, status)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$d->userId, $d->url, $d->gid, $d->fileName, $d->maxConnections, $d->status]);
        return (int) $this->db->lastInsertId();
    }

    public function findById(int $id): ?DownloadDTO
    {
        $stmt = $this->db->prepare('SELECT * FROM downloads WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? DownloadDTO::fromRow($row) : null;
    }

    /** @return DownloadDTO[] */
    public function findAll(): array
    {
        $rows = $this->db->query(
            "SELECT * FROM downloads
             ORDER BY FIELD(status, 'active', 'queued', 'paused', 'error', 'done', 'cancelled'), id DESC"
        )->fetchAll();
        return array_map([DownloadDTO::class, 'fromRow'], $rows);
    }

    /** @return DownloadDTO[] descargas que siguen vivas en aria2 */
    public function findTracked(): array
    {
        $in = implode(',', array_fill(0, count(DownloadDTO::TRACKED), '?'));
        $stmt = $this->db->prepare("SELECT * FROM downloads WHERE status IN ({$in}) AND gid IS NOT NULL");
        $stmt->execute(DownloadDTO::TRACKED);
        return array_map([DownloadDTO::class, 'fromRow'], $stmt->fetchAll());
    }

    /** Guarda el estado completo que viene de aria2. */
    public function update(DownloadDTO $d): void
    {
        $stmt = $this->db->prepare(
            'UPDATE downloads SET
                gid = ?, file_name = ?, file_path = ?, total_bytes = ?, completed_bytes = ?,
                download_speed = ?, connections = ?, status = ?, error_message = ?,
                completed_at = IF(? = \'done\' AND completed_at IS NULL, NOW(), completed_at)
             WHERE id = ?'
        );
        $stmt->execute([
            $d->gid, $d->fileName, $d->filePath, $d->totalBytes, $d->completedBytes,
            $d->downloadSpeed, $d->connections, $d->status, $d->errorMessage,
            $d->status, $d->id,
        ]);
    }

    public function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM downloads WHERE id = ?')->execute([$id]);
    }

    /** Elimina del historial las terminadas/canceladas. */
    public function clearFinished(): int
    {
        return $this->db->exec("DELETE FROM downloads WHERE status IN ('done', 'cancelled')");
    }
}
