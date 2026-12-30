<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\AttendanceRevision;
use Programmerkeren\AbsensiOnline\Domain\PayrollPeriod;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\AttendanceRepository;
use Programmerkeren\AbsensiOnline\Repository\AttendanceRevisionRepository;
use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;
use Programmerkeren\AbsensiOnline\Repository\PayrollPeriodRepository;

class AttendanceRevisionService
{
    private const NON_EDITABLE_STATUSES = ["cuti", "izin", "sakit"];

    private PDO $pdo;
    private AttendanceRevisionRepository $repository;
    private EmployeeRepository $employees;
    private AttendanceRepository $attendances;
    private PayrollPeriodRepository $periods;
    private AttendanceService $attendanceService;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection(Database::defaultEnv());
        $this->repository = new AttendanceRevisionRepository($this->pdo);
        $this->employees = new EmployeeRepository($this->pdo);
        $this->attendances = new AttendanceRepository($this->pdo);
        $this->periods = new PayrollPeriodRepository($this->pdo);
        $this->attendanceService = new AttendanceService($this->pdo);
    }

    /** @return AttendanceRevision[] */
    public function findAll(?string $status = null, ?int $employeeId = null): array
    {
        return $this->repository->findAll($status, $employeeId);
    }

    public function findById(int $id): ?AttendanceRevision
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

    public function draftPeriodForDate(string $date): ?PayrollPeriod
    {
        return $this->periods->findDraftCoveringDate($date);
    }

    public function create(
        int $employeeId,
        string $shift,
        string $clockInAt,
        string $clockOutAt,
        string $reason
    ): AttendanceRevision {
        $employee = $this->employees->findById($employeeId);
        if ($employee === null || !$employee->isActive) {
            throw new ValidationException("Data karyawan tidak ditemukan atau nonaktif");
        }

        $shift = trim($shift);
        if (!$this->attendanceService->isValidShiftKey($shift)) {
            throw new ValidationException("Shift tidak valid");
        }

        $clockInAt = self::normalizeDateTime($clockInAt, "Jam masuk");
        $clockOutAt = self::normalizeDateTime($clockOutAt, "Jam pulang");

        $zone = new DateTimeZone("Asia/Jakarta");
        $clockIn = new DateTimeImmutable($clockInAt, $zone);
        $clockOut = new DateTimeImmutable($clockOutAt, $zone);
        if ($clockOut <= $clockIn) {
            throw new ValidationException("Jam pulang harus setelah jam masuk");
        }
        if (($clockOut->getTimestamp() - $clockIn->getTimestamp()) > 86400) {
            throw new ValidationException("Durasi absensi hasil revisi maksimal 24 jam");
        }
        if ($clockOut > new DateTimeImmutable("now", $zone)) {
            throw new ValidationException("Jam pulang revisi tidak boleh di masa depan");
        }

        $reason = trim($reason);
        if ($reason === "") {
            throw new ValidationException("Alasan revisi wajib diisi");
        }
        if (mb_strlen($reason) > 500) {
            throw new ValidationException("Alasan revisi maksimal 500 karakter");
        }

        $attendanceDate = $this->attendanceService->resolveAttendanceDateFor($clockInAt, $shift);
        $this->assertDateEditable($employeeId, $attendanceDate);
        if ($this->repository->hasPendingForDate($employeeId, $attendanceDate)) {
            throw new ValidationException("Masih ada pengajuan revisi pending untuk tanggal tersebut");
        }

        return $this->repository->create(
            $employeeId,
            $attendanceDate,
            $shift,
            $clockInAt,
            $clockOutAt,
            $reason
        );
    }

    public function approve(int $id, int $reviewerId, string $note = ""): void
    {
        $note = $this->normalizeNote($note);

        $this->pdo->beginTransaction();
        try {
            $request = $this->lockPending($id);
            $this->guardSelf($request, $reviewerId);
            $this->employees->lockById($request->employeeId);
            $this->assertDateEditable($request->employeeId, $request->attendanceDate);

            $current = $this->attendances->findByEmployeeDate($request->employeeId, $request->attendanceDate);
            $status = $this->attendanceService->statusForClockIn(
                $request->attendanceDate,
                $request->clockInAt,
                $request->shift
            );

            if ($current === null) {
                $attendanceId = $this->attendances->createRevised(
                    $request->employeeId,
                    $request->attendanceDate,
                    $request->shift,
                    $request->clockInAt,
                    $request->clockOutAt,
                    $status,
                    "Revisi #" . $request->id
                );
                $previousClockIn = null;
                $previousClockOut = null;
                $previousShift = null;
                $previousStatus = null;
            } else {
                $attendanceId = $current->id;
                $previousClockIn = $current->clockInAt;
                $previousClockOut = $current->clockOutAt;
                $previousShift = $current->shift;
                $previousStatus = $current->status;
                $notes = $this->appendRevisionNote($current->notes, $request->id);
                $this->attendances->updateRevised(
                    $current->id,
                    $request->employeeId,
                    $request->shift,
                    $request->clockInAt,
                    $request->clockOutAt,
                    $status,
                    $notes
                );
            }

            $this->repository->markApplied(
                $request->id,
                $attendanceId,
                $previousClockIn,
                $previousClockOut,
                $previousShift,
                $previousStatus,
                $reviewerId,
                $note
            );
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function reject(int $id, int $reviewerId, string $note = ""): void
    {
        $note = $this->normalizeNote($note);

        $this->pdo->beginTransaction();
        try {
            $request = $this->lockPending($id);
            $this->guardSelf($request, $reviewerId);
            $this->repository->updateReview($id, "rejected", $reviewerId, $note);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function lockPending(int $id): AttendanceRevision
    {
        $this->repository->lockById($id);
        $request = $this->repository->findById($id);
        if ($request === null) {
            throw new ValidationException("Pengajuan revisi absensi tidak ditemukan");
        }
        if ($request->status !== "pending") {
            throw new ValidationException("Pengajuan revisi absensi sudah diproses");
        }

        return $request;
    }

    private function guardSelf(AttendanceRevision $request, int $reviewerId): void
    {
        if ($request->employeeUserId !== null && $request->employeeUserId === $reviewerId) {
            throw new ValidationException("Tidak dapat memproses pengajuan revisi absensi milik sendiri");
        }
    }

    private function assertDateEditable(int $employeeId, string $attendanceDate): void
    {
        if ($this->periods->hasFinalCoveringDate($attendanceDate)) {
            throw new ValidationException(
                "Revisi tidak dapat dilakukan karena tanggal " . $attendanceDate . " sudah masuk periode penggajian final"
            );
        }

        $current = $this->attendances->findByEmployeeDate($employeeId, $attendanceDate);
        if ($current !== null && in_array($current->status, self::NON_EDITABLE_STATUSES, true)) {
            throw new ValidationException(
                "Absensi tanggal " . $attendanceDate . " berstatus " . $current->status . " dan tidak dapat direvisi"
            );
        }
    }

    private function normalizeNote(string $note): ?string
    {
        $note = trim($note);
        if ($note === "") {
            return null;
        }
        if (mb_strlen($note) > 500) {
            throw new ValidationException("Catatan review maksimal 500 karakter");
        }

        return $note;
    }

    private static function normalizeDateTime(string $value, string $label): string
    {
        $value = str_replace("T", " ", trim($value));
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value) === 1) {
            $value .= ":00";
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) !== 1) {
            throw new ValidationException($label . " tidak valid (YYYY-MM-DD HH:MM)");
        }

        $zone = new DateTimeZone("Asia/Jakarta");
        $parsed = DateTimeImmutable::createFromFormat("Y-m-d H:i:s", $value, $zone);
        if ($parsed === false || $parsed->format("Y-m-d H:i:s") !== $value) {
            throw new ValidationException($label . " tidak valid (YYYY-MM-DD HH:MM)");
        }

        return $value;
    }

    private function appendRevisionNote(?string $notes, int $revisionId): string
    {
        $marker = "Revisi #" . $revisionId;
        $base = $notes === null ? "" : trim($notes);
        if ($base === "") {
            return $marker;
        }

        $suffix = " | " . $marker;
        $available = 255 - strlen($suffix);
        if ($available <= 0) {
            return substr($marker, 0, 255);
        }

        return substr($base, 0, $available) . $suffix;
    }
}
