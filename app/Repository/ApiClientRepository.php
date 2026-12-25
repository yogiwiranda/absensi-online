<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use PDO;
use Programmerkeren\AbsensiOnline\Domain\ApiClient;

class ApiClientRepository
{
    private const SELECT = "SELECT c.*, u.name AS owner_name, u.email AS owner_email
        FROM api_clients c JOIN users u ON u.id = c.user_id";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return ApiClient[] */
    public function findAll(): array
    {
        $stmt = $this->pdo->query(self::SELECT . " ORDER BY c.id DESC");

        return array_map(static fn (array $row) => ApiClient::fromRow($row), $stmt->fetchAll());
    }

    public function findById(int $id): ?ApiClient
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE c.id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : ApiClient::fromRow($row);
    }

    public function findByTokenHash(string $hash): ?ApiClient
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE c.token_hash = ?");
        $stmt->execute([$hash]);
        $row = $stmt->fetch();

        return $row === false ? null : ApiClient::fromRow($row);
    }

    public function create(
        string $name,
        string $description,
        string $tokenHash,
        string $scopes,
        ?int $expiresAt,
        bool $isActive,
        int $userId
    ): ApiClient {
        $this->pdo->prepare(
            "INSERT INTO api_clients (name, description, token_hash, scopes, expires_at, is_active, user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        )->execute([$name, $description, $tokenHash, $scopes, $expiresAt, $isActive ? 1 : 0, $userId]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    public function updateTokenHash(int $id, string $tokenHash): void
    {
        $this->pdo->prepare("UPDATE api_clients SET token_hash = ? WHERE id = ?")->execute([$tokenHash, $id]);
    }

    public function updateIsActive(int $id, bool $isActive): void
    {
        $this->pdo->prepare("UPDATE api_clients SET is_active = ? WHERE id = ?")->execute([$isActive ? 1 : 0, $id]);
    }

    public function deleteById(int $id): void
    {
        $this->pdo->prepare("DELETE FROM api_clients WHERE id = ?")->execute([$id]);
    }

    public function deleteAll(): void
    {
        $this->pdo->exec("DELETE FROM api_clients");
    }
}
