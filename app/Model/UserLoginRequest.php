<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Model;

class UserLoginRequest
{
    public function __construct(
        public string $email,
        public string $password,
        public ?string $ip = null,
    ) {
    }

    public static function fromPost(array $post, string $ip = ""): self
    {
        return new self(
            email: trim((string) ($post["email"] ?? "")),
            password: (string) ($post["password"] ?? ""),
            ip: $ip !== "" ? $ip : null,
        );
    }
}
