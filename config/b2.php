<?php

declare(strict_types=1);

function getB2Config(): array
{
    if (class_exists(\Dotenv\Dotenv::class) && is_file(__DIR__ . "/../.env")) {
        \Dotenv\Dotenv::createImmutable(__DIR__ . "/../")->safeLoad();
    }

    $read = static function (string $key): string {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        return is_string($value) ? trim($value) : "";
    };

    $authBaseUrl = $read("B2_AUTH_BASE_URL");

    return [
        "key_id" => $read("B2_KEY_ID"),
        "application_key" => $read("B2_APPLICATION_KEY"),
        "bucket_name" => $read("B2_BUCKET_NAME"),
        "bucket_id" => $read("B2_BUCKET_ID"),
        "auth_base_url" => $authBaseUrl !== "" ? $authBaseUrl : "https://api.backblazeb2.com",
    ];
}

/** @return string[] nama variabel .env yang belum diisi */
function b2ConfigMissing(array $config): array
{
    $missing = [];
    foreach ([
        "key_id" => "B2_KEY_ID",
        "application_key" => "B2_APPLICATION_KEY",
        "bucket_name" => "B2_BUCKET_NAME",
    ] as $key => $envName) {
        if (trim((string) ($config[$key] ?? "")) === "") {
            $missing[] = $envName;
        }
    }

    return $missing;
}
