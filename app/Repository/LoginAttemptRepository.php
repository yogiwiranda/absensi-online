<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use PDO;
use Programmerkeren\AbsensiOnline\Domain\LoginAttempt;

class LoginAttemptRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findByScopeAndKey(string $scope, string $key): ?LoginAttempt
    {
        $stmt = $this->pdo->prepare("SELECT * FROM login_attempts WHERE scope = ? AND attempt_key = ?");
        $stmt->execute([$scope, $key]);
        $row = $stmt->fetch();

        return $row === false ? null : LoginAttempt::fromRow($row);
    }

    public function upsertAttempt(string $scope, string $key, int $attempts, ?string $lockedUntil = null): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO login_attempts (scope, attempt_key, attempts, first_attempt_at, last_attempt_at, locked_until)
             VALUES (?, ?, ?, NOW(), NOW(), ?)
             ON DUPLICATE KEY UPDATE
                attempts = VALUES(attempts),
                first_attempt_at = IF(VALUES(attempts) = 1, NOW(), first_attempt_at),
                last_attempt_at = NOW(),
                locked_until = VALUES(locked_until)"
        );
        $stmt->execute([$scope, $key, $attempts, $lockedUntil]);
    }

    public function reset(string $scope, string $key): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM login_attempts WHERE scope = ? AND attempt_key = ?");
        $stmt->execute([$scope, $key]);
    }

    public function deleteAll(): void
    {
        $this->pdo->exec("DELETE FROM login_attempts");
    }
}
