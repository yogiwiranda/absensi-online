<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\AttendanceRepository;
use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;
use Programmerkeren\AbsensiOnline\Service\AttendanceRevisionService;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\EmployeeService;
use Programmerkeren\AbsensiOnline\Service\PermissionService;
use Programmerkeren\AbsensiOnline\Service\SessionService;

class AttendanceRevisionController
{
    public function index(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $permissions = new PermissionService($pdo);
        $isApprover = $permissions->userHas($user, "revision.approve");
        $status = trim((string) ($_GET["status"] ?? ""));

        $service = new AttendanceRevisionService($pdo);
        $employee = (new EmployeeRepository($pdo))->findByUserId($user->id);
        if ($isApprover) {
            $requests = $service->findAll($status !== "" ? $status : null);
        } else {
            if ($employee !== null) {
                $service->markResultsSeenForEmployee($employee->id);
            }
            $requests = $employee !== null
                ? array_values(array_filter(
                    $service->findAll(null, $employee->id),
                    static fn ($r) => $status === "" || $r->status === $status
                ))
                : [];
        }

        $attendanceRepository = new AttendanceRepository($pdo);
        $currentAttendances = [];
        $draftPeriods = [];
        foreach ($requests as $request) {
            $currentAttendances[$request->id] = $attendanceRepository->findByEmployeeDate(
                $request->employeeId,
                $request->attendanceDate
            );
            if ($request->status === "approved") {
                $draftPeriods[$request->id] = $service->draftPeriodForDate($request->attendanceDate);
            }
        }

        View::render("AttendanceRevision/index", [
            "pageTitle" => "Revisi Absensi",
            "user" => $user,
            "requests" => $requests,
            "isApprover" => $isApprover,
            "statusFilter" => $status,
            "canCreate" => $permissions->userHas($user, "revision.create"),
            "canGeneratePayroll" => $permissions->userHas($user, "payroll.generate"),
            "currentAttendances" => $currentAttendances,
            "draftPeriods" => $draftPeriods,
        ]);
    }

    public function create(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $employee = (new EmployeeRepository($pdo))->findByUserId($user->id);

        if ($employee === null) {
            Flasher::flash("Akun Anda belum tertaut ke data karyawan.", "warning");
            View::redirect("/attendance-revisions");
            return;
        }

        $attendanceService = new AttendanceService($pdo);
        $selectedDate = trim((string) ($_GET["date"] ?? ""));
        if ($selectedDate === "" || !EmployeeService::isValidDate($selectedDate)) {
            $selectedDate = $attendanceService->todayWib();
        }

        $shiftOptions = $attendanceService->shiftOptions();
        $attendance = (new AttendanceRepository($pdo))->findByEmployeeDate($employee->id, $selectedDate);
        $shift = $attendance !== null && isset($shiftOptions[$attendance->shift]) ? $attendance->shift : "non_shift";
        $prefill = [
            "clock_in_at" => $attendance?->clockInAt !== null ? str_replace(" ", "T", substr($attendance->clockInAt, 0, 16)) : "",
            "clock_out_at" => $attendance?->clockOutAt !== null ? str_replace(" ", "T", substr($attendance->clockOutAt, 0, 16)) : "",
        ];

        View::render("AttendanceRevision/form", [
            "pageTitle" => "Ajukan Revisi Absensi",
            "user" => $user,
            "employee" => $employee,
            "shiftOptions" => $shiftOptions,
            "selectedDate" => $selectedDate,
            "attendance" => $attendance,
            "shift" => $shift,
            "prefill" => $prefill,
        ]);
    }

    public function store(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $employee = (new EmployeeRepository($pdo))->findByUserId($user->id);

        if ($employee === null) {
            Flasher::flash("Akun Anda belum tertaut ke data karyawan.", "warning");
            View::redirect("/attendance-revisions");
            return;
        }

        try {
            (new AttendanceRevisionService($pdo))->create(
                $employee->id,
                (string) ($_POST["shift"] ?? ""),
                (string) ($_POST["clock_in_at"] ?? ""),
                (string) ($_POST["clock_out_at"] ?? ""),
                (string) ($_POST["reason"] ?? "")
            );
            Flasher::flash("Pengajuan revisi absensi berhasil dikirim dan menunggu persetujuan.", "success");
            View::redirect("/attendance-revisions");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
            View::redirect("/attendance-revisions/create");
        }
    }

    public function approve(int|string $id): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();

        try {
            $service = new AttendanceRevisionService($pdo);
            $service->approve((int) $id, $user->id, (string) ($_POST["note"] ?? ""));
            $revision = $service->findById((int) $id);
            $draft = $revision !== null ? $service->draftPeriodForDate($revision->attendanceDate) : null;
            Flasher::flash(
                $draft !== null
                    ? "Pengajuan revisi absensi disetujui. Generate ulang periode draft agar slip memakai data terbaru."
                    : "Pengajuan revisi absensi disetujui.",
                "success"
            );
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/attendance-revisions");
    }

    public function reject(int|string $id): void
    {
        $user = (new SessionService())->current();

        try {
            (new AttendanceRevisionService())->reject((int) $id, $user->id, (string) ($_POST["note"] ?? ""));
            Flasher::flash("Pengajuan revisi absensi ditolak.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/attendance-revisions");
    }
}
