<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use PDO;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\DailyPayslip;
use Programmerkeren\AbsensiOnline\Domain\PayrollPeriod;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\AttendanceRepository;
use Programmerkeren\AbsensiOnline\Repository\DailyPayslipRepository;
use Programmerkeren\AbsensiOnline\Repository\DailyWageRepository;
use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;
use Programmerkeren\AbsensiOnline\Repository\OvertimeRequestRepository;
use Programmerkeren\AbsensiOnline\Repository\PayrollPeriodRepository;

class PayrollService
{
    private const PAID_STATUSES = ["hadir", "terlambat"];

    private PDO $pdo;
    private PayrollPeriodRepository $periods;
    private DailyPayslipRepository $slips;
    private EmployeeRepository $employees;
    private AttendanceRepository $attendances;
    private DailyWageRepository $wages;
    private OvertimeRequestRepository $overtimes;
    private SettingService $settings;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection(Database::defaultEnv());
        $this->periods = new PayrollPeriodRepository($this->pdo);
        $this->slips = new DailyPayslipRepository($this->pdo);
        $this->employees = new EmployeeRepository($this->pdo);
        $this->attendances = new AttendanceRepository($this->pdo);
        $this->wages = new DailyWageRepository($this->pdo);
        $this->overtimes = new OvertimeRequestRepository($this->pdo);
        $this->settings = new SettingService($this->pdo);
    }

    /** @return PayrollPeriod[] */
    public function periods(?string $status = null): array
    {
        return $this->periods->findAll($status);
    }

    public function findPeriod(int $id): ?PayrollPeriod
    {
        return $this->periods->findById($id);
    }

    /** @return DailyPayslip[] */
    public function slipsForPeriod(int $periodId, ?int $employeeId = null): array
    {
        return $this->slips->findByPeriod($periodId, $employeeId);
    }

    public function findSlip(int $id): ?DailyPayslip
    {
        return $this->slips->findById($id);
    }

    /** @return DailyPayslip[] */
    public function slipsForEmployee(int $employeeId, ?string $periodStatus = null): array
    {
        return $this->slips->findByEmployee($employeeId, $periodStatus);
    }

    /** @return DailyPayslip[] */
    public function allSlips(?int $employeeId = null): array
    {
        return $this->slips->findAll($employeeId);
    }

    public function countUnreadFinalSlipsForEmployee(int $employeeId): int
    {
        return $this->slips->countUnreadFinalForEmployee($employeeId);
    }

    public function markFinalSlipsSeenForEmployee(int $employeeId): void
    {
        $this->slips->markFinalSeenForEmployee($employeeId);
    }

    /** @return string[] */
    public function finalizeIssues(PayrollPeriod $period): array
    {
        $slips = $this->slips->findByPeriod($period->id);
        if ($slips === []) {
            return ["Belum ada slip gaji pada periode ini. Generate slip terlebih dahulu."];
        }

        $issues = [];
        $totalDaysPresent = 0;
        $incompleteSnapshots = [];
        $employeeIds = [];
        $snapshotsByEmployee = [];

        foreach ($slips as $slip) {
            $employeeIds[] = $slip->employeeId;
            $totalDaysPresent += $slip->daysPresent;
            $days = $slip->detailArray()["days"] ?? [];

            if (!is_array($days)) {
                continue;
            }
            $snapshotsByEmployee[$slip->employeeId] = $days;

            foreach ($days as $day) {
                if (!is_array($day) || !in_array((string) ($day["status"] ?? ""), self::PAID_STATUSES, true)) {
                    continue;
                }
                $clockIn = trim((string) ($day["clock_in"] ?? ""));
                $clockOut = trim((string) ($day["clock_out"] ?? ""));
                if ($clockIn === "" || $clockOut === "") {
                    $incompleteSnapshots[] = $slip->employeeName . " (" . (string) ($day["date"] ?? "-") . ")";
                }
            }
        }

        if ($totalDaysPresent <= 0) {
            $issues[] = "Belum ada hari kerja berbayar (hadir/terlambat) pada periode ini.";
        }

        if ($incompleteSnapshots !== []) {
            $issues[] = "Slip belum memuat jam kerja lengkap untuk " . count($incompleteSnapshots) . " hari: "
                . $this->summarizeItems($incompleteSnapshots)
                . ". Generate ulang periode setelah semua clock out tercatat.";
        }

        $incomplete = $this->attendances->findIncompletePaidForEmployeesInRange(
            $employeeIds,
            $period->startDate,
            $period->endDate
        );
        if ($incomplete !== []) {
            $items = array_map(
                static fn ($attendance) => ($attendance->employeeName ?? "Karyawan") . " (" . $attendance->attendanceDate . ")",
                $incomplete
            );
            $issues[] = "Masih ada " . count($incomplete) . " absensi hadir/terlambat yang belum lengkap clock in/clock out: "
                . $this->summarizeItems($items) . ".";
        }

        $paidByEmployee = [];
        foreach ($this->attendances->findPaidForEmployeesInRange($employeeIds, $period->startDate, $period->endDate) as $attendance) {
            $paidByEmployee[$attendance->employeeId][$attendance->attendanceDate] = $attendance;
        }

        $staleItems = [];
        foreach ($slips as $slip) {
            $snapshotPaid = [];
            $snapshotComplete = [];
            foreach ($snapshotsByEmployee[$slip->employeeId] ?? [] as $day) {
                if (!is_array($day) || !in_array((string) ($day["status"] ?? ""), self::PAID_STATUSES, true)) {
                    continue;
                }
                $date = (string) ($day["date"] ?? "");
                if ($date === "") {
                    continue;
                }
                $snapshotPaid[$date] = $day;
                $snapIn = trim((string) ($day["clock_in"] ?? ""));
                $snapOut = trim((string) ($day["clock_out"] ?? ""));
                if ($snapIn !== "" && $snapOut !== "") {
                    $snapshotComplete[$date] = $day;
                }
            }

            $livePaid = $paidByEmployee[$slip->employeeId] ?? [];
            foreach ($snapshotPaid as $date => $day) {
                if (!isset($livePaid[$date])) {
                    $staleItems[] = $slip->employeeName . " (" . $date . ")";
                    continue;
                }
                $live = $livePaid[$date];
                $liveIn = trim((string) ($live->clockInAt ?? ""));
                $liveOut = trim((string) ($live->clockOutAt ?? ""));
                if ($liveIn === "" || $liveOut === "" || !isset($snapshotComplete[$date])) {
                    continue;
                }
                $snap = $snapshotComplete[$date];
                if (
                    trim((string) ($snap["clock_in"] ?? "")) !== $liveIn
                    || trim((string) ($snap["clock_out"] ?? "")) !== $liveOut
                    || (string) ($snap["status"] ?? "") !== $live->status
                ) {
                    $staleItems[] = $slip->employeeName . " (" . $date . ")";
                }
            }

            foreach ($livePaid as $date => $live) {
                if (isset($snapshotPaid[$date])) {
                    continue;
                }
                $liveIn = trim((string) ($live->clockInAt ?? ""));
                $liveOut = trim((string) ($live->clockOutAt ?? ""));
                if ($liveIn !== "" && $liveOut !== "") {
                    $staleItems[] = $slip->employeeName . " (" . $date . ")";
                }
            }
        }

        if ($staleItems !== []) {
            $staleItems = array_values(array_unique($staleItems));
            $issues[] = "Data absensi terbaru berbeda dari slip draft untuk " . count($staleItems) . " hari: "
                . $this->summarizeItems($staleItems)
                . ". Generate ulang periode draft sebelum finalisasi.";
        }

        return $issues;
    }

    public function setStatus(int $periodId, string $status): void
    {
        $period = $this->periods->findById($periodId);
        if ($period === null) {
            throw new ValidationException("Periode penggajian tidak ditemukan");
        }
        if (!in_array($status, ["draft", "final"], true)) {
            throw new ValidationException("Status periode tidak valid");
        }
        if ($status === "final" && $period->status === "final") {
            throw new ValidationException("Periode penggajian sudah final");
        }
        if ($status === "final") {
            $issues = $this->finalizeIssues($period);
            if ($issues !== []) {
                throw new ValidationException("Tidak dapat finalkan periode penggajian: " . implode(" ", $issues));
            }
        }
        $this->periods->updateStatus($periodId, $status);
    }

    public function deletePeriod(int $periodId): void
    {
        $period = $this->periods->findById($periodId);
        if ($period === null) {
            throw new ValidationException("Periode penggajian tidak ditemukan");
        }
        if ($period->status !== "draft") {
            throw new ValidationException("Hanya periode penggajian berstatus draft yang dapat dihapus");
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT status FROM payroll_periods WHERE id = ? FOR UPDATE");
            $stmt->execute([$periodId]);
            $currentStatus = $stmt->fetchColumn();
            if ($currentStatus === false) {
                throw new ValidationException("Periode penggajian tidak ditemukan");
            }
            if ((string) $currentStatus !== "draft") {
                throw new ValidationException("Hanya periode penggajian berstatus draft yang dapat dihapus");
            }

            $this->slips->deleteByPeriod($periodId);
            $this->periods->deleteById($periodId);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @param string[] $items */
    private function summarizeItems(array $items, int $limit = 3): string
    {
        $preview = implode(", ", array_slice($items, 0, $limit));
        $remaining = count($items) - $limit;

        return $remaining > 0 ? $preview . ", dan " . $remaining . " lainnya" : $preview;
    }

    public function generate(string $startDate, string $endDate, int $actorId): PayrollPeriod
    {
        $startDate = trim($startDate);
        $endDate = trim($endDate);
        if (!EmployeeService::isValidDate($startDate) || !EmployeeService::isValidDate($endDate)) {
            throw new ValidationException("Tanggal periode tidak valid (YYYY-MM-DD)");
        }
        if ($endDate < $startDate) {
            throw new ValidationException("Tanggal akhir periode harus sama atau setelah tanggal mulai");
        }

        $existing = $this->periods->findByDates($startDate, $endDate);
        if ($existing !== null && $existing->status === "final") {
            throw new ValidationException("Periode penggajian sudah final dan tidak dapat di-generate ulang");
        }

        $rate = $this->settings->overtimeRatePerHour();
        $harianEmployees = $this->employees->findActiveByCategory("harian");

        $this->pdo->beginTransaction();
        try {
            if ($existing === null) {
                $period = $this->periods->create($startDate, $endDate, $actorId);
            } else {
                $this->periods->touchGenerated($existing->id, $actorId);
                $period = $this->periods->findById($existing->id);
            }

            $this->slips->deleteByPeriod($period->id);

            foreach ($harianEmployees as $employee) {
                $this->generateSlip($period, $employee, $rate);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $this->periods->findById($period->id);
    }

    private function generateSlip(
        PayrollPeriod $period,
        \Programmerkeren\AbsensiOnline\Domain\Employee $employee,
        float $overtimeRate
    ): void {
        $attendanceRows = $this->attendances->findByEmployeeRange($employee->id, $period->startDate, $period->endDate);
        usort($attendanceRows, static fn ($a, $b) => strcmp($a->attendanceDate, $b->attendanceDate));

        $daysPresent = 0;
        $baseTotal = 0.0;
        $lastWage = null;
        $dayDetails = [];

        foreach ($attendanceRows as $attendance) {
            if (!in_array($attendance->status, self::PAID_STATUSES, true)) {
                continue;
            }

            $wageRow = $this->wages->findEffectiveForEmployee($employee->id, $attendance->attendanceDate);
            $wageAmount = $wageRow !== null ? $wageRow->amount : 0.0;

            $daysPresent++;
            $baseTotal += $wageAmount;
            $lastWage = $wageAmount;

            $dayDetails[] = [
                "date" => $attendance->attendanceDate,
                "status" => $attendance->status,
                "wage" => $wageAmount,
                "clock_in" => $attendance->clockInAt,
                "clock_out" => $attendance->clockOutAt,
            ];
        }

        $overtimeRows = $this->overtimes->findApprovedInRange($employee->id, $period->startDate, $period->endDate);
        $overtimeMinutes = 0;
        foreach ($overtimeRows as $row) {
            $overtimeMinutes += (int) $row["duration_minutes"];
        }

        $overtimeTotal = round(((float) $overtimeMinutes) / 60.0 * $overtimeRate, 2);
        $deduction = 0.0;
        $baseTotal = round($baseTotal, 2);
        $takeHomePay = round($baseTotal + $overtimeTotal - $deduction, 2);

        $details = [
            "days" => $dayDetails,
            "overtimes" => array_map(static fn (array $row) => [
                "date" => $row["overtime_date"],
                "start_time" => substr((string) $row["start_time"], 0, 5),
                "end_time" => substr((string) $row["end_time"], 0, 5),
                "duration_minutes" => (int) $row["duration_minutes"],
                "description" => $row["description"],
            ], $overtimeRows),
            "overtime_rate_per_hour" => $overtimeRate,
        ];

        $this->slips->create([
            "period_id" => $period->id,
            "employee_id" => $employee->id,
            "employee_name" => $employee->name,
            "employee_code" => $employee->nip,
            "category" => $employee->category,
            "daily_wage" => $lastWage ?? 0.0,
            "days_present" => $daysPresent,
            "base_total" => $baseTotal,
            "overtime_minutes" => $overtimeMinutes,
            "overtime_total" => $overtimeTotal,
            "deduction" => $deduction,
            "take_home_pay" => $takeHomePay,
            "details" => json_encode($details, JSON_UNESCAPED_UNICODE),
        ]);
    }
}
