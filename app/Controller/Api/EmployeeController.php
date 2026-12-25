<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller\Api;

use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\EmployeeService;

class EmployeeController extends ApiController
{
    public function index(): void
    {
        $search = trim((string) ($_GET["search"] ?? ""));
        $category = trim((string) ($_GET["category"] ?? ""));
        $activeOnly = ($_GET["active_only"] ?? "") === "1";

        $employees = (new EmployeeService($this->pdo))->findAll(
            $search !== "" ? $search : null,
            $category !== "" ? $category : null,
            $activeOnly
        );

        $this->success(array_map(fn ($employee) => $this->employee($employee), $employees));
    }

    public function show(int|string $id): void
    {
        $employee = (new EmployeeService($this->pdo))->findById((int) $id);
        if ($employee === null) {
            $this->notFound("Karyawan");
            return;
        }

        $this->success($this->employee($employee));
    }

    public function store(): void
    {
        $input = $this->input();
        if ($input === null) {
            return;
        }

        try {
            $employee = (new EmployeeService($this->pdo))->create($input);
            $this->success($this->employee($employee), 201, "Karyawan berhasil dibuat");
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }

    public function update(int|string $id): void
    {
        $input = $this->input();
        if ($input === null) {
            return;
        }

        try {
            $service = new EmployeeService($this->pdo);
            $service->update((int) $id, $input);
            $employee = $service->findById((int) $id);
            if ($employee === null) {
                $this->notFound("Karyawan");
                return;
            }
            $this->success($this->employee($employee), 200, "Karyawan berhasil diperbarui");
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }
}
