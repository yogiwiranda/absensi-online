<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Programmerkeren\AbsensiOnline\App\Image;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\Attendance;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\AttendanceRepository;
use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;

class AttendanceService
{
    private const EARTH_RADIUS_M = 6371000.0;
    private const OPEN_LOOKBACK_HOURS = 36;

    public const SHIFT_NON = "non_shift";
    public const SHIFT_1 = "shift_1";
    public const SHIFT_2 = "shift_2";
    public const SHIFT_3 = "shift_3";
    public const SHIFT_WFA = "wfa";

    private const FIXED_SHIFTS = [
        self::SHIFT_1 => ["label" => "Shift 1", "start" => "06:00", "end" => "15:00"],
        self::SHIFT_2 => ["label" => "Shift 2", "start" => "14:00", "end" => "23:00"],
        self::SHIFT_3 => ["label" => "Shift 3", "start" => "22:00", "end" => "07:00"],
    ];

    private AttendanceRepository $repository;
    private EmployeeRepository $employees;
    private SettingService $settings;

    public function __construct(?PDO $pdo = null)
    {
        $pdo ??= Database::getConnection(Database::defaultEnv());
        $this->repository = new AttendanceRepository($pdo);
        $this->employees = new EmployeeRepository($pdo);
        $this->settings = new SettingService($pdo);
    }

    public function clockIn(
        int $employeeId,
        mixed $lat,
        mixed $lng,
        ?string $photoData = null,
        ?string $now = null,
        bool $requirePhoto = true,
        string $shift = self::SHIFT_NON
    ): Attendance {
        $this->requireActiveEmployee($employeeId);
        $shift = trim($shift);
        if (!$this->isValidShift($shift)) {
            throw new ValidationException("Shift tidak valid");
        }
        [, $dateTime] = $this->resolveNow($now);
        $attendanceDate = $this->resolveAttendanceDate($dateTime, $shift);

        if ($this->repository->findByEmployeeDate($employeeId, $attendanceDate) !== null) {
            throw new ValidationException("Anda sudah melakukan clock in hari ini");
        }

        [$latitude, $longitude, $distance] = $this->verifyLocation($lat, $lng, !$this->isWfa($shift));
        $photo = $this->storePhoto($photoData, $requirePhoto);

        $status = $this->isLateForShift($attendanceDate, $dateTime, $shift) ? "terlambat" : "hadir";

        try {
            return $this->repository->create([
                "employee_id" => $employeeId,
                "attendance_date" => $attendanceDate,
                "shift" => $shift,
                "clock_in_at" => $dateTime,
                "clock_in_lat" => round($latitude, 7),
                "clock_in_lng" => round($longitude, 7),
                "clock_in_distance_m" => $distance,
                "clock_in_photo" => $photo,
                "status" => $status,
                "notes" => null,
            ]);
        } catch (\Throwable $exception) {
            if ($photo !== null) {
                Image::delete($photo);
            }
            throw $exception;
        }
    }

    public function clockOut(
        int $employeeId,
        mixed $lat,
        mixed $lng,
        ?string $photoData = null,
        ?string $now = null,
        bool $requirePhoto = true,
        ?string $earlyOutReason = null
    ): Attendance {
        $this->requireActiveEmployee($employeeId);
        [, $dateTime] = $this->resolveNow($now);

        $cutoff = $this->openLookbackCutoff($dateTime);
        $attendance = $this->repository->findOpenForEmployee($employeeId, $cutoff);
        if ($attendance === null) {
            $recent = $this->repository->findLatestSince($employeeId, $cutoff);
            if ($recent !== null && $recent->clockOutAt !== null) {
                throw new ValidationException("Anda sudah melakukan clock out hari ini");
            }
            throw new ValidationException("Anda belum melakukan clock in hari ini");
        }
        if ($attendance->clockOutAt !== null) {
            throw new ValidationException("Anda sudah melakukan clock out hari ini");
        }
        if ($attendance->clockInAt !== null && $dateTime < $attendance->clockInAt) {
            throw new ValidationException("Waktu clock out tidak boleh sebelum clock in");
        }

        $shift = $this->normalizeShift($attendance->shift);
        [$latitude, $longitude, $distance] = $this->verifyLocation($lat, $lng, !$this->isWfa($shift));

        $notes = $attendance->notes;
        if (!$this->isWfa($shift) && $this->isEarlyOut($attendance->attendanceDate, $dateTime, $shift)) {
            $reason = trim((string) $earlyOutReason);
            if ($reason === "") {
                $end = $this->shiftSchedule($shift)["end"];
                throw new ValidationException(
                    "Anda pulang sebelum jam selesai shift (" . $end . "). Isi alasan pulang cepat untuk melanjutkan."
                );
            }
            if (strlen($reason) > 180) {
                throw new ValidationException("Alasan pulang cepat maksimal 180 karakter");
            }
            $earlyNote = "Pulang cepat (" . substr($dateTime, 11, 5) . "): " . $reason;
            $notes = $notes !== null && trim($notes) !== "" ? $notes . " | " . $earlyNote : $earlyNote;
            if (strlen($notes) > 255) {
                $notes = substr($notes, 0, 255);
            }
        }

        $photo = $this->storePhoto($photoData, $requirePhoto);

        try {
            $this->repository->updateClockOut($attendance->id, [
                "clock_out_at" => $dateTime,
                "clock_out_lat" => round($latitude, 7),
                "clock_out_lng" => round($longitude, 7),
                "clock_out_distance_m" => $distance,
                "clock_out_photo" => $photo,
                "notes" => $notes,
            ]);
        } catch (\Throwable $exception) {
            if ($photo !== null) {
                Image::delete($photo);
            }
            throw $exception;
        }

        return $this->repository->findById($attendance->id);
    }

    public function current(int $employeeId, ?string $now = null): ?Attendance
    {
        [$date, $dateTime] = $this->resolveNow($now);
        $open = $this->repository->findOpenForEmployee($employeeId, $this->openLookbackCutoff($dateTime));
        if ($open !== null) {
            return $open;
        }

        return $this->repository->findByEmployeeDate($employeeId, $date);
    }

    /**
     * @return array<string,array{label:string,start:string,end:string,is_wfa:bool}>
     */
    public function shiftOptions(): array
    {
        $start = $this->settings->workStartTime();
        $end = $this->settings->workEndTime();
        $options = [
            self::SHIFT_NON => ["label" => "Non Shift", "start" => $start, "end" => $end, "is_wfa" => false],
        ];
        foreach (self::FIXED_SHIFTS as $key => $definition) {
            $options[$key] = [
                "label" => $definition["label"],
                "start" => $definition["start"],
                "end" => $definition["end"],
                "is_wfa" => false,
            ];
        }
        $options[self::SHIFT_WFA] = ["label" => "WFA (Work From Anywhere)", "start" => $start, "end" => $end, "is_wfa" => true];

        return $options;
    }

    /**
     * @return array{label:string,start:string,end:string,is_wfa:bool}
     */
    public function shiftSchedule(string $shift): array
    {
        $shift = $this->normalizeShift($shift);
        $options = $this->shiftOptions();

        return $options[$shift];
    }

    public function isValidShiftKey(string $shift): bool
    {
        return array_key_exists($shift, $this->shiftOptions());
    }

    public function resolveAttendanceDateFor(string $dateTime, string $shift): string
    {
        if (!$this->isValidShiftKey($shift)) {
            throw new ValidationException("Shift tidak valid");
        }

        return $this->resolveAttendanceDate($dateTime, $shift);
    }

    public function statusForClockIn(string $attendanceDate, string $clockInAt, string $shift): string
    {
        if (!$this->isValidShiftKey($shift)) {
            throw new ValidationException("Shift tidak valid");
        }

        return $this->isLateForShift($attendanceDate, $clockInAt, $shift) ? "terlambat" : "hadir";
    }

    public function today(int $employeeId, ?string $date = null): ?Attendance
    {
        return $this->repository->findByEmployeeDate($employeeId, $date ?? $this->todayWib());
    }

    /** @return Attendance[] */
    public function history(int $employeeId, ?string $from = null, ?string $to = null): array
    {
        return $this->repository->findByEmployeeRange(
            $employeeId,
            $from !== null && $from !== "" ? $from : "1970-01-01",
            $to !== null && $to !== "" ? $to : "9999-12-31"
        );
    }

    /** @return Attendance[] */
    public function adminList(?int $employeeId = null, ?string $from = null, ?string $to = null, ?string $status = null, ?int $limit = null, ?string $shift = null): array
    {
        return $this->repository->findAll($employeeId, $from, $to, $status, $limit, $shift);
    }

    /**
     * @return array{0: float, 1: float, 2: int}
     */
    public function verifyLocation(mixed $lat, mixed $lng, bool $enforceRadius = true): array
    {
        if (!is_numeric($lat) || !is_numeric($lng)) {
            throw new ValidationException("Koordinat lokasi tidak valid");
        }

        $latitude = (float) $lat;
        $longitude = (float) $lng;
        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            throw new ValidationException("Koordinat lokasi di luar jangkauan");
        }

        $distance = self::haversineMeters(
            $latitude,
            $longitude,
            $this->settings->officeLatitude(),
            $this->settings->officeLongitude()
        );
        $radius = $this->settings->attendanceRadiusM();

        if ($enforceRadius && $distance > $radius) {
            throw new ValidationException(
                "Lokasi di luar radius kantor (" . (int) round($distance) . " m > " . $radius . " m)"
            );
        }

        return [$latitude, $longitude, (int) round($distance)];
    }

    public static function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $h = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return self::EARTH_RADIUS_M * 2 * asin(min(1.0, sqrt($h)));
    }

    public function todayWib(): string
    {
        return (new DateTimeImmutable("now", new DateTimeZone("Asia/Jakarta")))->format("Y-m-d");
    }

    private function requireActiveEmployee(int $employeeId): \Programmerkeren\AbsensiOnline\Domain\Employee
    {
        $employee = $this->employees->findById($employeeId);
        if ($employee === null) {
            throw new ValidationException("Data karyawan tidak ditemukan");
        }
        if (!$employee->isActive) {
            throw new ValidationException("Akun karyawan nonaktif");
        }

        return $employee;
    }

    private function storePhoto(?string $photoData, bool $requirePhoto): ?string
    {
        $photoData = $photoData === null ? "" : trim($photoData);
        if ($photoData === "") {
            if ($requirePhoto) {
                throw new ValidationException("Foto dari kamera wajib diambil");
            }

            return null;
        }

        return "attendance/" . Image::fromDataUrl($photoData, rtrim(UPLOAD_PATH, "/") . "/attendance");
    }

    /** @return array{0: string, 1: string} */
    private function resolveNow(?string $now): array
    {
        $zone = new DateTimeZone("Asia/Jakarta");
        if ($now !== null && trim($now) !== "") {
            try {
                $moment = new DateTimeImmutable($now, $zone);
            } catch (\Exception) {
                throw new ValidationException("Format waktu tidak valid");
            }
        } else {
            $moment = new DateTimeImmutable("now", $zone);
        }

        $moment = $moment->setTimezone($zone);

        return [$moment->format("Y-m-d"), $moment->format("Y-m-d H:i:s")];
    }

    private function isValidShift(string $shift): bool
    {
        return $shift === self::SHIFT_NON || $shift === self::SHIFT_WFA || isset(self::FIXED_SHIFTS[$shift]);
    }

    private function normalizeShift(?string $shift): string
    {
        $shift = $shift === null ? "" : trim($shift);
        return $this->isValidShift($shift) ? $shift : self::SHIFT_NON;
    }

    private function isWfa(string $shift): bool
    {
        return $shift === self::SHIFT_WFA;
    }

    private function resolveAttendanceDate(string $dateTime, string $shift): string
    {
        $zone = new DateTimeZone("Asia/Jakarta");
        $moment = new DateTimeImmutable($dateTime, $zone);
        if ($shift === self::SHIFT_3 && (int) $moment->format("G") < 12) {
            return $moment->modify("-1 day")->format("Y-m-d");
        }

        return $moment->format("Y-m-d");
    }

    private function isLateForShift(string $attendanceDate, string $dateTime, string $shift): bool
    {
        $zone = new DateTimeZone("Asia/Jakarta");
        $start = $this->shiftSchedule($shift)["start"];
        $threshold = (new DateTimeImmutable($attendanceDate . " " . $start, $zone))
            ->modify("+" . $this->settings->lateToleranceMin() . " minutes");
        $moment = new DateTimeImmutable($dateTime, $zone);

        return $moment > $threshold;
    }

    private function isEarlyOut(string $attendanceDate, string $clockOutAt, string $shift): bool
    {
        $moment = new DateTimeImmutable($clockOutAt, new DateTimeZone("Asia/Jakarta"));

        return $moment < $this->shiftEndMoment($attendanceDate, $shift);
    }

    private function shiftEndMoment(string $attendanceDate, string $shift): DateTimeImmutable
    {
        $zone = new DateTimeZone("Asia/Jakarta");
        $schedule = $this->shiftSchedule($shift);
        $start = new DateTimeImmutable($attendanceDate . " " . $schedule["start"], $zone);
        $end = new DateTimeImmutable($attendanceDate . " " . $schedule["end"], $zone);
        if ($end <= $start) {
            $end = $end->modify("+1 day");
        }

        return $end;
    }

    private function openLookbackCutoff(string $dateTime): string
    {
        return (new DateTimeImmutable($dateTime, new DateTimeZone("Asia/Jakarta")))
            ->modify("-" . self::OPEN_LOOKBACK_HOURS . " hours")
            ->format("Y-m-d H:i:s");
    }
}
