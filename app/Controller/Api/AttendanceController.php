<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller\Api;

use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;

class AttendanceController extends ApiController
{
    public function index(): void
    {
        $service = new AttendanceService($this->pdo);
        $from = trim((string) ($_GET["from"] ?? ""));
        $to = trim((string) ($_GET["to"] ?? ""));
        $status = trim((string) ($_GET["status"] ?? ""));

        if ($this->canManage("attendance.manage")) {
            $employeeId = isset($_GET["employee_id"]) && ctype_digit((string) $_GET["employee_id"])
                ? (int) $_GET["employee_id"]
                : null;
            $records = $service->adminList(
                $employeeId,
                $from !== "" ? $from : null,
                $to !== "" ? $to : null,
                $status !== "" ? $status : null
            );
        } else {
            $employee = $this->employeeForUser();
            $records = $employee === null ? [] : $service->history(
                $employee->id,
                $from !== "" ? $from : null,
                $to !== "" ? $to : null
            );
            if ($status !== "") {
                $records = array_values(array_filter($records, static fn ($r) => $r->status === $status));
            }
        }

        $this->success(array_map(fn ($item) => $this->attendance($item), $records));
    }

    public function clockIn(): void
    {
        $this->submitClock(true);
    }

    public function clockOut(): void
    {
        $this->submitClock(false);
    }

    private function submitClock(bool $isClockIn): void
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
            $service = new AttendanceService($this->pdo);
            $descriptor = $input["descriptor"] ?? "";
            if (is_array($descriptor)) {
                $descriptor = json_encode($descriptor);
            }
            $params = [
                $employee->id,
                $descriptor,
                $input["lat"] ?? ($input["latitude"] ?? ""),
                $input["lng"] ?? ($input["longitude"] ?? ""),
                null,
                is_string($input["now"] ?? null) ? $input["now"] : null,
            ];

            $attendance = $isClockIn ? $service->clockIn(...$params) : $service->clockOut(...$params);
            $this->success(
                $this->attendance($attendance),
                201,
                $isClockIn ? "Clock in berhasil" : "Clock out berhasil"
            );
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }
}
