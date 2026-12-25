<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\EmployeeService;
use Programmerkeren\AbsensiOnline\Service\SessionService;
use Programmerkeren\AbsensiOnline\Service\WageService;

class WageController
{
    public function index(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();

        View::render("Wage/index", [
            "pageTitle" => "Upah Harian",
            "user" => $user,
            "wages" => (new WageService($pdo))->findAll(),
        ]);
    }

    public function create(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();

        View::render("Wage/form", [
            "pageTitle" => "Tambah Upah",
            "user" => $user,
            "wage" => null,
            "employees" => (new EmployeeService($pdo))->findAll(null, "harian"),
            "formAction" => "/wages",
        ]);
    }

    public function store(): void
    {
        $user = (new SessionService())->current();

        try {
            (new WageService())->create($_POST, $user->id);
            Flasher::flash("Setting upah berhasil ditambahkan.", "success");
            View::redirect("/wages");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
            View::redirect("/wages/create");
        }
    }

    public function edit(int|string $id): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $wage = (new WageService($pdo))->findById((int) $id);

        if ($wage === null) {
            View::renderError(404);
            return;
        }

        View::render("Wage/form", [
            "pageTitle" => "Edit Upah",
            "user" => $user,
            "wage" => $wage,
            "employees" => (new EmployeeService($pdo))->findAll(null, "harian"),
            "formAction" => "/wages/" . $wage->id,
        ]);
    }

    public function update(int|string $id): void
    {
        try {
            (new WageService())->update((int) $id, $_POST);
            Flasher::flash("Setting upah berhasil diperbarui.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/wages/" . (int) $id . "/edit");
    }

    public function toggle(int|string $id): void
    {
        try {
            $active = (new WageService())->toggle((int) $id);
            Flasher::flash("Upah berhasil " . ($active ? "diaktifkan" : "dinonaktifkan") . ".", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/wages");
    }

    public function delete(int|string $id): void
    {
        try {
            (new WageService())->delete((int) $id);
            Flasher::flash("Setting upah berhasil dihapus.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/wages");
    }
}
