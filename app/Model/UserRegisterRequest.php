<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Model;

class UserRegisterRequest
{
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
    ) {
    }

    public static function fromPost(array $post): self
    {
        return new self(
            name: trim((string) ($post["name"] ?? "")),
            email: trim((string) ($post["email"] ?? "")),
            password: (string) ($post["password"] ?? ""),
        );
    }
}
