<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\DivisionService;
use Programmerkeren\AbsensiOnline\Service\EmployeeService;
use Programmerkeren\AbsensiOnline\Service\SessionService;
use Programmerkeren\AbsensiOnline\Service\UserService;

class EmployeeController
{
    public function index(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $search = trim((string) ($_GET["q"] ?? ""));
        $category = trim((string) ($_GET["category"] ?? ""));

        View::render("Employee/index", [
            "pageTitle" => "Data Karyawan",
            "user" => $user,
            "employees" => (new EmployeeService($pdo))->findAll(
                $search !== "" ? $search : null,
                $category !== "" ? $category : null
            ),
            "filters" => ["q" => $search, "category" => $category],
        ]);
    }

    public function create(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();

        View::render("Employee/form", [
            "pageTitle" => "Tambah Karyawan",
            "user" => $user,
            "employee" => null,
            "users" => (new UserService())->listAll($pdo),
            "divisions" => (new DivisionService($pdo))->findAll(),
            "formAction" => "/employees",
        ]);
    }

    public function store(): void
    {
        $user = (new SessionService())->current();

        try {
            $employee = (new EmployeeService())->create($_POST);
            Flasher::flash("Karyawan " . $employee->name . " berhasil ditambahkan.", "success");
            View::redirect("/employees");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
            View::redirect("/employees/create");
        }
    }

    public function edit(int|string $id): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $employee = (new EmployeeService($pdo))->findById((int) $id);

        if ($employee === null) {
            View::renderError(404);
            return;
        }

        View::render("Employee/form", [
            "pageTitle" => "Edit Karyawan",
            "user" => $user,
            "employee" => $employee,
            "users" => (new UserService())->listAll($pdo),
            "divisions" => (new DivisionService($pdo))->findAll(),
            "formAction" => "/employees/" . $employee->id,
        ]);
    }

    public function update(int|string $id): void
    {
        try {
            (new EmployeeService())->update((int) $id, $_POST);
            Flasher::flash("Data karyawan berhasil diperbarui.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/employees/" . (int) $id . "/edit");
    }

    public function toggle(int|string $id): void
    {
        try {
            $active = (new EmployeeService())->toggleActive((int) $id);
            Flasher::flash("Karyawan berhasil " . ($active ? "diaktifkan" : "dinonaktifkan") . ".", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/employees");
    }

    public function delete(int|string $id): void
    {
        try {
            (new EmployeeService())->delete((int) $id);
            Flasher::flash("Karyawan berhasil dihapus.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/employees");
    }

    public function face(int|string $id): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $employee = (new EmployeeService($pdo))->findById((int) $id);

        if ($employee === null) {
            View::renderError(404);
            return;
        }

        View::render("Employee/face", [
            "pageTitle" => "Enrollment Wajah",
            "user" => $user,
            "employee" => $employee,
            "hasFace" => $employee->hasFaceTemplate(),
        ]);
    }

    public function enrollFace(int|string $id): void
    {
        try {
            (new EmployeeService())->enrollFace((int) $id, $_POST["descriptor"] ?? "", $_FILES["photo"] ?? null);
            Flasher::flash("Template wajah berhasil disimpan.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/employees/" . (int) $id . "/face");
    }

    public function removeFace(int|string $id): void
    {
        try {
            (new EmployeeService())->removeFace((int) $id);
            Flasher::flash("Template wajah berhasil dihapus.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/employees/" . (int) $id . "/face");
    }
}
