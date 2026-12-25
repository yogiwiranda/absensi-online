<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Domain;

class User
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public string $password,
        public string $role = "user",
        public bool $isActive = true,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row["id"],
            name: $row["name"],
            email: $row["email"],
            password: $row["password"],
            role: $row["role"],
            isActive: (bool) $row["is_active"],
            createdAt: $row["created_at"] ?? null,
            updatedAt: $row["updated_at"] ?? null,
        );
    }

    public function isSuperadmin(): bool
    {
        return $this->role === "superadmin";
    }
}
