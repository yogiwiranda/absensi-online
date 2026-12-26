<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use PDO;
use Programmerkeren\AbsensiOnline\Domain\Employee;

class EmployeeRepository
{
    private const SELECT = "SELECT e.*, u.email AS user_email, d.name AS division_name
        FROM employees e
        LEFT JOIN users u ON u.id = e.user_id
        LEFT JOIN divisions d ON d.id = e.division_id";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return Employee[] */
    public function findAll(?string $search = null, ?string $category = null, ?bool $activeOnly = false): array
    {
        $sql = self::SELECT . " WHERE 1=1";
        $params = [];

        if ($search !== null && trim($search) !== "") {
            $sql .= " AND (e.name LIKE ? OR e.nip LIKE ? OR e.position LIKE ? OR d.name LIKE ?)";
            $like = "%" . trim($search) . "%";
            $params = array_merge($params, [$like, $like, $like, $like]);
        }
        if ($category !== null && $category !== "") {
            $sql .= " AND e.category = ?";
            $params[] = $category;
        }
        if ($activeOnly) {
            $sql .= " AND e.is_active = 1";
        }
        $sql .= " ORDER BY e.name ASC, e.id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(static fn (array $row) => Employee::fromRow($row), $stmt->fetchAll());
    }

    public function findById(int $id): ?Employee
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE e.id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : Employee::fromRow($row);
    }

    public function findByUserId(int $userId): ?Employee
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE e.user_id = ?");
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        return $row === false ? null : Employee::fromRow($row);
    }

    /** @return Employee[] */
    public function findActiveByCategory(string $category): array
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE e.is_active = 1 AND e.category = ? ORDER BY e.name ASC");
        $stmt->execute([$category]);

        return array_map(static fn (array $row) => Employee::fromRow($row), $stmt->fetchAll());
    }

    public function isNipTaken(string $nip, ?int $exceptId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM employees WHERE nip = ?";
        $params = [$nip];
        if ($exceptId !== null) {
            $sql .= " AND id <> ?";
            $params[] = $exceptId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function isUserLinked(int $userId, ?int $exceptEmployeeId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM employees WHERE user_id = ?";
        $params = [$userId];
        if ($exceptEmployeeId !== null) {
            $sql .= " AND id <> ?";
            $params[] = $exceptEmployeeId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() > 0;
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): Employee
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO employees (user_id, division_id, nip, name, category, position, phone, join_date, is_active, face_descriptor, face_photo, is_dummy)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $data["user_id"] ?? null,
            $data["division_id"] ?? null,
            $data["nip"] ?? null,
            $data["name"],
            $data["category"],
            $data["position"] ?? null,
            $data["phone"] ?? null,
            $data["join_date"] ?? null,
            !empty($data["is_active"]) ? 1 : 0,
            $data["face_descriptor"] ?? null,
            $data["face_photo"] ?? null,
            !empty($data["is_dummy"]) ? 1 : 0,
        ]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE employees SET user_id = ?, division_id = ?, nip = ?, name = ?, category = ?, position = ?, phone = ?, join_date = ?, is_active = ?
             WHERE id = ?"
        );
        $stmt->execute([
            $data["user_id"] ?? null,
            $data["division_id"] ?? null,
            $data["nip"] ?? null,
            $data["name"],
            $data["category"],
            $data["position"] ?? null,
            $data["phone"] ?? null,
            $data["join_date"] ?? null,
            !empty($data["is_active"]) ? 1 : 0,
            $id,
        ]);
    }

    public function updateFace(int $id, ?string $descriptor, ?string $photo): void
    {
        $this->pdo->prepare("UPDATE employees SET face_descriptor = ?, face_photo = ? WHERE id = ?")
            ->execute([$descriptor, $photo, $id]);
    }

    public function updateIsActive(int $id, bool $isActive): void
    {
        $this->pdo->prepare("UPDATE employees SET is_active = ? WHERE id = ?")
            ->execute([$isActive ? 1 : 0, $id]);
    }

    public function deleteById(int $id): void
    {
        $this->pdo->prepare("DELETE FROM employees WHERE id = ?")->execute([$id]);
    }

    public function deleteAll(): void
    {
        $this->pdo->exec("DELETE FROM employees");
    }
}
