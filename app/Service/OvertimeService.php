<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\OvertimeRequest;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;
use Programmerkeren\AbsensiOnline\Repository\OvertimeRequestRepository;

class OvertimeService
{
    private OvertimeRequestRepository $repository;
    private EmployeeRepository $employees;

    public function __construct(?PDO $pdo = null)
    {
        $pdo ??= Database::getConnection(Database::defaultEnv());
        $this->repository = new OvertimeRequestRepository($pdo);
        $this->employees = new EmployeeRepository($pdo);
    }

    /** @return OvertimeRequest[] */
    public function findAll(?string $status = null, ?int $employeeId = null): array
    {
        return $this->repository->findAll($status, $employeeId);
    }

    public function findById(int $id): ?OvertimeRequest
    {
        return $this->repository->findById($id);
    }

    public function countPending(): int
    {
        return $this->repository->countPending();
    }

    public function countUnreadResultsForEmployee(int $employeeId): int
    {
        return $this->repository->countUnreadResultsForEmployee($employeeId);
    }

    public function markResultsSeenForEmployee(int $employeeId): void
    {
        $this->repository->markResultsSeenForEmployee($employeeId);
    }

    public function create(
        int $employeeId,
        string $date,
        string $startTime,
        string $endTime,
        string $description
    ): OvertimeRequest {
        $employee = $this->employees->findById($employeeId);
        if ($employee === null || !$employee->isActive) {
            throw new ValidationException("Data karyawan tidak ditemukan atau nonaktif");
        }

        $date = trim($date);
        if (!EmployeeService::isValidDate($date)) {
            throw new ValidationException("Tanggal lembur tidak valid (YYYY-MM-DD)");
        }
        if ($date < $this->todayWib()) {
            throw new ValidationException("Tanggal lembur tidak boleh mundur");
        }

        $startTime = self::normalizeTime($startTime, "Jam mulai");
        $endTime = self::normalizeTime($endTime, "Jam selesai");

        $startMinutes = self::minutesOf($startTime);
        $endMinutes = self::minutesOf($endTime);
        if ($endMinutes <= $startMinutes) {
            throw new ValidationException("Jam selesai harus lebih besar dari jam mulai");
        }

        $description = trim($description);
        if ($description === "") {
            throw new ValidationException("Uraian pekerjaan lembur wajib diisi");
        }
        if (mb_strlen($description) > 500) {
            throw new ValidationException("Uraian maksimal 500 karakter");
        }

        if ($this->repository->hasOverlap($employeeId, $date, $startTime, $endTime)) {
            throw new ValidationException("Lembur overlap dengan pengajuan lain yang pending/approved pada tanggal tersebut");
        }

        return $this->repository->create(
            $employeeId,
            $date,
            $startTime,
            $endTime,
            $endMinutes - $startMinutes,
            $description
        );
    }

    public function approve(int $id, int $reviewerId, string $note = ""): void
    {
        $request = $this->requirePending($id);
        $this->guardSelf($request, $reviewerId);
        $note = trim($note);

        $this->repository->updateReview($id, "approved", $reviewerId, $note === "" ? null : $note);
    }

    public function reject(int $id, int $reviewerId, string $note = ""): void
    {
        $request = $this->requirePending($id);
        $this->guardSelf($request, $reviewerId);
        $note = trim($note);

        $this->repository->updateReview($id, "rejected", $reviewerId, $note === "" ? null : $note);
    }

    private function requirePending(int $id): OvertimeRequest
    {
        $request = $this->repository->findById($id);
        if ($request === null) {
            throw new ValidationException("Pengajuan lembur tidak ditemukan");
        }
        if ($request->status !== "pending") {
            throw new ValidationException("Pengajuan lembur sudah diproses");
        }

        return $request;
    }

    private function guardSelf(OvertimeRequest $request, int $reviewerId): void
    {
        if ($request->employeeUserId !== null && $request->employeeUserId === $reviewerId) {
            throw new ValidationException("Tidak dapat memproses pengajuan lembur milik sendiri");
        }
    }

    private static function normalizeTime(string $value, string $label): string
    {
        $value = trim($value);
        if (!preg_match('/^(\d{2}):(\d{2})(?::\d{2})?$/', $value, $m)) {
            throw new ValidationException($label . " tidak valid (HH:MM)");
        }

        $hour = (int) $m[1];
        $minute = (int) $m[2];
        if ($hour > 23 || $minute > 59) {
            throw new ValidationException($label . " tidak valid (HH:MM)");
        }

        return sprintf("%02d:%02d", $hour, $minute);
    }

    private static function minutesOf(string $time): int
    {
        [$hour, $minute] = array_map("intval", explode(":", $time));

        return ($hour * 60) + $minute;
    }

    private function todayWib(): string
    {
        return (new DateTimeImmutable("now", new DateTimeZone("Asia/Jakarta")))->format("Y-m-d");
    }
}
