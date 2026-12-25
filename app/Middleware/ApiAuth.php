<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Middleware;

use PDO;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\ApiClient;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Repository\UserRepository;
use Programmerkeren\AbsensiOnline\Service\ApiClientService;
use Programmerkeren\AbsensiOnline\Service\PermissionService;

class ApiAuth implements Middleware
{
    private static ?User $user = null;
    private static ?ApiClient $client = null;
    private static bool $denied = false;
    private PDO $pdo;
    private ?string $requiredPermission;

    public function __construct(?string $permission = null, ?PDO $pdo = null)
    {
        $this->requiredPermission = $permission;
        $this->pdo = $pdo ?? Database::getConnection(Database::defaultEnv());
    }

    public static function user(): ?User
    {
        return self::$user;
    }

    public static function client(): ?ApiClient
    {
        return self::$client;
    }

    public static function denied(): bool
    {
        return self::$denied;
    }

    public static function reset(): void
    {
        self::$user = null;
        self::$client = null;
        self::$denied = false;
    }

    public function before(): void
    {
        self::reset();

        $key = (string) ($_SERVER["HTTP_X_API_KEY"] ?? "");
        if ($key === "") {
            $this->deny(401, "API key tidak dikirim pada header X-API-Key");
            return;
        }

        $client = (new ApiClientService($this->pdo))->findByKey($key);
        if ($client === null) {
            $this->deny(401, "API key tidak valid");
            return;
        }
        if (!$client->isActive) {
            $this->deny(401, "API client nonaktif");
            return;
        }
        if ($client->isExpired()) {
            $this->deny(401, "API key sudah kedaluwarsa");
            return;
        }

        $owner = (new UserRepository($this->pdo))->findById($client->userId);
        if ($owner === null || !$owner->isActive) {
            $this->deny(401, "Pemilik API client tidak aktif");
            return;
        }

        self::$client = $client;
        self::$user = $owner;

        if ($this->requiredPermission !== null && !$this->hasPermission($owner, $client, $this->requiredPermission)) {
            $this->deny(403, "API key tidak memiliki hak akses untuk endpoint ini (" . $this->requiredPermission . ")");
        }
    }

    private function hasPermission(User $owner, ApiClient $client, string $permission): bool
    {
        if ($client->hasScope("*")) {
            return (new PermissionService($this->pdo))->userHas($owner, $permission);
        }
        if (!$client->hasScope($permission)) {
            return false;
        }

        return (new PermissionService($this->pdo))->userHas($owner, $permission);
    }

    private function deny(int $status, string $message): void
    {
        self::$denied = true;
        View::json(["error" => $message], $status);
    }
}
