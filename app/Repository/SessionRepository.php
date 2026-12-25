<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use PDO;
use Programmerkeren\AbsensiOnline\Domain\Session;
use Programmerkeren\AbsensiOnline\Domain\User;

class SessionRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function save(string $id, int $userId, int $expiresAt): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO sessions (id, user_id, expires_at) VALUES (?, ?, ?)"
        );
        $stmt->execute([$id, $userId, $expiresAt]);
    }

    public function findById(string $id): ?Session
    {
        $stmt = $this->pdo->prepare("SELECT * FROM sessions WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : Session::fromRow($row);
    }

    public function findUserBySessionId(string $id): ?User
    {
        $stmt = $this->pdo->prepare(
            "SELECT u.* FROM sessions s JOIN users u ON u.id = s.user_id WHERE s.id = ? AND s.expires_at > ?"
        );
        $stmt->execute([$id, time()]);
        $row = $stmt->fetch();

        return $row === false ? null : User::fromRow($row);
    }

    public function deleteById(string $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM sessions WHERE id = ?");
        $stmt->execute([$id]);
    }

    public function deleteExpired(): void
    {
        $this->pdo->prepare("DELETE FROM sessions WHERE expires_at <= ?")->execute([time()]);
    }

    public function updateCsrfToken(string $id, string $token): void
    {
        $this->pdo->prepare("UPDATE sessions SET csrf_token = ? WHERE id = ?")->execute([$token, $id]);
    }

    public function findCsrfToken(string $id): ?string
    {
        $stmt = $this->pdo->prepare("SELECT csrf_token FROM sessions WHERE id = ?");
        $stmt->execute([$id]);
        $value = $stmt->fetchColumn();

        return $value === false ? null : (string) $value;
    }

    public function deleteAll(): void
    {
        $this->pdo->exec("DELETE FROM sessions");
    }
}
