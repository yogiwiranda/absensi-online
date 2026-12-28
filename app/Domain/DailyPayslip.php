<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Domain;

class DailyPayslip
{
    public function __construct(
        public int $id,
        public int $periodId,
        public int $employeeId,
        public string $employeeName,
        public ?string $employeeCode,
        public string $category,
        public float $dailyWage,
        public int $daysPresent,
        public float $baseTotal,
        public int $overtimeMinutes,
        public float $overtimeTotal,
        public float $deduction,
        public float $takeHomePay,
        public string $details,
        public ?string $periodStart = null,
        public ?string $periodEnd = null,
        public ?string $periodStatus = null,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row["id"],
            periodId: (int) $row["period_id"],
            employeeId: (int) $row["employee_id"],
            employeeName: $row["employee_name"],
            employeeCode: $row["employee_code"] ?? null,
            category: $row["category"],
            dailyWage: (float) $row["daily_wage"],
            daysPresent: (int) $row["days_present"],
            baseTotal: (float) $row["base_total"],
            overtimeMinutes: (int) $row["overtime_minutes"],
            overtimeTotal: (float) $row["overtime_total"],
            deduction: (float) $row["deduction"],
            takeHomePay: (float) $row["take_home_pay"],
            details: $row["details"] ?? "{}",
            periodStart: $row["period_start"] ?? null,
            periodEnd: $row["period_end"] ?? null,
            periodStatus: $row["period_status"] ?? null,
        );
    }

    /** @return array<string,mixed> */
    public function detailArray(): array
    {
        $decoded = json_decode($this->details, true);

        return is_array($decoded) ? $decoded : [];
    }

    public function slipNumber(): string
    {
        $period = $this->periodStart !== null ? date("Ym", strtotime($this->periodStart)) : sprintf("%04d", $this->periodId);
        $code = $this->employeeCode !== null && $this->employeeCode !== "" ? $this->employeeCode : "EMP" . $this->employeeId;

        return "SLIP-" . $period . "-" . $code;
    }
}
