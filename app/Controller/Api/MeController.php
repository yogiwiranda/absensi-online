<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller\Api;

use Programmerkeren\AbsensiOnline\Middleware\ApiAuth;
use Programmerkeren\AbsensiOnline\Service\PermissionService;

class MeController extends ApiController
{
    public function show(): void
    {
        $user = $this->currentUser();
        $client = ApiAuth::client();
        $employee = $this->employeeForUser($user);
        $permissionService = new PermissionService($this->pdo);
        $granted = array_values(array_filter(
            $permissionService->allKeys(),
            static fn (string $key) => $permissionService->userHas($user, $key)
                && ($client === null || $client->hasScope("*") || $client->hasScope($key))
        ));

        $this->success([
            "user" => $this->user($user),
            "employee" => $employee === null ? null : [
                "id" => $employee->id,
                "division_id" => $employee->divisionId,
                "division_name" => $employee->divisionName,
                "nip" => $employee->nip,
                "name" => $employee->name,
                "category" => $employee->category,
                "is_active" => $employee->isActive,
                "has_face_template" => $employee->hasFaceTemplate(),
            ],
            "client" => $client === null ? null : $this->client($client),
            "permissions" => $granted,
        ]);
    }
}
