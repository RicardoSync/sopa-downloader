<?php
declare(strict_types=1);

namespace App\DTO;

final class FileDTO
{
    public function __construct(
        public readonly string $name,
        /** Ruta relativa a DOWNLOAD_DIR (ej. "isos/ubuntu.iso") */
        public readonly string $path,
        public readonly int $size,
        public readonly int $modifiedAt,
        public readonly bool $isDir = false,
        /** Para carpetas: número de elementos dentro */
        public readonly int $items = 0,
    ) {
    }
}
