<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;
use Programmerkeren\AbsensiOnline\Service\OvertimeService;
use Programmerkeren\AbsensiOnline\Service\PermissionService;
use Programmerkeren\AbsensiOnline\Service\SessionService;

class OvertimeController
{
    public function index(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $permissions = new PermissionService($pdo);
        $isAdmin = $permissions->userHas($user, "overtime.approve");
        $status = trim((string) ($_GET["status"] ?? ""));

        $service = new OvertimeService($pdo);
        if ($isAdmin) {
            $requests = $service->findAll($status !== "" ? $status : null);
        } else {
            $employee = (new EmployeeRepository($pdo))->findByUserId($user->id);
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

        View::render("Overtime/index", [
            "pageTitle" => "Pengajuan Lembur",
            "user" => $user,
            "requests" => $requests,
            "isAdmin" => $isAdmin,
            "statusFilter" => $status,
            "canCreate" => $permissions->userHas($user, "overtime.create"),
        ]);
    }

    public function create(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $employee = (new EmployeeRepository($pdo))->findByUserId($user->id);

        if ($employee === null) {
            Flasher::flash("Akun Anda belum tertaut ke data karyawan.", "warning");
            View::redirect("/overtimes");
            return;
        }

        View::render("Overtime/form", [
            "pageTitle" => "Ajukan Lembur",
            "user" => $user,
            "employee" => $employee,
        ]);
    }

    public function store(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $employee = (new EmployeeRepository($pdo))->findByUserId($user->id);

        if ($employee === null) {
            Flasher::flash("Akun Anda belum tertaut ke data karyawan.", "warning");
            View::redirect("/overtimes");
            return;
        }

        try {
            (new OvertimeService($pdo))->create(
                $employee->id,
                (string) ($_POST["overtime_date"] ?? ""),
                (string) ($_POST["start_time"] ?? ""),
                (string) ($_POST["end_time"] ?? ""),
                (string) ($_POST["description"] ?? "")
            );
            Flasher::flash("Pengajuan lembur berhasil dikirim.", "success");
            View::redirect("/overtimes");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
            View::redirect("/overtimes/create");
        }
    }

    public function approve(int|string $id): void
    {
        $user = (new SessionService())->current();

        try {
            (new OvertimeService())->approve((int) $id, $user->id, (string) ($_POST["note"] ?? ""));
            Flasher::flash("Pengajuan lembur disetujui.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/overtimes");
    }

    public function reject(int|string $id): void
    {
        $user = (new SessionService())->current();

        try {
            (new OvertimeService())->reject((int) $id, $user->id, (string) ($_POST["note"] ?? ""));
            Flasher::flash("Pengajuan lembur ditolak.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/overtimes");
    }
}
