<?php
declare(strict_types=1);

namespace App\DTO;

final class FileDTO
{
    public function __construct(
        public readonly string $name,
        public readonly int $size,
        public readonly int $modifiedAt,
    ) {
    }
}
