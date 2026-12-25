<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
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
            "today" => $service->today($employee->id),
            "todayDate" => $service->todayWib(),
            "settings" => [
                "office_lat" => $settings->officeLatitude(),
                "office_lng" => $settings->officeLongitude(),
                "radius_m" => $settings->attendanceRadiusM(),
                "work_start" => $settings->workStartTime(),
                "late_tolerance" => $settings->lateToleranceMin(),
            ],
            "hasFace" => $employee->hasFaceTemplate(),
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
        $employeeFilter = trim((string) ($_GET["employee_id"] ?? ""));

        if ($isAdminView) {
            $employeeId = $employeeFilter !== "" && ctype_digit($employeeFilter) ? (int) $employeeFilter : null;
            $records = $attendanceService->adminList(
                $employeeId,
                $from !== "" ? $from : null,
                $to !== "" ? $to : null,
                $status !== "" ? $status : null
            );
            $employees = $employeeService->findAll();
        } else {
            $records = $ownEmployee !== null
                ? $attendanceService->history($ownEmployee->id, $from !== "" ? $from : null, $to !== "" ? $to : null)
                : [];
            if ($status !== "") {
                $records = array_values(array_filter($records, static fn ($r) => $r->status === $status));
            }
            $employees = [];
        }

        View::render("Attendance/history", [
            "pageTitle" => "Riwayat Absensi",
            "user" => $user,
            "records" => $records,
            "employees" => $employees,
            "isAdminView" => $isAdminView,
            "filters" => [
                "from" => $from,
                "to" => $to,
                "status" => $status,
                "employee_id" => $employeeFilter,
            ],
        ]);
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
            $params = [
                $employee->id,
                $_POST["descriptor"] ?? "",
                $_POST["lat"] ?? "",
                $_POST["lng"] ?? "",
                $_FILES["photo"] ?? null,
            ];

            if ($isClockIn) {
                $attendance = $service->clockIn(...$params);
                Flasher::flash(
                    "Clock in berhasil pukul " . formatTime($attendance->clockInAt) . " (" . strtoupper($attendance->status) . ").",
                    "success"
                );
            } else {
                $attendance = $service->clockOut(...$params);
                Flasher::flash("Clock out berhasil pukul " . formatTime($attendance->clockOutAt) . ".", "success");
            }
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/attendance");
    }
}
