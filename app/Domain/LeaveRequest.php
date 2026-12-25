<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Domain;

class LeaveRequest
{
    public function __construct(
        public int $id,
        public int $employeeId,
        public string $type,
        public string $startDate,
        public string $endDate,
        public string $reason,
        public ?string $attachment,
        public string $status,
        public ?int $reviewedBy,
        public ?string $reviewedAt,
        public ?string $reviewNote,
        public ?string $createdAt = null,
        public ?string $employeeName = null,
        public ?string $employeeNip = null,
        public ?string $reviewerName = null,
        public ?int $employeeUserId = null,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row["id"],
            employeeId: (int) $row["employee_id"],
            type: $row["type"],
            startDate: $row["start_date"],
            endDate: $row["end_date"],
            reason: $row["reason"],
            attachment: $row["attachment"] ?? null,
            status: $row["status"],
            reviewedBy: $row["reviewed_by"] === null ? null : (int) $row["reviewed_by"],
            reviewedAt: $row["reviewed_at"] ?? null,
            reviewNote: $row["review_note"] ?? null,
            createdAt: $row["created_at"] ?? null,
            employeeName: $row["employee_name"] ?? null,
            employeeNip: $row["employee_nip"] ?? null,
            reviewerName: $row["reviewer_name"] ?? null,
            employeeUserId: isset($row["employee_user_id"]) ? (int) $row["employee_user_id"] : null,
        );
    }

    public static function typeLabel(string $type): string
    {
        return match ($type) {
            "cuti" => "Cuti",
            "izin" => "Izin",
            "sakit" => "Sakit",
            default => ucfirst($type),
        };
    }
}
