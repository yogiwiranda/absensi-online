<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use DateTimeImmutable;
use PDO;
use Programmerkeren\AbsensiOnline\App\Image;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\DivisionRepository;
use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;
use Programmerkeren\AbsensiOnline\Repository\UserRepository;

class EmployeeService
{
    private const CATEGORIES = ["tetap", "kontrak", "harian"];
    private const DESCRIPTOR_LENGTH = 128;

    private PDO $pdo;
    private EmployeeRepository $repository;
    private UserRepository $users;
    private DivisionRepository $divisions;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection(Database::defaultEnv());
        $this->repository = new EmployeeRepository($this->pdo);
        $this->users = new UserRepository($this->pdo);
        $this->divisions = new DivisionRepository($this->pdo);
    }

    /** @return Employee[] */
    public function findAll(?string $search = null, ?string $category = null, ?bool $activeOnly = false): array
    {
        return $this->repository->findAll($search, $category, $activeOnly);
    }

    public function findById(int $id): ?Employee
    {
        return $this->repository->findById($id);
    }

    public function findByUserId(int $userId): ?Employee
    {
        return $this->repository->findByUserId($userId);
    }

    /** @param array<string,mixed> $input */
    public function create(array $input): Employee
    {
        $data = $this->validate($input);

        return $this->repository->create($data);
    }

    /** @param array<string,mixed> $input */
    public function update(int $id, array $input): void
    {
        $employee = $this->repository->findById($id);
        if ($employee === null) {
            throw new ValidationException("Karyawan tidak ditemukan");
        }

        $this->repository->update($id, $this->validate($input, $id));
    }

    public function toggleActive(int $id): bool
    {
        $employee = $this->repository->findById($id);
        if ($employee === null) {
            throw new ValidationException("Karyawan tidak ditemukan");
        }

        $newState = !$employee->isActive;
        $this->repository->updateIsActive($id, $newState);

        return $newState;
    }

    public function delete(int $id): void
    {
        $employee = $this->repository->findById($id);
        if ($employee === null) {
            throw new ValidationException("Karyawan tidak ditemukan");
        }

        try {
            $this->repository->deleteById($id);
        } catch (\PDOException) {
            throw new ValidationException("Karyawan tidak dapat dihapus karena sudah memiliki data slip gaji");
        }

        if ($employee->facePhoto !== null) {
            Image::delete($employee->facePhoto);
        }
    }

    public function enrollFace(int $id, mixed $rawDescriptor, ?array $photoFile = null): Employee
    {
        $employee = $this->repository->findById($id);
        if ($employee === null) {
            throw new ValidationException("Karyawan tidak ditemukan");
        }

        $vector = self::parseDescriptor($rawDescriptor);
        $photoPath = $employee->facePhoto;

        if (Image::hasUpload($photoFile)) {
            $filename = Image::upload($photoFile, rtrim(UPLOAD_PATH, "/") . "/faces");
            $newPath = "faces/" . $filename;
            $this->repository->updateFace($id, json_encode($vector), $newPath);
            if ($employee->facePhoto !== null && $employee->facePhoto !== $newPath) {
                Image::delete($employee->facePhoto);
            }
            $updated = $this->repository->findById($id);
            return $updated;
        }

        $this->repository->updateFace($id, json_encode($vector), $photoPath);

        return $this->repository->findById($id);
    }

    public function removeFace(int $id): void
    {
        $employee = $this->repository->findById($id);
        if ($employee === null) {
            throw new ValidationException("Karyawan tidak ditemukan");
        }

        if ($employee->facePhoto !== null) {
            Image::delete($employee->facePhoto);
        }

        $this->repository->updateFace($id, null, null);
    }

    /** @return float[] */
    public static function parseDescriptor(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = $decoded;
        }

        if (!is_array($raw) || $raw === []) {
            throw new ValidationException("Data verifikasi wajah tidak valid (descriptor 128 dimensi)");
        }

        $vector = [];
        foreach ($raw as $value) {
            if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
                throw new ValidationException("Data verifikasi wajah tidak valid (descriptor 128 dimensi)");
            }
            $number = (float) $value;
            if (!is_finite($number)) {
                throw new ValidationException("Data verifikasi wajah tidak valid (descriptor 128 dimensi)");
            }
            $vector[] = $number;
        }

        if (count($vector) !== self::DESCRIPTOR_LENGTH) {
            throw new ValidationException("Data verifikasi wajah tidak valid (descriptor 128 dimensi)");
        }

        return $vector;
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function validate(array $input, ?int $exceptId = null): array
    {
        $existing = $exceptId !== null ? $this->repository->findById($exceptId) : null;
        $name = trim((string) ($input["name"] ?? ""));
        $nip = trim((string) ($input["nip"] ?? ""));
        $category = trim((string) ($input["category"] ?? ""));
        $divisionRaw = trim((string) ($input["division_id"] ?? ""));
        $positionRaw = trim((string) ($input["position"] ?? ""));
        $position = $positionRaw === "" ? null : $positionRaw;
        $phoneRaw = trim((string) ($input["phone"] ?? ""));
        $phone = $phoneRaw === "" ? null : $phoneRaw;
        $joinRaw = trim((string) ($input["join_date"] ?? ""));
        $userIdRaw = trim((string) ($input["user_id"] ?? ""));

        if ($name === "") {
            throw new ValidationException("Nama karyawan wajib diisi");
        }
        if ($nip === "") {
            throw new ValidationException("NIP wajib diisi");
        }
        if (mb_strlen($nip) > 30) {
            throw new ValidationException("NIP maksimal 30 karakter");
        }
        if (!in_array($category, self::CATEGORIES, true)) {
            throw new ValidationException("Kategori karyawan tidak valid");
        }
        if ($divisionRaw === "") {
            throw new ValidationException("Divisi wajib dipilih");
        }
        if (!ctype_digit($divisionRaw)) {
            throw new ValidationException("Divisi tidak valid");
        }
        $divisionId = (int) $divisionRaw;
        $division = $this->divisions->findById($divisionId);
        if ($division === null) {
            throw new ValidationException("Divisi tidak ditemukan");
        }
        $isCurrentDivision = $existing !== null && $existing->divisionId === $divisionId;
        if (!$division->isActive && !$isCurrentDivision) {
            throw new ValidationException("Divisi tidak aktif dan tidak dapat dipilih untuk penugasan baru");
        }

        $joinDate = null;
        if ($joinRaw !== "") {
            if (!self::isValidDate($joinRaw)) {
                throw new ValidationException("Tanggal bergabung tidak valid (YYYY-MM-DD)");
            }
            $joinDate = $joinRaw;
        }

        $userId = null;
        if ($userIdRaw !== "") {
            if (!ctype_digit($userIdRaw)) {
                throw new ValidationException("Akun login tidak valid");
            }
            $userId = (int) $userIdRaw;
            if ($this->users->findById($userId) === null) {
                throw new ValidationException("Akun login tidak ditemukan");
            }
            if ($this->repository->isUserLinked($userId, $exceptId)) {
                throw new ValidationException("Akun login sudah tertaut ke karyawan lain");
            }
        }

        if ($this->repository->isNipTaken($nip, $exceptId)) {
            throw new ValidationException("NIP sudah digunakan karyawan lain");
        }

        return [
            "user_id" => $userId,
            "division_id" => $divisionId,
            "nip" => $nip,
            "name" => $name,
            "category" => $category,
            "position" => $position,
            "phone" => $phone,
            "join_date" => $joinDate,
            "is_active" => !empty($input["is_active"]),
        ];
    }

    public static function isValidDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat("!Y-m-d", $value);
        $errors = DateTimeImmutable::getLastErrors();

        return $date !== false
            && $date->format("Y-m-d") === $value
            && ($errors === false || ($errors["warning_count"] === 0 && $errors["error_count"] === 0));
    }
}
