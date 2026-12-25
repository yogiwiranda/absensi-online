<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Domain;

class DailyWage
{
    public function __construct(
        public int $id,
        public ?int $employeeId,
        public float $amount,
        public string $effectiveFrom,
        public ?string $effectiveTo,
        public bool $isActive,
        public ?int $createdBy = null,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        public ?string $employeeName = null,
        public ?string $employeeNip = null,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row["id"],
            employeeId: $row["employee_id"] === null ? null : (int) $row["employee_id"],
            amount: (float) $row["amount"],
            effectiveFrom: $row["effective_from"],
            effectiveTo: $row["effective_to"] ?? null,
            isActive: (bool) $row["is_active"],
            createdBy: $row["created_by"] === null ? null : (int) $row["created_by"],
            createdAt: $row["created_at"] ?? null,
            updatedAt: $row["updated_at"] ?? null,
            employeeName: $row["employee_name"] ?? null,
            employeeNip: $row["employee_nip"] ?? null,
        );
    }

    public function isGlobal(): bool
    {
        return $this->employeeId === null;
    }
}
