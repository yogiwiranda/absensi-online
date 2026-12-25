<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use PDO;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\DailyWage;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\DailyWageRepository;
use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;

class WageService
{
    private DailyWageRepository $repository;
    private EmployeeRepository $employees;

    public function __construct(?PDO $pdo = null)
    {
        $pdo ??= Database::getConnection(Database::defaultEnv());
        $this->repository = new DailyWageRepository($pdo);
        $this->employees = new EmployeeRepository($pdo);
    }

    /** @return DailyWage[] */
    public function findAll(?bool $activeOnly = false): array
    {
        return $this->repository->findAll($activeOnly);
    }

    public function findById(int $id): ?DailyWage
    {
        return $this->repository->findById($id);
    }

    public function effectiveWage(int $employeeId, string $date): ?DailyWage
    {
        return $this->repository->findEffectiveForEmployee($employeeId, $date);
    }

    /** @param array<string,mixed> $input */
    public function create(array $input, int $actorId): DailyWage
    {
        $data = $this->validate($input);
        $data["created_by"] = $actorId;

        return $this->repository->create($data);
    }

    /** @param array<string,mixed> $input */
    public function update(int $id, array $input): void
    {
        if ($this->repository->findById($id) === null) {
            throw new ValidationException("Upah tidak ditemukan");
        }

        $this->repository->update($id, $this->validate($input, $id));
    }

    public function toggle(int $id): bool
    {
        $wage = $this->repository->findById($id);
        if ($wage === null) {
            throw new ValidationException("Upah tidak ditemukan");
        }

        $newState = !$wage->isActive;
        $this->repository->updateIsActive($id, $newState);

        return $newState;
    }

    public function delete(int $id): void
    {
        if ($this->repository->findById($id) === null) {
            throw new ValidationException("Upah tidak ditemukan");
        }

        $this->repository->deleteById($id);
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function validate(array $input, ?int $exceptId = null): array
    {
        $employeeRaw = trim((string) ($input["employee_id"] ?? ""));
        $employeeId = null;
        if ($employeeRaw !== "" && $employeeRaw !== "0") {
            if (!ctype_digit($employeeRaw)) {
                throw new ValidationException("Karyawan tidak valid");
            }
            $employeeId = (int) $employeeRaw;
            if ($this->employees->findById($employeeId) === null) {
                throw new ValidationException("Karyawan tidak ditemukan");
            }
        }

        $amountRaw = trim((string) ($input["amount"] ?? ""));
        if ($amountRaw === "" || !is_numeric($amountRaw)) {
            throw new ValidationException("Nominal upah wajib berupa angka");
        }
        $amount = round((float) $amountRaw, 2);
        if ($amount <= 0) {
            throw new ValidationException("Nominal upah harus lebih dari 0");
        }

        $from = trim((string) ($input["effective_from"] ?? ""));
        if (!EmployeeService::isValidDate($from)) {
            throw new ValidationException("Tanggal mulai berlaku tidak valid (YYYY-MM-DD)");
        }

        $toRaw = trim((string) ($input["effective_to"] ?? ""));
        $to = null;
        if ($toRaw !== "") {
            if (!EmployeeService::isValidDate($toRaw)) {
                throw new ValidationException("Tanggal akhir berlaku tidak valid (YYYY-MM-DD)");
            }
            if ($toRaw < $from) {
                throw new ValidationException("Tanggal akhir berlaku harus sama atau setelah tanggal mulai");
            }
            $to = $toRaw;
        }

        if ($this->repository->hasOverlap($employeeId, $from, $to, $exceptId)) {
            throw new ValidationException(
                $employeeId === null
                    ? "Sudah ada upah global aktif yang overlap pada rentang tanggal tersebut"
                    : "Sudah ada upah aktif karyawan ini yang overlap pada rentang tanggal tersebut"
            );
        }

        return [
            "employee_id" => $employeeId,
            "amount" => $amount,
            "effective_from" => $from,
            "effective_to" => $to,
            "is_active" => !empty($input["is_active"]),
        ];
    }
}
