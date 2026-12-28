<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Programmerkeren\AbsensiOnline\App\Image;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\LeaveRequest;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\AttendanceRepository;
use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;
use Programmerkeren\AbsensiOnline\Repository\LeaveRequestRepository;

class LeaveService
{
    public const TYPES = ["cuti", "izin", "sakit"];

    private PDO $pdo;
    private LeaveRequestRepository $repository;
    private EmployeeRepository $employees;
    private AttendanceRepository $attendances;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection(Database::defaultEnv());
        $this->repository = new LeaveRequestRepository($this->pdo);
        $this->employees = new EmployeeRepository($this->pdo);
        $this->attendances = new AttendanceRepository($this->pdo);
    }

    /** @return LeaveRequest[] */
    public function findAll(?string $status = null, ?int $employeeId = null): array
    {
        return $this->repository->findAll($status, $employeeId);
    }

    public function findById(int $id): ?LeaveRequest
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
        string $type,
        string $startDate,
        string $endDate,
        string $reason,
        ?array $attachmentFile = null
    ): LeaveRequest {
        $employee = $this->employees->findById($employeeId);
        if ($employee === null || !$employee->isActive) {
            throw new ValidationException("Data karyawan tidak ditemukan atau nonaktif");
        }

        $type = trim($type);
        if (!in_array($type, self::TYPES, true)) {
            throw new ValidationException("Jenis pengajuan tidak valid");
        }

        $startDate = trim($startDate);
        $endDate = trim($endDate);
        if (!EmployeeService::isValidDate($startDate) || !EmployeeService::isValidDate($endDate)) {
            throw new ValidationException("Tanggal pengajuan tidak valid (YYYY-MM-DD)");
        }

        $today = $this->todayWib();
        if ($startDate < $today) {
            throw new ValidationException("Tanggal mulai tidak boleh mundur");
        }
        if ($endDate < $startDate) {
            throw new ValidationException("Tanggal selesai harus sama atau setelah tanggal mulai");
        }

        $reason = trim($reason);
        if ($reason === "") {
            throw new ValidationException("Alasan pengajuan wajib diisi");
        }
        if (mb_strlen($reason) > 500) {
            throw new ValidationException("Alasan maksimal 500 karakter");
        }

        if ($this->repository->hasOverlap($employeeId, $startDate, $endDate)) {
            throw new ValidationException("Pengajuan overlap dengan pengajuan lain yang pending/approved");
        }

        $attachment = null;
        if (Image::hasUpload($attachmentFile)) {
            $attachment = "leave/" . Image::upload($attachmentFile, rtrim(UPLOAD_PATH, "/") . "/leave");
        }

        return $this->repository->create($employeeId, $type, $startDate, $endDate, $reason, $attachment);
    }

    public function approve(int $id, int $reviewerId, string $note = ""): void
    {
        $request = $this->requirePending($id);
        $this->guardSelf($request, $reviewerId);

        $note = trim($note);
        $skipped = [];
        $range = $this->dateRange($request->startDate, $request->endDate);

        $this->pdo->beginTransaction();
        try {
            foreach ($range as $date) {
                $existing = $this->attendances->findByEmployeeDate($request->employeeId, $date);
                if ($existing !== null && $existing->clockInAt !== null) {
                    $skipped[] = $date;
                    continue;
                }
                $this->attendances->markLeave(
                    $request->employeeId,
                    $date,
                    $request->type,
                    "Pengajuan #" . $request->id . " (" . $request->type . ")"
                );
            }

            if ($skipped !== []) {
                $extra = "Tanggal dilewati karena sudah ada clock in: " . implode(", ", $skipped);
                $note = $note === "" ? $extra : $note . " | " . $extra;
            }

            $this->repository->updateReview($id, "approved", $reviewerId, $note === "" ? null : $note);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function reject(int $id, int $reviewerId, string $note = ""): void
    {
        $request = $this->requirePending($id);
        $this->guardSelf($request, $reviewerId);

        $note = trim($note);
        $this->repository->updateReview($id, "rejected", $reviewerId, $note === "" ? null : $note);
    }

    private function requirePending(int $id): LeaveRequest
    {
        $request = $this->repository->findById($id);
        if ($request === null) {
            throw new ValidationException("Pengajuan tidak ditemukan");
        }
        if ($request->status !== "pending") {
            throw new ValidationException("Pengajuan sudah diproses");
        }

        return $request;
    }

    private function guardSelf(LeaveRequest $request, int $reviewerId): void
    {
        if ($request->employeeUserId !== null && $request->employeeUserId === $reviewerId) {
            throw new ValidationException("Tidak dapat memproses pengajuan milik sendiri");
        }
    }

    /** @return string[] */
    private function dateRange(string $startDate, string $endDate): array
    {
        $dates = [];
        $cursor = new DateTimeImmutable($startDate);
        $end = new DateTimeImmutable($endDate);
        while ($cursor <= $end) {
            $dates[] = $cursor->format("Y-m-d");
            $cursor = $cursor->modify("+1 day");
        }

        return $dates;
    }

    private function todayWib(): string
    {
        return (new DateTimeImmutable("now", new DateTimeZone("Asia/Jakarta")))->format("Y-m-d");
    }
}
