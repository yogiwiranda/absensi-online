<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Domain;

class ApiClient
{
    public function __construct(
        public int $id,
        public string $name,
        public string $description,
        public string $scopes,
        public ?int $expiresAt,
        public bool $isActive,
        public int $userId,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        public ?string $ownerName = null,
        public ?string $ownerEmail = null,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row["id"],
            name: $row["name"],
            description: $row["description"] ?? "",
            scopes: $row["scopes"] ?? "",
            expiresAt: $row["expires_at"] === null ? null : (int) $row["expires_at"],
            isActive: (bool) $row["is_active"],
            userId: (int) $row["user_id"],
            createdAt: $row["created_at"] ?? null,
            updatedAt: $row["updated_at"] ?? null,
            ownerName: $row["owner_name"] ?? null,
            ownerEmail: $row["owner_email"] ?? null,
        );
    }

    /** @return string[] */
    public function scopeList(): array
    {
        if ($this->scopes === "") {
            return [];
        }

        return array_values(array_filter(explode(",", $this->scopes), static fn (string $scope) => $scope !== ""));
    }

    public function hasScope(string $key): bool
    {
        return in_array($key, $this->scopeList(), true);
    }

    public function isExpired(?int $now = null): bool
    {
        return $this->expiresAt !== null && $this->expiresAt < ($now ?? time());
    }

    public function canAuthenticate(?int $now = null): bool
    {
        return $this->isActive && !$this->isExpired($now);
    }
}
