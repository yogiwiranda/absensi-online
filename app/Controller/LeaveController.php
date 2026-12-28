<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;
use Programmerkeren\AbsensiOnline\Service\LeaveService;
use Programmerkeren\AbsensiOnline\Service\PermissionService;
use Programmerkeren\AbsensiOnline\Service\SessionService;

class LeaveController
{
    public function index(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $permissions = new PermissionService($pdo);
        $isAdmin = $permissions->userHas($user, "leave.approve");
        $status = trim((string) ($_GET["status"] ?? ""));

        $service = new LeaveService($pdo);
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

        View::render("Leave/index", [
            "pageTitle" => "Cuti / Izin / Sakit",
            "user" => $user,
            "requests" => $requests,
            "isAdmin" => $isAdmin,
            "statusFilter" => $status,
            "canCreate" => $permissions->userHas($user, "leave.create"),
        ]);
    }

    public function create(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $employee = (new EmployeeRepository($pdo))->findByUserId($user->id);

        if ($employee === null) {
            Flasher::flash("Akun Anda belum tertaut ke data karyawan.", "warning");
            View::redirect("/leaves");
            return;
        }

        View::render("Leave/form", [
            "pageTitle" => "Ajukan Cuti / Izin / Sakit",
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
            View::redirect("/leaves");
            return;
        }

        try {
            (new LeaveService($pdo))->create(
                $employee->id,
                (string) ($_POST["type"] ?? ""),
                (string) ($_POST["start_date"] ?? ""),
                (string) ($_POST["end_date"] ?? ""),
                (string) ($_POST["reason"] ?? ""),
                $_FILES["attachment"] ?? null
            );
            Flasher::flash("Pengajuan berhasil dikirim dan menunggu persetujuan admin.", "success");
            View::redirect("/leaves");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
            View::redirect("/leaves/create");
        }
    }

    public function approve(int|string $id): void
    {
        $user = (new SessionService())->current();

        try {
            (new LeaveService())->approve((int) $id, $user->id, (string) ($_POST["note"] ?? ""));
            Flasher::flash("Pengajuan disetujui.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/leaves");
    }

    public function reject(int|string $id): void
    {
        $user = (new SessionService())->current();

        try {
            (new LeaveService())->reject((int) $id, $user->id, (string) ($_POST["note"] ?? ""));
            Flasher::flash("Pengajuan ditolak.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/leaves");
    }
}
