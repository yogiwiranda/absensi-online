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
        public string $nip = "",
        public string $category = "harian",
        public string $divisionId = "",
        public string $position = "",
        public string $phone = "",
        public string $joinDate = "",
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
            nip: trim((string) ($post["nip"] ?? "")),
            category: trim((string) ($post["category"] ?? "harian")),
            divisionId: trim((string) ($post["division_id"] ?? "")),
            position: trim((string) ($post["position"] ?? "")),
            phone: trim((string) ($post["phone"] ?? "")),
            joinDate: trim((string) ($post["join_date"] ?? "")),
        );
    }
}
