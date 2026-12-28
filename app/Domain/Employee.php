<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Domain;

class Employee
{
    public function __construct(
        public int $id,
        public ?int $userId,
        public ?int $divisionId,
        public ?string $nip,
        public string $name,
        public string $category,
        public ?string $position,
        public ?string $phone,
        public ?string $joinDate,
        public bool $isActive,
        public bool $isDummy,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        public ?string $userEmail = null,
        public ?string $divisionName = null,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row["id"],
            userId: $row["user_id"] === null ? null : (int) $row["user_id"],
            divisionId: ($row["division_id"] ?? null) === null ? null : (int) $row["division_id"],
            nip: $row["nip"] ?? null,
            name: $row["name"],
            category: $row["category"],
            position: $row["position"] ?? null,
            phone: $row["phone"] ?? null,
            joinDate: $row["join_date"] ?? null,
            isActive: (bool) $row["is_active"],
            isDummy: (bool) ($row["is_dummy"] ?? false),
            createdAt: $row["created_at"] ?? null,
            updatedAt: $row["updated_at"] ?? null,
            userEmail: $row["user_email"] ?? null,
            divisionName: $row["division_name"] ?? null,
        );
    }

    public static function categoryLabel(string $category): string
    {
        return match ($category) {
            "tetap" => "Tetap",
            "kontrak" => "Kontrak",
            "harian" => "Harian",
            default => ucfirst($category),
        };
    }
}
