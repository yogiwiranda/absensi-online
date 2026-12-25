<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Domain;

class LoginAttempt
{
    public function __construct(
        public int $id,
        public string $scope,
        public string $attemptKey,
        public int $attempts,
        public string $firstAttemptAt,
        public string $lastAttemptAt,
        public ?string $lockedUntil = null,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row["id"],
            scope: $row["scope"],
            attemptKey: $row["attempt_key"],
            attempts: (int) $row["attempts"],
            firstAttemptAt: $row["first_attempt_at"],
            lastAttemptAt: $row["last_attempt_at"],
            lockedUntil: $row["locked_until"] ?? null,
        );
    }
}
