<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\DivisionService;
use Programmerkeren\AbsensiOnline\Service\SessionService;

class DivisionController
{
    public function index(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();

        View::render("Division/index", [
            "pageTitle" => "Master Divisi",
            "user" => $user,
            "divisions" => (new DivisionService($pdo))->findAll(),
        ]);
    }

    public function create(): void
    {
        $user = (new SessionService())->current();

        View::render("Division/form", [
            "pageTitle" => "Tambah Divisi",
            "user" => $user,
            "division" => null,
            "formAction" => "/divisions",
        ]);
    }

    public function store(): void
    {
        try {
            $division = (new DivisionService())->create($_POST);
            Flasher::flash("Divisi " . $division->name . " berhasil ditambahkan.", "success");
            View::redirect("/divisions");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
            View::redirect("/divisions/create");
        }
    }

    public function edit(int|string $id): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $division = (new DivisionService($pdo))->findById((int) $id);

        if ($division === null) {
            View::renderError(404);
            return;
        }

        View::render("Division/form", [
            "pageTitle" => "Edit Divisi",
            "user" => $user,
            "division" => $division,
            "formAction" => "/divisions/" . $division->id,
        ]);
    }

    public function update(int|string $id): void
    {
        try {
            (new DivisionService())->update((int) $id, $_POST);
            Flasher::flash("Divisi berhasil diperbarui.", "success");
            View::redirect("/divisions");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
            View::redirect("/divisions/" . (int) $id . "/edit");
        }
    }

    public function toggle(int|string $id): void
    {
        try {
            $active = (new DivisionService())->toggle((int) $id);
            Flasher::flash("Divisi berhasil " . ($active ? "diaktifkan" : "dinonaktifkan") . ".", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/divisions");
    }

    public function delete(int|string $id): void
    {
        try {
            (new DivisionService())->delete((int) $id);
            Flasher::flash("Divisi berhasil dihapus.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/divisions");
    }
}
