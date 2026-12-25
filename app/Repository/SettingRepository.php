<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use PDO;

class SettingRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $stmt = $this->pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();

        return $value === false ? $default : (string) $value;
    }

    public function set(string $key, string $value): void
    {
        $this->pdo->prepare(
            "INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()"
        )->execute([$key, $value]);
    }

    public function has(string $key): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM app_settings WHERE setting_key = ?");
        $stmt->execute([$key]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /** @return array<string,string> */
    public function getMany(array $keys): array
    {
        $result = [];
        $placeholders = implode(",", array_fill(0, count($keys), "?"));

        $stmt = $this->pdo->prepare("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ($placeholders)");
        $stmt->execute($keys);

        foreach ($stmt->fetchAll() as $row) {
            $result[$row["setting_key"]] = (string) $row["setting_value"];
        }

        foreach ($keys as $key) {
            if (!isset($result[$key])) {
                $result[$key] = "";
            }
        }

        return $result;
    }

    public function deleteAll(): void
    {
        $this->pdo->exec("DELETE FROM app_settings");
    }
}
