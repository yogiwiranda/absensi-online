<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use PDO;

class PermissionRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<array{permission_key:string,module:string,name:string}> */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("SELECT * FROM permissions ORDER BY module, permission_key");

        return $stmt->fetchAll();
    }

    /** @return string[] */
    public function findKeysForRole(string $role): array
    {
        $stmt = $this->pdo->prepare("SELECT permission_key FROM role_permissions WHERE role = ?");
        $stmt->execute([$role]);

        return array_map(static fn (array $row) => $row["permission_key"], $stmt->fetchAll());
    }

    public function roleHas(string $role, string $key): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM role_permissions WHERE role = ? AND permission_key = ?"
        );
        $stmt->execute([$role, $key]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function insertPermission(string $key, string $module, string $name): void
    {
        $this->pdo->prepare(
            "INSERT IGNORE INTO permissions (permission_key, module, name) VALUES (?, ?, ?)"
        )->execute([$key, $module, $name]);
    }

    public function grant(string $role, string $key): void
    {
        $this->pdo->prepare(
            "INSERT IGNORE INTO role_permissions (role, permission_key) VALUES (?, ?)"
        )->execute([$role, $key]);
    }

    public function revoke(string $role, string $key): void
    {
        $this->pdo->prepare(
            "DELETE FROM role_permissions WHERE role = ? AND permission_key = ?"
        )->execute([$role, $key]);
    }

    public function replaceRolePermissions(string $role, array $keys): void
    {
        $this->pdo->prepare("DELETE FROM role_permissions WHERE role = ?")->execute([$role]);
        foreach ($keys as $key) {
            $this->grant($role, $key);
        }
    }

    public function deleteAllPermissions(): void
    {
        $this->pdo->exec("DELETE FROM role_permissions");
        $this->pdo->exec("DELETE FROM permissions");
    }
}
