<?php

declare(strict_types=1);

function getDatabaseConfig(): array
{
    if (class_exists(\Dotenv\Dotenv::class) && is_file(__DIR__ . "/../.env")) {
        \Dotenv\Dotenv::createImmutable(__DIR__ . "/../")->safeLoad();
    }

    return [
        "host" => $_ENV["DB_HOST"] ?? "127.0.0.1",
        "port" => $_ENV["DB_PORT"] ?? "3306",
        "database" => $_ENV["DB_NAME"] ?? "absensi_online",
        "username" => $_ENV["DB_USER"] ?? "root",
        "password" => $_ENV["DB_PASS"] ?? "",
        "database_test" => $_ENV["DB_NAME_TEST"] ?? "absensi_online_test",
    ];
}
