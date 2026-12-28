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
        bool $requirePhoto = true
    ): Attendance {
        $this->requireActiveEmployee($employeeId);
        [$date, $dateTime] = $this->resolveNow($now);

        if ($this->repository->findByEmployeeDate($employeeId, $date) !== null) {
            throw new ValidationException("Anda sudah melakukan clock in hari ini");
        }

        [$latitude, $longitude, $distance] = $this->verifyLocation($lat, $lng);
        $photo = $this->storePhoto($photoData, $requirePhoto);

        $status = $this->isLate($dateTime) ? "terlambat" : "hadir";

        try {
            return $this->repository->create([
                "employee_id" => $employeeId,
                "attendance_date" => $date,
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
        bool $requirePhoto = true
    ): Attendance {
        $this->requireActiveEmployee($employeeId);
        [$date, $dateTime] = $this->resolveNow($now);

        $attendance = $this->repository->findByEmployeeDate($employeeId, $date);
        if ($attendance === null || $attendance->clockInAt === null) {
            throw new ValidationException("Anda belum melakukan clock in hari ini");
        }
        if ($attendance->clockOutAt !== null) {
            throw new ValidationException("Anda sudah melakukan clock out hari ini");
        }

        [$latitude, $longitude, $distance] = $this->verifyLocation($lat, $lng);
        $photo = $this->storePhoto($photoData, $requirePhoto);

        try {
            $this->repository->updateClockOut($attendance->id, [
                "clock_out_at" => $dateTime,
                "clock_out_lat" => round($latitude, 7),
                "clock_out_lng" => round($longitude, 7),
                "clock_out_distance_m" => $distance,
                "clock_out_photo" => $photo,
            ]);
        } catch (\Throwable $exception) {
            if ($photo !== null) {
                Image::delete($photo);
            }
            throw $exception;
        }

        return $this->repository->findById($attendance->id);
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
    public function adminList(?int $employeeId = null, ?string $from = null, ?string $to = null, ?string $status = null, ?int $limit = null): array
    {
        return $this->repository->findAll($employeeId, $from, $to, $status, $limit);
    }

    /**
     * @return array{0: float, 1: float, 2: int}
     */
    public function verifyLocation(mixed $lat, mixed $lng): array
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

        if ($distance > $radius) {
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

    private function isLate(string $dateTime): bool
    {
        $start = $this->settings->workStartTime();
        [$hour, $minute] = array_map("intval", explode(":", $start));
        $thresholdSeconds = ($hour * 3600) + ($minute * 60) + ($this->settings->lateToleranceMin() * 60);

        $moment = new DateTimeImmutable($dateTime);
        $clockSeconds = ((int) $moment->format("H") * 3600)
            + ((int) $moment->format("i") * 60)
            + (int) $moment->format("s");

        return $clockSeconds > $thresholdSeconds;
    }
}
