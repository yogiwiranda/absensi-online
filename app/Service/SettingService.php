<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use PDO;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Repository\SettingRepository;

class SettingService
{
    public const DEFAULTS = [
        "allow_registration" => "0",
        "office_latitude" => "-6.2088",
        "office_longitude" => "106.8456",
        "attendance_radius_m" => "100",
        "work_start_time" => "08:00",
        "work_end_time" => "17:00",
        "late_tolerance_min" => "15",
        "overtime_rate_per_hour" => "0",
        "company_logo" => "",
        "photo_archive_enabled" => "0",
        "photo_archive_days" => "90",
        "photo_archive_last_run" => "0",
    ];

    private SettingRepository $repository;

    public function __construct(?PDO $pdo = null)
    {
        $this->repository = new SettingRepository($pdo ?? Database::getConnection(Database::defaultEnv()));
    }

    public function get(string $key, ?string $default = null): ?string
    {
        return $this->repository->get($key, $default);
    }

    public function set(string $key, string $value): void
    {
        $this->repository->set($key, $value);
    }

    public function has(string $key): bool
    {
        return $this->repository->has($key);
    }

    /** @return array<string,string> */
    public function all(): array
    {
        return $this->repository->getMany(array_keys(self::DEFAULTS));
    }

    public function allowRegistration(): bool
    {
        return $this->get("allow_registration", "0") === "1";
    }

    public function officeLatitude(): float
    {
        return (float) ($this->get("office_latitude", self::DEFAULTS["office_latitude"]) ?? self::DEFAULTS["office_latitude"]);
    }

    public function officeLongitude(): float
    {
        return (float) ($this->get("office_longitude", self::DEFAULTS["office_longitude"]) ?? self::DEFAULTS["office_longitude"]);
    }

    public function attendanceRadiusM(): int
    {
        return max(1, (int) ($this->get("attendance_radius_m", self::DEFAULTS["attendance_radius_m"]) ?? self::DEFAULTS["attendance_radius_m"]));
    }

    public function workStartTime(): string
    {
        $value = $this->get("work_start_time", self::DEFAULTS["work_start_time"]) ?? self::DEFAULTS["work_start_time"];

        return preg_match('/^\d{2}:\d{2}$/', $value) ? $value : self::DEFAULTS["work_start_time"];
    }

    public function workEndTime(): string
    {
        $value = $this->get("work_end_time", self::DEFAULTS["work_end_time"]) ?? self::DEFAULTS["work_end_time"];

        return preg_match('/^\d{2}:\d{2}$/', $value) ? $value : self::DEFAULTS["work_end_time"];
    }

    public function lateToleranceMin(): int
    {
        return max(0, (int) ($this->get("late_tolerance_min", self::DEFAULTS["late_tolerance_min"]) ?? self::DEFAULTS["late_tolerance_min"]));
    }

    public function overtimeRatePerHour(): float
    {
        return max(0.0, (float) ($this->get("overtime_rate_per_hour", self::DEFAULTS["overtime_rate_per_hour"]) ?? "0"));
    }
}
