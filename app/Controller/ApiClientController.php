<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\Logging;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\ApiClient;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\ApiClientService;
use Programmerkeren\AbsensiOnline\Service\PermissionService;
use Programmerkeren\AbsensiOnline\Service\SessionService;

class ApiClientController
{
    public function index(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();

        View::render("ApiClient/index", [
            "pageTitle" => "API Client",
            "user" => $user,
            "clients" => (new ApiClientService($pdo))->findAll(),
            "permissions" => PermissionService::PERMISSIONS,
        ]);
    }

    public function store(): void
    {
        $actor = (new SessionService())->current();

        try {
            $result = (new ApiClientService())->create($_POST, $actor->id);
            Logging::get("auth")->info("API client dibuat", [
                "by" => $actor->id,
                "client_id" => $result["client"]->id,
            ]);
            $this->showKey($result["client"], $result["key"], "API Client Dibuat");
            return;
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/api-clients");
    }

    public function regenerate(int|string $id): void
    {
        $actor = (new SessionService())->current();

        try {
            $result = (new ApiClientService())->regenerate((int) $id);
            Logging::get("auth")->info("API key di-generate ulang", [
                "by" => $actor->id,
                "client_id" => (int) $id,
            ]);
            $this->showKey($result["client"], $result["key"], "API Key Baru");
            return;
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/api-clients");
    }

    public function toggle(int|string $id): void
    {
        $actor = (new SessionService())->current();

        try {
            $active = (new ApiClientService())->toggle((int) $id);
            $status = $active ? "diaktifkan" : "dinonaktifkan";
            Logging::get("auth")->info("API client " . $status, ["by" => $actor->id, "client_id" => (int) $id]);
            Flasher::flash("API client berhasil " . $status . ".", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/api-clients");
    }

    public function delete(int|string $id): void
    {
        $actor = (new SessionService())->current();

        try {
            (new ApiClientService())->delete((int) $id);
            Logging::get("auth")->info("API client dihapus", ["by" => $actor->id, "client_id" => (int) $id]);
            Flasher::flash("API client berhasil dicabut dan dihapus.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/api-clients");
    }

    private function showKey(ApiClient $client, string $key, string $title): void
    {
        $user = (new SessionService())->current();

        View::render("ApiClient/created", [
            "pageTitle" => $title,
            "user" => $user,
            "client" => $client,
            "key" => $key,
        ]);
    }
}
