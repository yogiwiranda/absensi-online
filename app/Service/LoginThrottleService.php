<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use DateTimeImmutable;
use PDO;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Repository\LoginAttemptRepository;

class LoginThrottleService
{
    private const MAX_LOGIN = 5;
    private const MAX_IP = 20;
    private const WINDOW_SECONDS = 900;
    private const LOCK_SECONDS = 900;

    private LoginAttemptRepository $repository;

    public function __construct(?PDO $pdo = null)
    {
        $this->repository = new LoginAttemptRepository($pdo ?? Database::getConnection(Database::defaultEnv()));
    }

    /** @return int|null sisa menit terkunci, atau null bila boleh login */
    public function check(string $identifier, string $ip): ?int
    {
        $lockedUntil = $this->lockedUntil("username", $identifier);
        if ($lockedUntil === null) {
            $lockedUntil = $this->lockedUntil("ip", $ip);
        }

        return $lockedUntil;
    }

    public function recordFailure(string $identifier, string $ip): void
    {
        $this->bump("username", $identifier, self::MAX_LOGIN, self::LOCK_SECONDS);
        $this->bump("ip", $ip, self::MAX_IP, self::LOCK_SECONDS);
    }

    public function reset(string $identifier): void
    {
        $this->repository->reset("username", $identifier);
    }

    private function lockedUntil(string $scope, string $key): ?int
    {
        $attempt = $this->repository->findByScopeAndKey($scope, $key);
        if ($attempt === null || $attempt->lockedUntil === null) {
            return null;
        }

        $locked = strtotime($attempt->lockedUntil);
        if ($locked === false || $locked <= time()) {
            return null;
        }

        return (int) ceil(($locked - time()) / 60);
    }

    private function bump(string $scope, string $key, int $maxAttempts, int $lockSeconds): void
    {
        $now = new DateTimeImmutable();
        $attempt = $this->repository->findByScopeAndKey($scope, $key);

        if ($attempt === null) {
            $this->repository->upsertAttempt($scope, $key, 1);
            return;
        }

        $first = strtotime($attempt->firstAttemptAt);
        if ($first === false || $now->getTimestamp() - $first > self::WINDOW_SECONDS) {
            $this->repository->upsertAttempt($scope, $key, 1);
            return;
        }

        $attempts = $attempt->attempts + 1;
        $locked = $attempts >= $maxAttempts
            ? $now->modify("+" . $lockSeconds . " seconds")->format("Y-m-d H:i:s")
            : null;

        $this->repository->upsertAttempt($scope, $key, $attempts, $locked);
    }
}
