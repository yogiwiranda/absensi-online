<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Model\UserCreateRequest;
use Programmerkeren\AbsensiOnline\Repository\UserRepository;
use Programmerkeren\AbsensiOnline\Service\DivisionService;
use Programmerkeren\AbsensiOnline\Service\SessionService;
use Programmerkeren\AbsensiOnline\Service\UserService;

class UserController
{
    public function index(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();

        View::render("User/index", [
            "pageTitle" => "Kelola Pengguna",
            "user" => $user,
            "users" => (new UserRepository($pdo))->findAll(),
        ]);
    }

    public function create(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();

        View::render("User/form", [
            "pageTitle" => "Tambah Pengguna",
            "user" => $user,
            "divisions" => (new DivisionService($pdo))->findAll(true),
        ]);
    }

    public function store(): void
    {
        try {
            $created = (new UserService())->createByAdmin(UserCreateRequest::fromPost($_POST));
            Flasher::flash("Pengguna " . $created->name . " beserta data karyawannya berhasil ditambahkan.", "success");
            View::redirect("/users");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
            View::redirect("/users/create");
        }
    }

    public function updateRole(int|string $id): void
    {
        $actor = (new SessionService())->current();

        try {
            (new UserService())->updateRole($actor->id, (int) $id, (string) ($_POST["role"] ?? ""));
            Flasher::flash("Role pengguna berhasil diperbarui.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/users");
    }

    public function toggle(int|string $id): void
    {
        $actor = (new SessionService())->current();

        try {
            $active = (new UserService())->toggleActive($actor->id, (int) $id);
            Flasher::flash("Pengguna berhasil " . ($active ? "diaktifkan" : "dinonaktifkan") . ".", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/users");
    }

    public function delete(int|string $id): void
    {
        $actor = (new SessionService())->current();

        try {
            (new UserService())->delete($actor->id, (int) $id);
            Flasher::flash("Pengguna berhasil dihapus.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/users");
    }
}
