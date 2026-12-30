<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use PDO;
use Programmerkeren\AbsensiOnline\Domain\PayrollPeriod;

class PayrollPeriodRepository
{
    private const SELECT = "SELECT p.*, u.name AS generator_name,
            (SELECT COUNT(*) FROM daily_payslips d WHERE d.period_id = p.id) AS slip_count
        FROM payroll_periods p LEFT JOIN users u ON u.id = p.generated_by";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return PayrollPeriod[] */
    public function findAll(?string $status = null): array
    {
        $sql = self::SELECT;
        $params = [];
        if ($status !== null) {
            $sql .= " WHERE p.status = ?";
            $params[] = $status;
        }
        $sql .= " ORDER BY p.start_date DESC, p.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(static fn (array $row) => PayrollPeriod::fromRow($row), $stmt->fetchAll());
    }

    public function findById(int $id): ?PayrollPeriod
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE p.id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : PayrollPeriod::fromRow($row);
    }

    public function findByDates(string $startDate, string $endDate): ?PayrollPeriod
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE p.start_date = ? AND p.end_date = ?");
        $stmt->execute([$startDate, $endDate]);
        $row = $stmt->fetch();

        return $row === false ? null : PayrollPeriod::fromRow($row);
    }

    public function hasFinalCoveringDate(string $date): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM payroll_periods
             WHERE status = 'final' AND start_date <= ? AND end_date >= ?"
        );
        $stmt->execute([$date, $date]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function findDraftCoveringDate(string $date): ?PayrollPeriod
    {
        $stmt = $this->pdo->prepare(
            self::SELECT . " WHERE p.status = 'draft' AND p.start_date <= ? AND p.end_date >= ?
             ORDER BY p.id DESC LIMIT 1"
        );
        $stmt->execute([$date, $date]);
        $row = $stmt->fetch();

        return $row === false ? null : PayrollPeriod::fromRow($row);
    }

    public function create(string $startDate, string $endDate, int $generatedBy): PayrollPeriod
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO payroll_periods (start_date, end_date, status, generated_at, generated_by)
             VALUES (?, ?, 'draft', NOW(), ?)"
        );
        $stmt->execute([$startDate, $endDate, $generatedBy]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    public function touchGenerated(int $id, int $generatedBy): void
    {
        $this->pdo->prepare("UPDATE payroll_periods SET generated_at = NOW(), generated_by = ? WHERE id = ?")
            ->execute([$generatedBy, $id]);
    }

    public function updateStatus(int $id, string $status): void
    {
        $this->pdo->prepare("UPDATE payroll_periods SET status = ? WHERE id = ?")->execute([$status, $id]);
    }

    public function deleteById(int $id): void
    {
        $this->pdo->prepare("DELETE FROM payroll_periods WHERE id = ?")->execute([$id]);
    }

    public function deleteAll(): void
    {
        $this->pdo->exec("DELETE FROM payroll_periods");
    }
}
