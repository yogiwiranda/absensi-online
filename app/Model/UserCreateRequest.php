<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Model;

class UserCreateRequest
{
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
        public string $role = "user",
        public bool $isActive = false,
    ) {
    }

    public static function fromPost(array $post): self
    {
        return new self(
            name: trim((string) ($post["name"] ?? "")),
            email: trim((string) ($post["email"] ?? "")),
            password: (string) ($post["password"] ?? ""),
            role: (string) ($post["role"] ?? "user"),
            isActive: !empty($post["is_active"]),
        );
    }
}
