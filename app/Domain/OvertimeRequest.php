<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Domain;

class OvertimeRequest
{
    public function __construct(
        public int $id,
        public int $employeeId,
        public string $overtimeDate,
        public string $startTime,
        public string $endTime,
        public int $durationMinutes,
        public string $description,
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
            overtimeDate: $row["overtime_date"],
            startTime: substr((string) $row["start_time"], 0, 5),
            endTime: substr((string) $row["end_time"], 0, 5),
            durationMinutes: (int) $row["duration_minutes"],
            description: $row["description"],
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
}
