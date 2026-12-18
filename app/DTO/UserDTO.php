<?php
declare(strict_types=1);

namespace App\DTO;

final class UserDTO
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $username,
        public readonly string $passwordHash,
        public readonly ?string $createdAt = null,
        public readonly ?string $lastLoginAt = null,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            username: $row['username'],
            passwordHash: $row['password_hash'],
            createdAt: $row['created_at'] ?? null,
            lastLoginAt: $row['last_login_at'] ?? null,
        );
    }
}
