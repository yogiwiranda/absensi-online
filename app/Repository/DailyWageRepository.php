<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use PDO;
use Programmerkeren\AbsensiOnline\Domain\DailyWage;

class DailyWageRepository
{
    private const SELECT = "SELECT w.*, e.name AS employee_name, e.nip AS employee_nip
        FROM daily_wages w LEFT JOIN employees e ON e.id = w.employee_id";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return DailyWage[] */
    public function findAll(?bool $activeOnly = false): array
    {
        $sql = self::SELECT;
        if ($activeOnly) {
            $sql .= " WHERE w.is_active = 1";
        }
        $sql .= " ORDER BY w.is_active DESC, (w.employee_id IS NULL) DESC, w.effective_from DESC, w.id DESC";

        return array_map(static fn (array $row) => DailyWage::fromRow($row), $this->pdo->query($sql)->fetchAll());
    }

    public function findById(int $id): ?DailyWage
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE w.id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : DailyWage::fromRow($row);
    }

    public function findEffectiveForEmployee(int $employeeId, string $date): ?DailyWage
    {
        $stmt = $this->pdo->prepare(
            self::SELECT .
            " WHERE w.is_active = 1
                AND w.effective_from <= ?
                AND (w.effective_to IS NULL OR w.effective_to >= ?)
                AND (w.employee_id = ? OR w.employee_id IS NULL)
              ORDER BY (w.employee_id IS NULL) ASC, w.effective_from DESC, w.id DESC
              LIMIT 1"
        );
        $stmt->execute([$date, $date, $employeeId]);
        $row = $stmt->fetch();

        return $row === false ? null : DailyWage::fromRow($row);
    }

    public function hasOverlap(?int $employeeId, string $from, ?string $to, ?int $exceptId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM daily_wages
                WHERE is_active = 1
                  AND employee_id <=> ?
                  AND effective_from <= ?
                  AND COALESCE(effective_to, '9999-12-31') >= ?";
        $params = [$employeeId, $to ?? "9999-12-31", $from];
        if ($exceptId !== null) {
            $sql .= " AND id <> ?";
            $params[] = $exceptId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): DailyWage
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO daily_wages (employee_id, amount, effective_from, effective_to, is_active, created_by)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $data["employee_id"] ?? null,
            $data["amount"],
            $data["effective_from"],
            $data["effective_to"] ?? null,
            !empty($data["is_active"]) ? 1 : 0,
            $data["created_by"] ?? null,
        ]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE daily_wages SET employee_id = ?, amount = ?, effective_from = ?, effective_to = ?, is_active = ?
             WHERE id = ?"
        );
        $stmt->execute([
            $data["employee_id"] ?? null,
            $data["amount"],
            $data["effective_from"],
            $data["effective_to"] ?? null,
            !empty($data["is_active"]) ? 1 : 0,
            $id,
        ]);
    }

    public function updateIsActive(int $id, bool $isActive): void
    {
        $this->pdo->prepare("UPDATE daily_wages SET is_active = ? WHERE id = ?")
            ->execute([$isActive ? 1 : 0, $id]);
    }

    public function deleteById(int $id): void
    {
        $this->pdo->prepare("DELETE FROM daily_wages WHERE id = ?")->execute([$id]);
    }

    public function deleteAll(): void
    {
        $this->pdo->exec("DELETE FROM daily_wages");
    }
}
