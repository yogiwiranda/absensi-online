<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use PDO;
use Programmerkeren\AbsensiOnline\Domain\DailyPayslip;

class DailyPayslipRepository
{
    private const SELECT = "SELECT d.*, p.start_date AS period_start, p.end_date AS period_end, p.status AS period_status
        FROM daily_payslips d JOIN payroll_periods p ON p.id = d.period_id";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return DailyPayslip[] */
    public function findByPeriod(int $periodId, ?int $employeeId = null): array
    {
        $sql = self::SELECT . " WHERE d.period_id = ?";
        $params = [$periodId];
        if ($employeeId !== null) {
            $sql .= " AND d.employee_id = ?";
            $params[] = $employeeId;
        }
        $sql .= " ORDER BY d.employee_name ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(static fn (array $row) => DailyPayslip::fromRow($row), $stmt->fetchAll());
    }

    /** @return DailyPayslip[] */
    public function findByEmployee(int $employeeId, ?string $periodStatus = null): array
    {
        $sql = self::SELECT . " WHERE d.employee_id = ?";
        $params = [$employeeId];
        if ($periodStatus !== null) {
            $sql .= " AND p.status = ?";
            $params[] = $periodStatus;
        }
        $sql .= " ORDER BY p.start_date DESC, d.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(static fn (array $row) => DailyPayslip::fromRow($row), $stmt->fetchAll());
    }

    /** @return DailyPayslip[] */
    public function findAll(?int $employeeId = null): array
    {
        $sql = self::SELECT;
        $params = [];
        if ($employeeId !== null) {
            $sql .= " WHERE d.employee_id = ?";
            $params[] = $employeeId;
        }
        $sql .= " ORDER BY p.start_date DESC, d.employee_name ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(static fn (array $row) => DailyPayslip::fromRow($row), $stmt->fetchAll());
    }

    public function findById(int $id): ?DailyPayslip
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE d.id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : DailyPayslip::fromRow($row);
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): DailyPayslip
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO daily_payslips (period_id, employee_id, employee_name, employee_code, category, daily_wage,
                days_present, base_total, overtime_minutes, overtime_total, deduction, take_home_pay, details)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $data["period_id"],
            $data["employee_id"],
            $data["employee_name"],
            $data["employee_code"] ?? null,
            $data["category"],
            $data["daily_wage"],
            $data["days_present"],
            $data["base_total"],
            $data["overtime_minutes"],
            $data["overtime_total"],
            $data["deduction"] ?? 0,
            $data["take_home_pay"],
            $data["details"] ?? "{}",
        ]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    public function deleteByPeriod(int $periodId): void
    {
        $this->pdo->prepare("DELETE FROM daily_payslips WHERE period_id = ?")->execute([$periodId]);
    }

    public function countUnreadFinalForEmployee(int $employeeId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM daily_payslips d
             JOIN payroll_periods p ON p.id = d.period_id
             WHERE d.employee_id = ? AND p.status = 'final' AND d.seen_at IS NULL"
        );
        $stmt->execute([$employeeId]);

        return (int) $stmt->fetchColumn();
    }

    public function markFinalSeenForEmployee(int $employeeId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE daily_payslips d
             JOIN payroll_periods p ON p.id = d.period_id
             SET d.seen_at = NOW()
             WHERE d.employee_id = ? AND p.status = 'final' AND d.seen_at IS NULL"
        );
        $stmt->execute([$employeeId]);
    }

    public function deleteAll(): void
    {
        $this->pdo->exec("DELETE FROM daily_payslips");
    }
}
