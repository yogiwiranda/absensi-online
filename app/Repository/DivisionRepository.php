<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use PDO;
use Programmerkeren\AbsensiOnline\Domain\Division;

class DivisionRepository
{
    private const SELECT = "SELECT d.*, (SELECT COUNT(*) FROM employees e WHERE e.division_id = d.id) AS employee_count
        FROM divisions d";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return Division[] */
    public function findAll(bool $activeOnly = false): array
    {
        $sql = self::SELECT;
        if ($activeOnly) {
            $sql .= " WHERE d.is_active = 1";
        }
        $sql .= " ORDER BY d.is_active DESC, d.name ASC, d.id ASC";

        return array_map(static fn (array $row) => Division::fromRow($row), $this->pdo->query($sql)->fetchAll());
    }

    public function findById(int $id): ?Division
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE d.id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : Division::fromRow($row);
    }

    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM divisions WHERE LOWER(name) = LOWER(?)";
        $params = [$name];
        if ($exceptId !== null) {
            $sql .= " AND id <> ?";
            $params[] = $exceptId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function countEmployees(int $id): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM employees WHERE division_id = ?");
        $stmt->execute([$id]);

        return (int) $stmt->fetchColumn();
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): Division
    {
        $stmt = $this->pdo->prepare("INSERT INTO divisions (name, is_active) VALUES (?, ?)");
        $stmt->execute([$data["name"], !empty($data["is_active"]) ? 1 : 0]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare("UPDATE divisions SET name = ?, is_active = ? WHERE id = ?");
        $stmt->execute([$data["name"], !empty($data["is_active"]) ? 1 : 0, $id]);
    }

    public function updateIsActive(int $id, bool $isActive): void
    {
        $this->pdo->prepare("UPDATE divisions SET is_active = ? WHERE id = ?")
            ->execute([$isActive ? 1 : 0, $id]);
    }

    public function deleteById(int $id): void
    {
        $this->pdo->prepare("DELETE FROM divisions WHERE id = ?")->execute([$id]);
    }
}
