<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Domain;

class PayrollPeriod
{
    public function __construct(
        public int $id,
        public string $startDate,
        public string $endDate,
        public string $status,
        public ?string $generatedAt,
        public ?int $generatedBy,
        public ?string $generatorName = null,
        public int $slipCount = 0,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row["id"],
            startDate: $row["start_date"],
            endDate: $row["end_date"],
            status: $row["status"],
            generatedAt: $row["generated_at"] ?? null,
            generatedBy: $row["generated_by"] === null ? null : (int) $row["generated_by"],
            generatorName: $row["generator_name"] ?? null,
            slipCount: isset($row["slip_count"]) ? (int) $row["slip_count"] : 0,
        );
    }
}
