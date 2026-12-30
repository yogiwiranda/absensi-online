<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller\Api;

use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\AttendanceRevisionService;

class AttendanceRevisionController extends ApiController
{
    public function index(): void
    {
        $status = trim((string) ($_GET["status"] ?? ""));
        $service = new AttendanceRevisionService($this->pdo);

        if ($this->canManage("revision.approve")) {
            $requests = $service->findAll($status !== "" ? $status : null);
        } else {
            $employee = $this->employeeForUser();
            $requests = $employee === null ? [] : array_values(array_filter(
                $service->findAll(null, $employee->id),
                static fn ($r) => $status === "" || $r->status === $status
            ));
        }

        $this->success(array_map(fn ($item) => $this->attendanceRevision($item), $requests));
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
            $revision = (new AttendanceRevisionService($this->pdo))->create(
                $employee->id,
                (string) ($input["shift"] ?? "non_shift"),
                (string) ($input["clock_in_at"] ?? ""),
                (string) ($input["clock_out_at"] ?? ""),
                (string) ($input["reason"] ?? "")
            );
            $this->success($this->attendanceRevision($revision), 201, "Pengajuan revisi absensi berhasil dibuat");
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }

    public function approve(int|string $id): void
    {
        $input = $this->input() ?? [];

        try {
            $service = new AttendanceRevisionService($this->pdo);
            $service->approve((int) $id, $this->currentUser()->id, (string) ($input["note"] ?? ""));
            $revision = $service->findById((int) $id);
            $this->success($revision === null ? null : $this->attendanceRevision($revision), 200, "Pengajuan revisi absensi disetujui");
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }

    public function reject(int|string $id): void
    {
        $input = $this->input() ?? [];

        try {
            $service = new AttendanceRevisionService($this->pdo);
            $service->reject((int) $id, $this->currentUser()->id, (string) ($input["note"] ?? ""));
            $revision = $service->findById((int) $id);
            $this->success($revision === null ? null : $this->attendanceRevision($revision), 200, "Pengajuan revisi absensi ditolak");
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }
}
