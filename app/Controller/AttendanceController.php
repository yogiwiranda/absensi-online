<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\Image;
use Programmerkeren\AbsensiOnline\App\Logging;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\AttendanceRepository;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\B2Client;
use Programmerkeren\AbsensiOnline\Service\EmployeeService;
use Programmerkeren\AbsensiOnline\Service\PermissionService;
use Programmerkeren\AbsensiOnline\Service\SessionService;
use Programmerkeren\AbsensiOnline\Service\SettingService;

class AttendanceController
{
    public function index(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $employee = (new EmployeeService($pdo))->findByUserId($user->id);

        if ($employee === null) {
            Flasher::flash("Akun Anda belum tertaut ke data karyawan. Hubungi admin.", "warning");
            View::redirect("/");
            return;
        }

        $service = new AttendanceService($pdo);
        $settings = new SettingService($pdo);

        View::render("Attendance/index", [
            "pageTitle" => "Absensi Hari Ini",
            "user" => $user,
            "employee" => $employee,
            "today" => $service->current($employee->id),
            "todayDate" => $service->todayWib(),
            "shiftOptions" => $service->shiftOptions(),
            "settings" => [
                "office_lat" => $settings->officeLatitude(),
                "office_lng" => $settings->officeLongitude(),
                "radius_m" => $settings->attendanceRadiusM(),
                "work_start" => $settings->workStartTime(),
                "work_end" => $settings->workEndTime(),
                "late_tolerance" => $settings->lateToleranceMin(),
            ],
        ]);
    }

    public function clockIn(): void
    {
        $this->submitClock(true);
    }

    public function clockOut(): void
    {
        $this->submitClock(false);
    }

    public function history(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $permissions = new PermissionService($pdo);
        $employeeService = new EmployeeService($pdo);
        $attendanceService = new AttendanceService($pdo);

        $isAdminView = $permissions->userHas($user, "attendance.manage");
        $ownEmployee = $employeeService->findByUserId($user->id);

        $from = trim((string) ($_GET["from"] ?? ""));
        $to = trim((string) ($_GET["to"] ?? ""));
        $status = trim((string) ($_GET["status"] ?? ""));
        $shift = trim((string) ($_GET["shift"] ?? ""));
        $employeeFilter = trim((string) ($_GET["employee_id"] ?? ""));
        $shiftOptions = $attendanceService->shiftOptions();
        $validShift = isset($shiftOptions[$shift]) ? $shift : "";

        if ($isAdminView) {
            $employeeId = $employeeFilter !== "" && ctype_digit($employeeFilter) ? (int) $employeeFilter : null;
            $records = $attendanceService->adminList(
                $employeeId,
                $from !== "" ? $from : null,
                $to !== "" ? $to : null,
                $status !== "" ? $status : null,
                null,
                $validShift !== "" ? $validShift : null
            );
            $employees = $employeeService->findAll();
        } else {
            $records = $ownEmployee !== null
                ? $attendanceService->history($ownEmployee->id, $from !== "" ? $from : null, $to !== "" ? $to : null)
                : [];
            if ($status !== "") {
                $records = array_values(array_filter($records, static fn ($r) => $r->status === $status));
            }
            if ($validShift !== "") {
                $records = array_values(array_filter($records, static fn ($r) => $r->shift === $validShift));
            }
            $employees = [];
        }

        View::render("Attendance/history", [
            "pageTitle" => "Riwayat Absensi",
            "user" => $user,
            "records" => $records,
            "employees" => $employees,
            "shiftOptions" => $shiftOptions,
            "isAdminView" => $isAdminView,
            "canCreateRevision" => $permissions->userHas($user, "revision.create"),
            "ownEmployeeId" => $ownEmployee?->id,
            "filters" => [
                "from" => $from,
                "to" => $to,
                "status" => $status,
                "shift" => $validShift,
                "employee_id" => $employeeFilter,
            ],
        ]);
    }

    public function photo(int|string $id, string $side): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        if ($user === null) {
            View::renderError(403);
            return;
        }

        $side = strtolower($side);
        if (!in_array($side, ["in", "out"], true)) {
            View::renderError(404);
            return;
        }

        $repository = new AttendanceRepository($pdo);
        $state = $repository->findPhotoState((int) $id);
        if ($state === null) {
            View::renderError(404);
            return;
        }

        $permissions = new PermissionService($pdo);
        if (!$permissions->userHas($user, "attendance.manage")) {
            $ownEmployee = (new EmployeeService($pdo))->findByUserId($user->id);
            if ($ownEmployee === null || $ownEmployee->id !== (int) $state["employee_id"]) {
                View::renderError(403);
                return;
            }
        }

        $photoPath = $side === "in" ? $state["clock_in_photo"] : $state["clock_out_photo"];
        if (!is_string($photoPath) || $photoPath === "") {
            View::renderError(404);
            return;
        }

        if (preg_match('~^attendance/[A-Za-z0-9._-]+$~', $photoPath)) {
            $full = rtrim(UPLOAD_PATH, "/") . "/" . $photoPath;
            $content = is_file($full) ? @file_get_contents($full) : false;
            if ($content !== false) {
                $this->serveLocalPhoto($photoPath, $content);
                return;
            }
        }

        $config = getB2Config();
        if (!B2Client::isConfigured($config)) {
            View::renderError(404);
            return;
        }

        try {
            $url = $this->makeB2Client($config)->createDownloadUrl($photoPath, 300);
        } catch (\Throwable $exception) {
            Logging::get("app")->warning("Gagal membuat tautan unduh arsip foto B2", [
                "attendance_id" => (int) $id,
                "side" => $side,
                "path" => $photoPath,
                "error" => $exception->getMessage(),
            ]);
            View::renderError(404);
            return;
        }

        header("Referrer-Policy: no-referrer");
        View::redirect($url);
    }

    protected function makeB2Client(array $config): B2Client
    {
        return new B2Client($config);
    }

    private function serveLocalPhoto(string $photoPath, string $content): void
    {
        header("Content-Type: " . Image::mimeForPath($photoPath));
        header("Content-Length: " . strlen($content));
        header("Cache-Control: private, max-age=3600");
        header("X-Content-Type-Options: nosniff");

        echo $content;
        if (getenv("mode") !== "test") {
            exit();
        }
    }

    private function submitClock(bool $isClockIn): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $employee = (new EmployeeService($pdo))->findByUserId($user->id);

        if ($employee === null) {
            Flasher::flash("Akun Anda belum tertaut ke data karyawan. Hubungi admin.", "warning");
            View::redirect("/");
            return;
        }

        try {
            $service = new AttendanceService($pdo);
            $photoData = $_POST["photo_data"] ?? null;
            $photo = is_string($photoData) ? $photoData : null;

            if ($isClockIn) {
                $shift = trim((string) ($_POST["shift"] ?? ""));
                if ($shift === "") {
                    throw new ValidationException("Pilih shift terlebih dahulu");
                }
                $attendance = $service->clockIn(
                    $employee->id,
                    $_POST["lat"] ?? "",
                    $_POST["lng"] ?? "",
                    $photo,
                    null,
                    true,
                    $shift
                );
                Flasher::flash(
                    "Clock in berhasil pukul " . formatTime($attendance->clockInAt)
                        . " (" . strtoupper($attendance->status) . " · " . \Programmerkeren\AbsensiOnline\Domain\Attendance::shiftLabel($attendance->shift) . ").",
                    "success"
                );
            } else {
                $reason = trim((string) ($_POST["early_out_reason"] ?? ""));
                $attendance = $service->clockOut(
                    $employee->id,
                    $_POST["lat"] ?? "",
                    $_POST["lng"] ?? "",
                    $photo,
                    null,
                    true,
                    $reason !== "" ? $reason : null
                );
                $message = "Clock out berhasil pukul " . formatTime($attendance->clockOutAt) . ".";
                if ($attendance->notes !== null && str_contains($attendance->notes, "Pulang cepat")) {
                    $message .= " Alasan pulang cepat tercatat.";
                }
                Flasher::flash($message, "success");
            }
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/attendance");
    }
}
