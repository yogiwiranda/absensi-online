<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use PDO;
use Programmerkeren\AbsensiOnline\Domain\LeaveRequest;

class LeaveRequestRepository
{
    private const SELECT = "SELECT l.*, e.name AS employee_name, e.nip AS employee_nip, e.user_id AS employee_user_id, u.name AS reviewer_name
        FROM leave_requests l
        JOIN employees e ON e.id = l.employee_id
        LEFT JOIN users u ON u.id = l.reviewed_by";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return LeaveRequest[] */
    public function findAll(?string $status = null, ?int $employeeId = null): array
    {
        $sql = self::SELECT . " WHERE 1=1";
        $params = [];

        if ($status !== null && $status !== "") {
            $sql .= " AND l.status = ?";
            $params[] = $status;
        }
        if ($employeeId !== null) {
            $sql .= " AND l.employee_id = ?";
            $params[] = $employeeId;
        }
        $sql .= " ORDER BY l.created_at DESC, l.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(static fn (array $row) => LeaveRequest::fromRow($row), $stmt->fetchAll());
    }

    public function findById(int $id): ?LeaveRequest
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE l.id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : LeaveRequest::fromRow($row);
    }

    public function hasOverlap(int $employeeId, string $startDate, string $endDate, ?int $exceptId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM leave_requests
                WHERE employee_id = ? AND status IN ('pending','approved')
                  AND start_date <= ? AND end_date >= ?";
        $params = [$employeeId, $endDate, $startDate];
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
        string $type,
        string $startDate,
        string $endDate,
        string $reason,
        ?string $attachment
    ): LeaveRequest {
        $stmt = $this->pdo->prepare(
            "INSERT INTO leave_requests (employee_id, type, start_date, end_date, reason, attachment, status)
             VALUES (?, ?, ?, ?, ?, ?, 'pending')"
        );
        $stmt->execute([$employeeId, $type, $startDate, $endDate, $reason, $attachment]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    public function updateReview(int $id, string $status, int $reviewerId, ?string $note): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE leave_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ?, result_seen_at = NULL WHERE id = ?"
        );
        $stmt->execute([$status, $reviewerId, $note, $id]);
    }

    public function countPending(): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM leave_requests WHERE status = 'pending'");
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    public function countUnreadResultsForEmployee(int $employeeId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM leave_requests
             WHERE employee_id = ? AND status IN ('approved','rejected') AND result_seen_at IS NULL"
        );
        $stmt->execute([$employeeId]);

        return (int) $stmt->fetchColumn();
    }

    public function markResultsSeenForEmployee(int $employeeId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE leave_requests SET result_seen_at = NOW()
             WHERE employee_id = ? AND status IN ('approved','rejected') AND result_seen_at IS NULL"
        );
        $stmt->execute([$employeeId]);
    }

    public function deleteAll(): void
    {
        $this->pdo->exec("DELETE FROM leave_requests");
    }
}
