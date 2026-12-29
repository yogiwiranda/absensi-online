<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\BrandingService;
use Programmerkeren\AbsensiOnline\Service\PermissionService;
use Programmerkeren\AbsensiOnline\Service\SessionService;
use Programmerkeren\AbsensiOnline\Service\SettingService;

class PermissionController
{
    public function index(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $permissionService = new PermissionService($pdo);
        $role = trim((string) ($_GET["role"] ?? "admin"));
        if (!in_array($role, ["admin", "user", "superadmin"], true)) {
            $role = "admin";
        }

        View::render("Permission/index", [
            "pageTitle" => "Hak Akses & Pengaturan",
            "user" => $user,
            "roles" => ["superadmin", "admin", "user"],
            "activeRole" => $role,
            "roleKeys" => $permissionService->keysForRole($role),
            "permissions" => PermissionService::PERMISSIONS,
            "settings" => (new SettingService($pdo))->all(),
            "logoUrl" => (new BrandingService($pdo))->logoUrl(),
        ]);
    }

    public function uploadLogo(): void
    {
        try {
            $file = $_FILES["logo"] ?? null;
            if (!is_array($file)) {
                throw new ValidationException("File logo wajib dipilih");
            }
            (new BrandingService())->upload($file);
            Flasher::flash("Logo perusahaan berhasil diunggah.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        } catch (\Throwable $exception) {
            Flasher::flash("Gagal mengunggah logo: " . $exception->getMessage(), "danger");
        }

        View::redirect("/permissions");
    }

    public function deleteLogo(): void
    {
        try {
            (new BrandingService())->remove();
            Flasher::flash("Logo perusahaan dihapus. Ikon kamera default dipakai kembali.", "success");
        } catch (\Throwable $exception) {
            Flasher::flash("Gagal menghapus logo: " . $exception->getMessage(), "danger");
        }

        View::redirect("/permissions");
    }

    public function saveRole(): void
    {
        $role = (string) ($_POST["role"] ?? "");
        $keys = array_values(array_filter((array) ($_POST["permissions"] ?? []), "is_string"));

        try {
            if (!in_array($role, ["admin", "user"], true)) {
                throw new ValidationException("Role superadmin selalu memiliki semua hak akses");
            }
            (new PermissionService())->saveRolePermissions($role, $keys);
            Flasher::flash("Hak akses role " . $role . " berhasil disimpan.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/permissions?role=" . urlencode($role));
    }

    public function saveSettings(): void
    {
        try {
            $latitude = $this->number("office_latitude", -90.0, 90.0, "Latitude kantor");
            $longitude = $this->number("office_longitude", -180.0, 180.0, "Longitude kantor");
            $radius = $this->integer("attendance_radius_m", 1, 100000, "Radius absensi (meter)");
            $tolerance = $this->integer("late_tolerance_min", 0, 240, "Toleransi keterlambatan");
            $overtimeRate = $this->number("overtime_rate_per_hour", 0.0, 100000000.0, "Tarif lembur per jam");

            $workStart = trim((string) ($_POST["work_start_time"] ?? ""));
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $workStart)) {
                throw new ValidationException("Jam masuk tidak valid (HH:MM)");
            }
            $workEnd = trim((string) ($_POST["work_end_time"] ?? ""));
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $workEnd)) {
                throw new ValidationException("Jam pulang tidak valid (HH:MM)");
            }
            $allowRegistration = !empty($_POST["allow_registration"]) ? "1" : "0";

            $settings = new SettingService();
            $settings->set("office_latitude", (string) $latitude);
            $settings->set("office_longitude", (string) $longitude);
            $settings->set("attendance_radius_m", (string) $radius);
            $settings->set("work_start_time", $workStart);
            $settings->set("work_end_time", $workEnd);
            $settings->set("late_tolerance_min", (string) $tolerance);
            $settings->set("overtime_rate_per_hour", (string) $overtimeRate);
            $settings->set("allow_registration", $allowRegistration);

            Flasher::flash("Pengaturan berhasil disimpan.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/permissions");
    }

    private function number(string $key, float $min, float $max, string $label): float
    {
        $raw = trim((string) ($_POST[$key] ?? ""));
        if ($raw === "" || !is_numeric($raw)) {
            throw new ValidationException($label . " harus berupa angka");
        }
        $value = (float) $raw;
        if ($value < $min || $value > $max) {
            throw new ValidationException($label . " di luar rentang yang diizinkan (" . $min . " s.d. " . $max . ")");
        }

        return $value;
    }

    private function integer(string $key, int $min, int $max, string $label): int
    {
        $raw = trim((string) ($_POST[$key] ?? ""));
        if ($raw === "" || !preg_match('/^\d+$/', $raw)) {
            throw new ValidationException($label . " harus berupa bilangan bulat");
        }
        $value = (int) $raw;
        if ($value < $min || $value > $max) {
            throw new ValidationException($label . " di luar rentang yang diizinkan (" . $min . " s.d. " . $max . ")");
        }

        return $value;
    }
}
