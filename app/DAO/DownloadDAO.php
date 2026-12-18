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
            'INSERT INTO downloads
                (user_id, url, kind, gid, file_name, subdir, max_connections, speed_limit, checksum, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $d->userId, $d->url, $d->kind, $d->gid, $d->fileName, $d->subdir,
            $d->maxConnections, $d->speedLimit, $d->checksum, $d->status,
        ]);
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
                gid = ?, kind = ?, file_name = ?, file_path = ?, speed_limit = ?, total_bytes = ?, completed_bytes = ?,
                download_speed = ?, connections = ?, status = ?, error_message = ?,
                completed_at = IF(? = \'done\' AND completed_at IS NULL, NOW(), completed_at)
             WHERE id = ?'
        );
        $stmt->execute([
            $d->gid, $d->kind, $d->fileName, $d->filePath, $d->speedLimit, $d->totalBytes, $d->completedBytes,
            $d->downloadSpeed, $d->connections, $d->status, $d->errorMessage,
            $d->status, $d->id,
        ]);
    }

    /**
     * Reserva el aviso de un evento para que solo una petición lo envíe
     * (la web y el worker sincronizan a la vez). true = este proceso debe enviarlo.
     */
    public function claimNotification(int $id, string $event): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE downloads SET notified_event = ? WHERE id = ? AND (notified_event IS NULL OR notified_event <> ?)'
        );
        $stmt->execute([$event, $id, $event]);
        return $stmt->rowCount() === 1;
    }

    /** URLs .torrent subidos que siguen referenciados (para no borrar su archivo). */
    public function countByUrl(string $url): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM downloads WHERE url = ?');
        $stmt->execute([$url]);
        return (int) $stmt->fetchColumn();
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
