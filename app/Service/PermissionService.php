<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use PDO;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Repository\PermissionRepository;

class PermissionService
{
    public const PERMISSIONS = [
        "Dashboard" => [
            "dashboard.view" => "Lihat Dashboard",
        ],
        "Absensi" => [
            "attendance.view" => "Lihat Riwayat Absensi",
            "attendance.clock" => "Clock In / Clock Out",
            "attendance.manage" => "Kelola Data Absensi",
        ],
        "Karyawan" => [
            "employee.view" => "Lihat Data Karyawan",
            "employee.manage" => "Kelola Data Karyawan",
        ],
        "Upah" => [
            "wage.manage" => "Kelola Setting Upah Harian",
        ],
        "Gaji" => [
            "payroll.view" => "Lihat Penggajian & Slip",
            "payroll.generate" => "Generate Periode Penggajian",
            "payroll.print" => "Cetak / PDF Slip Gaji",
            "payslip.view.own" => "Lihat Slip Gaji Sendiri",
        ],
        "Pengajuan" => [
            "leave.view" => "Lihat Pengajuan Cuti/Izin/Sakit",
            "leave.create" => "Buat Pengajuan Cuti/Izin/Sakit",
            "leave.approve" => "Setujui / Tolak Pengajuan Cuti/Izin/Sakit",
            "overtime.view" => "Lihat Pengajuan Lembur",
            "overtime.create" => "Buat Pengajuan Lembur",
            "overtime.approve" => "Setujui / Tolak Pengajuan Lembur",
            "revision.view" => "Lihat Pengajuan Revisi Absensi",
            "revision.create" => "Buat Pengajuan Revisi Absensi",
            "revision.approve" => "Setujui / Tolak Pengajuan Revisi Absensi",
        ],
        "Laporan" => [
            "report.view" => "Lihat Laporan",
            "report.export" => "Export Laporan Excel",
        ],
        "Pengaturan" => [
            "user.manage" => "Kelola Pengguna",
            "permissions.manage" => "Kelola Hak Akses & Pengaturan",
            "api_client.manage" => "Kelola API Client",
            "backup.manage" => "Backup & Restore",
        ],
    ];

    public const DEFAULTS = [
        "user" => [
            "dashboard.view",
            "attendance.clock",
            "attendance.view",
            "leave.view",
            "leave.create",
            "overtime.view",
            "overtime.create",
            "revision.view",
            "revision.create",
            "payroll.view",
            "payslip.view.own",
        ],
        "admin" => [
            "dashboard.view",
            "attendance.view",
            "attendance.clock",
            "attendance.manage",
            "employee.view",
            "employee.manage",
            "wage.manage",
            "payroll.view",
            "payroll.generate",
            "payroll.print",
            "leave.view",
            "leave.create",
            "leave.approve",
            "overtime.view",
            "overtime.create",
            "overtime.approve",
            "revision.view",
            "revision.create",
            "revision.approve",
            "report.view",
            "report.export",
            "user.manage",
            "backup.manage",
        ],
        "superadmin" => ["*"],
    ];

    private PermissionRepository $repository;
    private SettingService $settings;

    public function __construct(?PDO $pdo = null)
    {
        $pdo ??= Database::getConnection(Database::defaultEnv());
        $this->repository = new PermissionRepository($pdo);
        $this->settings = new SettingService($pdo);
    }

    public function userHas(User $user, string $key): bool
    {
        if ($user->isActive === false) {
            return false;
        }

        if ($user->role === "superadmin") {
            return true;
        }

        return $this->repository->roleHas($user->role, $key);
    }

    /** @return string[] */
    public function keysForRole(string $role): array
    {
        if ($role === "superadmin") {
            return $this->allKeys();
        }

        return $this->repository->findKeysForRole($role);
    }

    public function saveRolePermissions(string $role, array $keys): void
    {
        if (!in_array($role, ["admin", "user"], true)) {
            return;
        }

        $validKeys = $this->allKeys();

        foreach ($keys as $key) {
            if (in_array($key, $validKeys, true)) {
                $this->repository->insertPermission(
                    $key,
                    self::moduleOf($key),
                    self::PERMISSIONS[self::moduleOf($key)][$key] ?? $key
                );
            }
        }

        $this->repository->replaceRolePermissions($role, array_values(array_intersect($keys, $validKeys)));
    }

    public function ensureSeeded(string $appVersion): void
    {
        if ($this->settings->get("seed_version") === $appVersion) {
            return;
        }

        foreach (self::PERMISSIONS as $module => $perms) {
            foreach ($perms as $key => $name) {
                $this->repository->insertPermission($key, $module, $name);
            }
        }

        foreach ($this->allKeys() as $key) {
            $this->repository->grant("superadmin", $key);
        }

        foreach (["admin", "user"] as $role) {
            foreach (self::DEFAULTS[$role] as $key) {
                if (!$this->repository->roleHas($role, $key)) {
                    $this->repository->grant($role, $key);
                }
            }
        }

        foreach (SettingService::DEFAULTS as $key => $default) {
            if (!$this->settings->has($key)) {
                $this->settings->set($key, $default);
            }
        }

        $this->settings->set("seed_version", $appVersion);
    }

    /** @return string[] */
    public function allKeys(): array
    {
        $keys = [];
        foreach (self::PERMISSIONS as $module) {
            foreach ($module as $key => $name) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    public static function moduleOf(string $key): string
    {
        foreach (self::PERMISSIONS as $module => $perms) {
            if (isset($perms[$key])) {
                return (string) $module;
            }
        }

        return "Lainnya";
    }
}
