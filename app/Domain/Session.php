<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Domain;

class Session
{
    public function __construct(
        public string $id,
        public int $userId,
        public int $expiresAt,
        public ?string $csrfToken = null,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: $row["id"],
            userId: (int) $row["user_id"],
            expiresAt: (int) $row["expires_at"],
            csrfToken: $row["csrf_token"] ?? null,
        );
    }
}
