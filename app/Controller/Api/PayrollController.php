<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller\Api;

use Programmerkeren\AbsensiOnline\Domain\DailyPayslip;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\PayrollService;

class PayrollController extends ApiController
{
    public function periods(): void
    {
        $service = new PayrollService($this->pdo);
        $periods = $this->hasFullPayrollAccess() ? $service->periods() : $service->periods("final");
        $this->success(array_map(fn ($period) => $this->period($period), $periods));
    }

    public function generate(): void
    {
        $input = $this->input();
        if ($input === null) {
            return;
        }

        try {
            $period = (new PayrollService($this->pdo))->generate(
                (string) ($input["start_date"] ?? ""),
                (string) ($input["end_date"] ?? ""),
                $this->currentUser()->id
            );
            $this->success($this->period($period), 201, "Periode penggajian berhasil di-generate");
        } catch (ValidationException $exception) {
            $this->validation($exception);
        }
    }

    public function periodSlips(int|string $id): void
    {
        $service = new PayrollService($this->pdo);
        $period = $service->findPeriod((int) $id);
        if ($period === null) {
            $this->notFound("Periode penggajian");
            return;
        }
        if (!$this->hasFullPayrollAccess() && $period->status !== "final") {
            $this->fail("Periode penggajian masih draft dan slip belum dapat diakses", 403);
            return;
        }

        if ($this->hasFullPayrollAccess()) {
            $slips = $service->slipsForPeriod($period->id);
        } else {
            $employee = $this->employeeForUser();
            $slips = $employee === null ? [] : $service->slipsForPeriod($period->id, $employee->id);
        }

        $this->success([
            "period" => $this->period($period),
            "slips" => array_map(fn ($slip) => $this->slip($slip), $slips),
        ]);
    }

    public function slips(): void
    {
        $service = new PayrollService($this->pdo);
        if ($this->hasFullPayrollAccess()) {
            $slips = $service->allSlips();
        } else {
            $employee = $this->employeeForUser();
            $slips = $employee === null ? [] : $service->slipsForEmployee($employee->id, "final");
        }

        $this->success(array_map(fn ($slip) => $this->slip($slip), $slips));
    }

    public function slipShow(int|string $id): void
    {
        $service = new PayrollService($this->pdo);
        $slip = $service->findSlip((int) $id);
        if ($slip === null) {
            $this->notFound("Slip gaji");
            return;
        }
        if (!$this->canAccessSlip($slip)) {
            $this->fail("Anda tidak berhak mengakses slip gaji milik karyawan lain", 403);
            return;
        }
        if (!$this->hasFullPayrollAccess() && $slip->periodStatus !== "final") {
            $this->fail("Slip gaji periode ini masih draft dan belum dapat diakses", 403);
            return;
        }

        $this->success($this->slip($slip));
    }

    private function hasFullPayrollAccess(): bool
    {
        return $this->canManage("payroll.generate") || $this->canManage("payroll.print");
    }

    private function canAccessSlip(DailyPayslip $slip): bool
    {
        if ($this->hasFullPayrollAccess()) {
            return true;
        }

        $employee = $this->employeeForUser();

        return $employee !== null
            && $employee->id === $slip->employeeId
            && $this->canManage("payslip.view.own");
    }
}
