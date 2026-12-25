<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Config;

use PDO;

class Database
{
    private static ?PDO $pdo = null;

    public static function defaultEnv(): string
    {
        return strtolower((string) getenv("mode")) === "test" ? "test" : "prod";
    }

    public static function getConnection(string $env = "test"): PDO
    {
        if (self::$pdo === null) {
            $config = getDatabaseConfig();
            $database = $env === "test" ? $config["database_test"] : $config["database"];

            self::$pdo = new PDO(
                sprintf(
                    "mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4",
                    $config["host"],
                    $config["port"],
                    $database
                ),
                $config["username"],
                $config["password"],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+07:00'",
                ]
            );
        }

        return self::$pdo;
    }

    public static function freshConnection(string $env = "prod"): PDO
    {
        $config = getDatabaseConfig();
        $database = $env === "test" ? $config["database_test"] : $config["database"];

        return new PDO(
            sprintf(
                "mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4",
                $config["host"],
                $config["port"],
                $database
            ),
            $config["username"],
            $config["password"],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+07:00'",
            ]
        );
    }

    public static function beginTransaction(): void
    {
        self::getConnection()->beginTransaction();
    }

    public static function commitTransaction(): void
    {
        self::getConnection()->commit();
    }

    public static function rollbackTransaction(): void
    {
        if (self::getConnection()->inTransaction()) {
            self::getConnection()->rollBack();
        }
    }
}
