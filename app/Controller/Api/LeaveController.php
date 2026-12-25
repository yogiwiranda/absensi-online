<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller\Api;

use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\LeaveService;

class LeaveController extends ApiController
{
    public function index(): void
    {
        $status = trim((string) ($_GET["status"] ?? ""));
        $service = new LeaveService($this->pdo);

        if ($this->canManage("leave.approve")) {
            $requests = $service->findAll($status !== "" ? $status : null);
        } else {
            $employee = $this->employeeForUser();
            $requests = $employee === null ? [] : array_values(array_filter(
                $service->findAll(null, $employee->id),
                static fn ($r) => $status === "" || $r->status === $status
            ));
        }

        $this->success(array_map(fn ($item) => $this->leave($item), $requests));
    }

    public function store(): void
    {
        $input = $this->input();
        if ($input === null) {
            return;
        }

        $employee = $this->employeeForUser();
        if ($employee === null) {
            $this->fail("Akun API belum tertaut ke data karyawan", 422);
            return;
        }

        try {
            $leave = (new LeaveService($this->pdo))->create(
                $employee->id,
                (string) ($input["type"] ?? ""),
                (string) ($input["start_date"] ?? ""),
                (string) ($input["end_date"] ?? ""),
                (string) ($input["reason"] ?? "")
            );
            $this->success($this->leave($leave), 201, "Pengajuan berhasil dibuat");
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }

    public function approve(int|string $id): void
    {
        $input = $this->input() ?? [];

        try {
            $service = new LeaveService($this->pdo);
            $service->approve((int) $id, $this->currentUser()->id, (string) ($input["note"] ?? ""));
            $leave = $service->findById((int) $id);
            $this->success($leave === null ? null : $this->leave($leave), 200, "Pengajuan disetujui");
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }

    public function reject(int|string $id): void
    {
        $input = $this->input() ?? [];

        try {
            $service = new LeaveService($this->pdo);
            $service->reject((int) $id, $this->currentUser()->id, (string) ($input["note"] ?? ""));
            $leave = $service->findById((int) $id);
            $this->success($leave === null ? null : $this->leave($leave), 200, "Pengajuan ditolak");
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }
}
