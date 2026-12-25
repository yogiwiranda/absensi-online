<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller\Api;

use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\OvertimeService;

class OvertimeController extends ApiController
{
    public function index(): void
    {
        $status = trim((string) ($_GET["status"] ?? ""));
        $service = new OvertimeService($this->pdo);

        if ($this->canManage("overtime.approve")) {
            $requests = $service->findAll($status !== "" ? $status : null);
        } else {
            $employee = $this->employeeForUser();
            $requests = $employee === null ? [] : array_values(array_filter(
                $service->findAll(null, $employee->id),
                static fn ($r) => $status === "" || $r->status === $status
            ));
        }

        $this->success(array_map(fn ($item) => $this->overtime($item), $requests));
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
            $overtime = (new OvertimeService($this->pdo))->create(
                $employee->id,
                (string) ($input["overtime_date"] ?? ""),
                (string) ($input["start_time"] ?? ""),
                (string) ($input["end_time"] ?? ""),
                (string) ($input["description"] ?? "")
            );
            $this->success($this->overtime($overtime), 201, "Pengajuan lembur berhasil dibuat");
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }

    public function approve(int|string $id): void
    {
        $input = $this->input() ?? [];

        try {
            $service = new OvertimeService($this->pdo);
            $service->approve((int) $id, $this->currentUser()->id, (string) ($input["note"] ?? ""));
            $overtime = $service->findById((int) $id);
            $this->success($overtime === null ? null : $this->overtime($overtime), 200, "Pengajuan lembur disetujui");
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }

    public function reject(int|string $id): void
    {
        $input = $this->input() ?? [];

        try {
            $service = new OvertimeService($this->pdo);
            $service->reject((int) $id, $this->currentUser()->id, (string) ($input["note"] ?? ""));
            $overtime = $service->findById((int) $id);
            $this->success($overtime === null ? null : $this->overtime($overtime), 200, "Pengajuan lembur ditolak");
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }
}
