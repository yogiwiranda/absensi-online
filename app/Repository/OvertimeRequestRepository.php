<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use PDO;
use Programmerkeren\AbsensiOnline\Domain\OvertimeRequest;

class OvertimeRequestRepository
{
    private const SELECT = "SELECT o.*, e.name AS employee_name, e.nip AS employee_nip, e.user_id AS employee_user_id, u.name AS reviewer_name
        FROM overtime_requests o
        JOIN employees e ON e.id = o.employee_id
        LEFT JOIN users u ON u.id = o.reviewed_by";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return OvertimeRequest[] */
    public function findAll(?string $status = null, ?int $employeeId = null): array
    {
        $sql = self::SELECT . " WHERE 1=1";
        $params = [];

        if ($status !== null && $status !== "") {
            $sql .= " AND o.status = ?";
            $params[] = $status;
        }
        if ($employeeId !== null) {
            $sql .= " AND o.employee_id = ?";
            $params[] = $employeeId;
        }
        $sql .= " ORDER BY o.overtime_date DESC, o.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(static fn (array $row) => OvertimeRequest::fromRow($row), $stmt->fetchAll());
    }

    public function findById(int $id): ?OvertimeRequest
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE o.id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : OvertimeRequest::fromRow($row);
    }

    public function hasOverlap(int $employeeId, string $date, string $startTime, string $endTime, ?int $exceptId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM overtime_requests
                WHERE employee_id = ? AND status IN ('pending','approved') AND overtime_date = ?
                  AND start_time < ? AND end_time > ?";
        $params = [$employeeId, $date, $endTime, $startTime];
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
        string $overtimeDate,
        string $startTime,
        string $endTime,
        int $durationMinutes,
        string $description
    ): OvertimeRequest {
        $stmt = $this->pdo->prepare(
            "INSERT INTO overtime_requests (employee_id, overtime_date, start_time, end_time, duration_minutes, description, status)
             VALUES (?, ?, ?, ?, ?, ?, 'pending')"
        );
        $stmt->execute([$employeeId, $overtimeDate, $startTime, $endTime, $durationMinutes, $description]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    public function updateReview(int $id, string $status, int $reviewerId, ?string $note): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE overtime_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ?, result_seen_at = NULL WHERE id = ?"
        );
        $stmt->execute([$status, $reviewerId, $note, $id]);
    }

    public function countPending(): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM overtime_requests WHERE status = 'pending'");
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    public function countUnreadResultsForEmployee(int $employeeId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM overtime_requests
             WHERE employee_id = ? AND status IN ('approved','rejected') AND result_seen_at IS NULL"
        );
        $stmt->execute([$employeeId]);

        return (int) $stmt->fetchColumn();
    }

    public function markResultsSeenForEmployee(int $employeeId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE overtime_requests SET result_seen_at = NOW()
             WHERE employee_id = ? AND status IN ('approved','rejected') AND result_seen_at IS NULL"
        );
        $stmt->execute([$employeeId]);
    }

    /** @return array<int,array<string,mixed>> */
    public function findApprovedInRange(int $employeeId, string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT overtime_date, start_time, end_time, duration_minutes, description
             FROM overtime_requests
             WHERE employee_id = ? AND status = 'approved' AND overtime_date BETWEEN ? AND ?
             ORDER BY overtime_date ASC, start_time ASC"
        );
        $stmt->execute([$employeeId, $from, $to]);

        return $stmt->fetchAll();
    }

    public function deleteAll(): void
    {
        $this->pdo->exec("DELETE FROM overtime_requests");
    }
}
