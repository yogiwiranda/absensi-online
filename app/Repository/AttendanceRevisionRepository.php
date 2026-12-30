<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use PDO;
use Programmerkeren\AbsensiOnline\Domain\AttendanceRevision;

class AttendanceRevisionRepository
{
    private const SELECT = "SELECT r.*, e.name AS employee_name, e.nip AS employee_nip, e.user_id AS employee_user_id, u.name AS reviewer_name
        FROM attendance_revisions r
        JOIN employees e ON e.id = r.employee_id
        LEFT JOIN users u ON u.id = r.reviewed_by";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return AttendanceRevision[] */
    public function findAll(?string $status = null, ?int $employeeId = null): array
    {
        $sql = self::SELECT . " WHERE 1=1";
        $params = [];

        if ($status !== null && $status !== "") {
            $sql .= " AND r.status = ?";
            $params[] = $status;
        }
        if ($employeeId !== null) {
            $sql .= " AND r.employee_id = ?";
            $params[] = $employeeId;
        }
        $sql .= " ORDER BY r.created_at DESC, r.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(static fn (array $row) => AttendanceRevision::fromRow($row), $stmt->fetchAll());
    }

    public function findById(int $id): ?AttendanceRevision
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE r.id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : AttendanceRevision::fromRow($row);
    }

    public function lockById(int $id): void
    {
        $stmt = $this->pdo->prepare("SELECT id FROM attendance_revisions WHERE id = ? FOR UPDATE");
        $stmt->execute([$id]);
    }

    public function hasPendingForDate(int $employeeId, string $attendanceDate, ?int $exceptId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM attendance_revisions
                WHERE employee_id = ? AND attendance_date = ? AND status = 'pending'";
        $params = [$employeeId, $attendanceDate];
        if ($exceptId !== null) {
            $sql .= " AND id <> ?";
            $params[] = $exceptId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function create(
        int $employeeId,
        string $attendanceDate,
        string $shift,
        string $clockInAt,
        string $clockOutAt,
        string $reason
    ): AttendanceRevision {
        $stmt = $this->pdo->prepare(
            "INSERT INTO attendance_revisions (employee_id, attendance_date, shift, clock_in_at, clock_out_at, reason, status)
             VALUES (?, ?, ?, ?, ?, ?, 'pending')"
        );
        $stmt->execute([$employeeId, $attendanceDate, $shift, $clockInAt, $clockOutAt, $reason]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    public function markApplied(
        int $id,
        int $attendanceId,
        ?string $previousClockInAt,
        ?string $previousClockOutAt,
        ?string $previousShift,
        ?string $previousStatus,
        int $reviewerId,
        ?string $note
    ): void {
        $stmt = $this->pdo->prepare(
            "UPDATE attendance_revisions
             SET attendance_id = ?, previous_clock_in_at = ?, previous_clock_out_at = ?, previous_shift = ?, previous_status = ?,
                 status = 'approved', reviewed_by = ?, reviewed_at = NOW(), review_note = ?, result_seen_at = NULL
             WHERE id = ?"
        );
        $stmt->execute([
            $attendanceId,
            $previousClockInAt,
            $previousClockOutAt,
            $previousShift,
            $previousStatus,
            $reviewerId,
            $note,
            $id,
        ]);
    }

    public function updateReview(int $id, string $status, int $reviewerId, ?string $note): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE attendance_revisions
             SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ?, result_seen_at = NULL
             WHERE id = ?"
        );
        $stmt->execute([$status, $reviewerId, $note, $id]);
    }

    public function countPending(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM attendance_revisions WHERE status = 'pending'")->fetchColumn();
    }

    public function countUnreadResultsForEmployee(int $employeeId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM attendance_revisions
             WHERE employee_id = ? AND status IN ('approved','rejected') AND result_seen_at IS NULL"
        );
        $stmt->execute([$employeeId]);

        return (int) $stmt->fetchColumn();
    }

    public function markResultsSeenForEmployee(int $employeeId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE attendance_revisions SET result_seen_at = NOW()
             WHERE employee_id = ? AND status IN ('approved','rejected') AND result_seen_at IS NULL"
        );
        $stmt->execute([$employeeId]);
    }

    public function deleteAll(): void
    {
        $this->pdo->exec("DELETE FROM attendance_revisions");
    }
}
