<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\App {
    function header(string $header, bool $replace = true, int $response_code = 0): void
    {
    }

    function setcookie(
        string $name,
        string $value = "",
        array|int $expires_or_options = 0,
        string $path = "",
        string $domain = "",
        bool $secure = false,
        bool $httponly = false
    ): bool {
        return true;
    }
}

namespace Programmerkeren\AbsensiOnline\Service {
    function setcookie(
        string $name,
        string $value = "",
        array|int $expires_or_options = 0,
        string $path = "",
        string $domain = "",
        bool $secure = false,
        bool $httponly = false
    ): bool {
        return true;
    }
}
