<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use DateTimeImmutable;
use PDO;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\ApiClient;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\ApiClientRepository;

class ApiClientService
{
    public const KEY_PREFIX = "absk_";

    private ApiClientRepository $repository;
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection(Database::defaultEnv());
        $this->repository = new ApiClientRepository($this->pdo);
    }

    /** @return ApiClient[] */
    public function findAll(): array
    {
        return $this->repository->findAll();
    }

    public function findById(int $id): ?ApiClient
    {
        return $this->repository->findById($id);
    }

    public function findByKey(string $token): ?ApiClient
    {
        $token = trim($token);
        if (!str_starts_with($token, self::KEY_PREFIX)) {
            return null;
        }

        return $this->repository->findByTokenHash(self::hashKey($token));
    }

    /**
     * @param array<string, mixed> $input
     * @return array{client: ApiClient, key: string}
     */
    public function create(array $input, int $actorId): array
    {
        $name = trim((string) ($input["name"] ?? ""));
        $description = trim((string) ($input["description"] ?? ""));
        $scopes = $this->validateScopes($input["scopes"] ?? []);
        $expiresAt = $this->parseExpiry((string) ($input["expires_at"] ?? ""));
        $isActive = !empty($input["is_active"]);

        if ($name === "") {
            throw new ValidationException("Nama aplikasi client wajib diisi");
        }
        if (mb_strlen($name) > 120) {
            throw new ValidationException("Nama aplikasi client maksimal 120 karakter");
        }
        if (mb_strlen($description) > 255) {
            throw new ValidationException("Deskripsi maksimal 255 karakter");
        }

        $key = $this->generateKey();
        $client = $this->repository->create(
            $name,
            $description,
            self::hashKey($key),
            implode(",", $scopes),
            $expiresAt,
            $isActive,
            $actorId
        );

        return ["client" => $client, "key" => $key];
    }

    /** @return array{client: ApiClient, key: string} */
    public function regenerate(int $id): array
    {
        $client = $this->repository->findById($id);
        if ($client === null) {
            throw new ValidationException("API client tidak ditemukan");
        }

        $key = $this->generateKey();
        $this->repository->updateTokenHash($id, self::hashKey($key));

        return ["client" => $this->repository->findById($id), "key" => $key];
    }

    /** @return bool status baru */
    public function toggle(int $id): bool
    {
        $client = $this->repository->findById($id);
        if ($client === null) {
            throw new ValidationException("API client tidak ditemukan");
        }

        $newStatus = !$client->isActive;
        $this->repository->updateIsActive($id, $newStatus);

        return $newStatus;
    }

    public function delete(int $id): void
    {
        if ($this->repository->findById($id) === null) {
            throw new ValidationException("API client tidak ditemukan");
        }

        $this->repository->deleteById($id);
    }

    public static function hashKey(string $key): string
    {
        return hash("sha256", $key);
    }

    private function generateKey(): string
    {
        return self::KEY_PREFIX . bin2hex(random_bytes(32));
    }

    /**
     * @param mixed $raw
     * @return string[]
     */
    private function validateScopes(mixed $raw): array
    {
        $requested = array_values(array_filter((array) $raw, "is_string"));
        $valid = (new PermissionService($this->pdo))->allKeys();

        foreach ($requested as $scope) {
            if (!in_array($scope, $valid, true)) {
                throw new ValidationException("Hak akses tidak dikenal: " . $scope);
            }
        }

        if ($requested === []) {
            throw new ValidationException("Pilih minimal satu hak akses (scope) untuk client ini");
        }

        return array_values(array_unique($requested));
    }

    private function parseExpiry(string $raw): ?int
    {
        $raw = trim($raw);
        if ($raw === "") {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat("!Y-m-d", $raw);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors["warning_count"] > 0 || $errors["error_count"] > 0))) {
            throw new ValidationException("Format masa berlaku harus YYYY-MM-DD");
        }

        $today = new DateTimeImmutable("today");
        if ($date < $today) {
            throw new ValidationException("Masa berlaku tidak boleh di masa lalu");
        }

        return $date->setTime(23, 59, 59)->getTimestamp();
    }
}
