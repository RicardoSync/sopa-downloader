<?php
declare(strict_types=1);

namespace App\DTO;

final class DownloadDTO
{
    public const QUEUED    = 'queued';
    public const ACTIVE    = 'active';
    public const PAUSED    = 'paused';
    public const DONE      = 'done';
    public const ERROR     = 'error';
    public const CANCELLED = 'cancelled';

    public const KIND_HTTP    = 'http';
    public const KIND_TORRENT = 'torrent';

    /** Estados que siguen vivos en aria2 y hay que sincronizar. */
    public const TRACKED = [self::QUEUED, self::ACTIVE, self::PAUSED];

    public function __construct(
        public ?int $id,
        public int $userId,
        public string $url,
        public string $kind = self::KIND_HTTP,
        public ?string $gid = null,
        public ?string $fileName = null,
        public ?string $filePath = null,
        public ?string $subdir = null,
        public int $totalBytes = 0,
        public int $completedBytes = 0,
        public int $downloadSpeed = 0,
        public int $connections = 0,
        public int $maxConnections = 16,
        public int $speedLimit = 0,
        public ?string $checksum = null,
        public string $status = self::QUEUED,
        public ?string $errorMessage = null,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        public ?string $completedAt = null,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            userId: (int) $row['user_id'],
            url: $row['url'],
            kind: $row['kind'] ?? self::KIND_HTTP,
            gid: $row['gid'],
            fileName: $row['file_name'],
            filePath: $row['file_path'],
            subdir: $row['subdir'] ?? null,
            totalBytes: (int) $row['total_bytes'],
            completedBytes: (int) $row['completed_bytes'],
            downloadSpeed: (int) $row['download_speed'],
            connections: (int) $row['connections'],
            maxConnections: (int) $row['max_connections'],
            speedLimit: (int) ($row['speed_limit'] ?? 0),
            checksum: $row['checksum'] ?? null,
            status: $row['status'],
            errorMessage: $row['error_message'],
            createdAt: $row['created_at'],
            updatedAt: $row['updated_at'],
            completedAt: $row['completed_at'],
        );
    }

    public function isTracked(): bool
    {
        return in_array($this->status, self::TRACKED, true);
    }

    public function progress(): float
    {
        if ($this->status === self::DONE) {
            return 100.0;
        }
        return $this->totalBytes > 0 ? round($this->completedBytes * 100 / $this->totalBytes, 1) : 0.0;
    }

    /** Segundos restantes estimados, o null si no se puede calcular. */
    public function eta(): ?int
    {
        if ($this->status !== self::ACTIVE || $this->downloadSpeed <= 0 || $this->totalBytes <= 0) {
            return null;
        }
        return (int) ceil(($this->totalBytes - $this->completedBytes) / $this->downloadSpeed);
    }

    public function displayName(): string
    {
        if ($this->fileName) {
            return $this->fileName;
        }
        if (str_starts_with($this->url, 'magnet:')) {
            parse_str((string) parse_url($this->url, PHP_URL_QUERY), $q);
            return is_string($q['dn'] ?? null) ? $q['dn'] : 'Magnet (obteniendo metadatos…)';
        }
        if (str_starts_with($this->url, 'torrent:')) {
            return 'Torrent';
        }
        return basename((string) parse_url($this->url, PHP_URL_PATH)) ?: $this->url;
    }

    /** Representación para la API JSON del frontend (sin la ruta absoluta del servidor). */
    public function toArray(): array
    {
        return [
            'id'              => $this->id,
            'url'             => $this->kind === self::KIND_TORRENT && str_starts_with($this->url, 'torrent:')
                                    ? 'Archivo .torrent subido' : $this->url,
            'kind'            => $this->kind,
            'file_name'       => $this->displayName(),
            'subdir'          => $this->subdir,
            'speed_limit'     => $this->speedLimit,
            'has_checksum'    => $this->checksum !== null,
            'total_bytes'     => $this->totalBytes,
            'completed_bytes' => $this->completedBytes,
            'download_speed'  => $this->downloadSpeed,
            'connections'     => $this->connections,
            'max_connections' => $this->maxConnections,
            'status'          => $this->status,
            'error_message'   => $this->errorMessage,
            'progress'        => $this->progress(),
            'eta'             => $this->eta(),
            'created_at'      => $this->createdAt,
            'completed_at'    => $this->completedAt,
        ];
    }
}
