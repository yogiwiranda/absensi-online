<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Domain;

class AttendanceRevision
{
    public function __construct(
        public int $id,
        public int $employeeId,
        public ?int $attendanceId,
        public string $attendanceDate,
        public string $shift,
        public string $clockInAt,
        public string $clockOutAt,
        public ?string $previousClockInAt,
        public ?string $previousClockOutAt,
        public ?string $previousShift,
        public ?string $previousStatus,
        public string $reason,
        public string $status,
        public ?int $reviewedBy,
        public ?string $reviewedAt,
        public ?string $reviewNote,
        public ?string $resultSeenAt = null,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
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
            attendanceId: $row["attendance_id"] === null ? null : (int) $row["attendance_id"],
            attendanceDate: $row["attendance_date"],
            shift: $row["shift"],
            clockInAt: $row["clock_in_at"],
            clockOutAt: $row["clock_out_at"],
            previousClockInAt: $row["previous_clock_in_at"] ?? null,
            previousClockOutAt: $row["previous_clock_out_at"] ?? null,
            previousShift: $row["previous_shift"] ?? null,
            previousStatus: $row["previous_status"] ?? null,
            reason: $row["reason"],
            status: $row["status"],
            reviewedBy: $row["reviewed_by"] === null ? null : (int) $row["reviewed_by"],
            reviewedAt: $row["reviewed_at"] ?? null,
            reviewNote: $row["review_note"] ?? null,
            resultSeenAt: $row["result_seen_at"] ?? null,
            createdAt: $row["created_at"] ?? null,
            updatedAt: $row["updated_at"] ?? null,
            employeeName: $row["employee_name"] ?? null,
            employeeNip: $row["employee_nip"] ?? null,
            reviewerName: $row["reviewer_name"] ?? null,
            employeeUserId: isset($row["employee_user_id"]) ? (int) $row["employee_user_id"] : null,
        );
    }

    public function wasCreatedNew(): bool
    {
        return $this->status === "approved"
            && $this->previousClockInAt === null
            && $this->previousClockOutAt === null
            && $this->previousShift === null
            && $this->previousStatus === null;
    }
}
