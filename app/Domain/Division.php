<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Domain;

class Division
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $isActive,
        public int $employeeCount = 0,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row["id"],
            name: $row["name"],
            isActive: (bool) $row["is_active"],
            employeeCount: (int) ($row["employee_count"] ?? 0),
            createdAt: $row["created_at"] ?? null,
            updatedAt: $row["updated_at"] ?? null,
        );
    }
}
