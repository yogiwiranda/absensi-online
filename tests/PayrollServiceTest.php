<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use DateTimeImmutable;
use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\AttendanceRepository;
use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\EmployeeService;
use Programmerkeren\AbsensiOnline\Service\OvertimeService;
use Programmerkeren\AbsensiOnline\Service\PayrollService;
use Programmerkeren\AbsensiOnline\Service\SettingService;
use Programmerkeren\AbsensiOnline\Service\WageService;

final class PayrollServiceTest extends TestCase
{
    private const LAT = -6.2088;
    private const LNG = 106.8456;

    private PayrollService $service;
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PayrollService(self::$pdo);
        $this->adminId = $this->adminId();
    }

    private function makeHarian(string $name, string $nip, bool $active = true): Employee
    {
        $employee = $this->createEmployee([
            "name" => $name,
            "nip" => $nip,
            "category" => "harian",
            "is_active" => $active,
        ]);

        return $employee;
    }

    private function createGlobalWage(string $amount, string $from, string $to = "", bool $active = true): void
    {
        (new WageService(self::$pdo))->create([
            "employee_id" => "",
            "amount" => $amount,
            "effective_from" => $from,
            "effective_to" => $to,
            "is_active" => $active,
        ], $this->adminId);
    }

    private function attend(Employee $employee, string $date, string $time = "07:50:00"): void
    {
        (new AttendanceService(self::$pdo))->clockIn(
            $employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            $date . " " . $time
        );
    }

    private function clockOut(Employee $employee, string $date, string $time = "17:00:00"): void
    {
        (new AttendanceService(self::$pdo))->clockOut(
            $employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            $date . " " . $time
        );
    }

    private function markLeave(Employee $employee, string $date, string $status): void
    {
        (new AttendanceRepository(self::$pdo))->markLeave($employee->id, $date, $status, "test");
    }

    private function shiftDate(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify(($days >= 0 ? "+" : "") . $days . " day")->format("Y-m-d");
    }

    public function testGenerateCountsOnlyPaidStatusesAndHarianActiveEmployees(): void
    {
        $harian = $this->makeHarian("Harian A", "H001");
        $this->makeHarian("Harian Nonaktif", "H002", false);
        $this->createEmployee(["name" => "Tetap A", "nip" => "T001", "category" => "tetap"]);
        $this->createEmployee(["name" => "Kontrak A", "nip" => "K001", "category" => "kontrak"]);

        $d = $this->futureDate(1);
        $this->createGlobalWage("100000", "2026-01-01");
        $this->attend($harian, $d, "07:50:00");
        $this->attend($harian, $this->shiftDate($d, 1), "08:30:00");
        $this->markLeave($harian, $this->shiftDate($d, 2), "cuti");
        $this->markLeave($harian, $this->shiftDate($d, 3), "izin");
        $this->markLeave($harian, $this->shiftDate($d, 4), "sakit");
        $this->markLeave($harian, $this->shiftDate($d, 5), "alpha");

        $period = $this->service->generate($d, $this->shiftDate($d, 6), $this->adminId);
        $slips = $this->service->slipsForPeriod($period->id);

        $this->assertCount(1, $slips);
        $slip = $slips[0];
        $this->assertSame($harian->id, $slip->employeeId);
        $this->assertSame("Harian A", $slip->employeeName);
        $this->assertSame("H001", $slip->employeeCode);
        $this->assertSame("harian", $slip->category);
        $this->assertSame(2, $slip->daysPresent);
        $this->assertSame(100000.0, $slip->dailyWage);
        $this->assertSame(200000.0, $slip->baseTotal);
        $this->assertSame(0, $slip->overtimeMinutes);
        $this->assertSame(0.0, $slip->overtimeTotal);
        $this->assertSame(0.0, $slip->deduction);
        $this->assertSame(200000.0, $slip->takeHomePay);

        $detail = $slip->detailArray();
        $this->assertCount(2, $detail["days"]);
        $this->assertSame(["hadir", "terlambat"], array_column($detail["days"], "status"));
        $this->assertSame("draft", $period->status);
    }

    public function testPersonalWagePriorityInPayroll(): void
    {
        $a = $this->makeHarian("Karyawan A", "A001");
        $b = $this->makeHarian("Karyawan B", "B001");
        $d = $this->futureDate(1);

        $this->createGlobalWage("100000", "2026-01-01");
        (new WageService(self::$pdo))->create([
            "employee_id" => (string) $a->id,
            "amount" => "150000",
            "effective_from" => "2026-01-01",
            "effective_to" => "",
            "is_active" => true,
        ], $this->adminId);

        $this->attend($a, $d);
        $this->attend($b, $d);

        $period = $this->service->generate($d, $d, $this->adminId);
        $slipA = $this->service->slipsForPeriod($period->id, $a->id)[0];
        $slipB = $this->service->slipsForPeriod($period->id, $b->id)[0];

        $this->assertSame(1, $slipA->daysPresent);
        $this->assertSame(150000.0, $slipA->dailyWage);
        $this->assertSame(150000.0, $slipA->baseTotal);
        $this->assertSame(1, $slipB->daysPresent);
        $this->assertSame(100000.0, $slipB->dailyWage);
        $this->assertSame(100000.0, $slipB->baseTotal);
    }

    public function testWageChangeMidPeriodUsesEffectiveWagePerDay(): void
    {
        $employee = $this->makeHarian("Ganti Upah", "G001");
        $d1 = $this->futureDate(1);
        $d2 = $this->futureDate(2);
        $d3 = $this->futureDate(3);

        $this->createGlobalWage("100000", "2026-01-01", $this->shiftDate($d2, -1));
        $this->createGlobalWage("120000", $d2);

        $this->attend($employee, $d1);
        $this->attend($employee, $d2);
        $this->attend($employee, $d3);

        $period = $this->service->generate($d1, $d3, $this->adminId);
        $slip = $this->service->slipsForPeriod($period->id)[0];

        $this->assertSame(3, $slip->daysPresent);
        $this->assertSame(340000.0, $slip->baseTotal);
        $this->assertSame(120000.0, $slip->dailyWage);
        $this->assertSame(340000.0, $slip->takeHomePay);

        $detail = $slip->detailArray();
        $this->assertSame([100000.0, 120000.0, 120000.0], array_map("floatval", array_column($detail["days"], "wage")));
    }

    public function testOvertimeOnlyApprovedCountsAndRateApplied(): void
    {
        $employee = $this->makeHarian("Lembur", "L001");
        $d = $this->futureDate(1);
        $this->createGlobalWage("100000", "2026-01-01");
        (new SettingService(self::$pdo))->set("overtime_rate_per_hour", "60000");
        $this->attend($employee, $d);

        $overtimes = new OvertimeService(self::$pdo);
        $approved = $overtimes->create($employee->id, $this->shiftDate($d, 1), "17:00", "19:30", "Selesaikan laporan");
        $pending = $overtimes->create($employee->id, $this->shiftDate($d, 2), "17:00", "18:00", "Pending");
        $rejected = $overtimes->create($employee->id, $this->shiftDate($d, 3), "17:00", "18:00", "Ditolak");

        $this->assertSame("pending", $approved->status);
        $this->assertSame(150, $approved->durationMinutes);
        $overtimes->approve($approved->id, $this->adminId, "ok");
        $overtimes->reject($rejected->id, $this->adminId, "tidak perlu");

        $period = $this->service->generate($d, $this->shiftDate($d, 5), $this->adminId);
        $slip = $this->service->slipsForPeriod($period->id)[0];

        $this->assertSame(100000.0, $slip->baseTotal);
        $this->assertSame(150, $slip->overtimeMinutes);
        $this->assertSame(150000.0, $slip->overtimeTotal);
        $this->assertSame(250000.0, $slip->takeHomePay);

        $detail = $slip->detailArray();
        $this->assertEquals(60000.0, $detail["overtime_rate_per_hour"]);
        $this->assertCount(1, $detail["overtimes"]);
        $this->assertSame(150, $detail["overtimes"][0]["duration_minutes"]);

        $pendingRow = $overtimes->findById($pending->id);
        $this->assertSame("pending", $pendingRow?->status);
    }

    public function testOvertimeRateZeroProducesZeroOvertimeTotal(): void
    {
        $employee = $this->makeHarian("Lembur Nol", "L002");
        $d = $this->futureDate(1);
        $this->createGlobalWage("100000", "2026-01-01");
        $this->attend($employee, $d);

        $overtimes = new OvertimeService(self::$pdo);
        $overtime = $overtimes->create($employee->id, $d, "17:00", "18:00", "Tanpa tarif");
        $overtimes->approve($overtime->id, $this->adminId);

        $period = $this->service->generate($d, $d, $this->adminId);
        $slip = $this->service->slipsForPeriod($period->id)[0];

        $this->assertSame(60, $slip->overtimeMinutes);
        $this->assertSame(0.0, $slip->overtimeTotal);
        $this->assertSame(100000.0, $slip->takeHomePay);
    }

    public function testRegenerateDraftReplacesSlipsAndReusesPeriod(): void
    {
        $employee = $this->makeHarian("Regenerate", "R001");
        $d = $this->futureDate(1);
        $this->createGlobalWage("100000", "2026-01-01");
        $this->attend($employee, $d);

        $first = $this->service->generate($d, $this->shiftDate($d, 3), $this->adminId);
        $this->assertCount(1, $this->service->slipsForPeriod($first->id));
        $this->assertSame(100000.0, $this->service->slipsForPeriod($first->id)[0]->baseTotal);

        $this->attend($employee, $this->shiftDate($d, 1));
        $second = $this->service->generate($d, $this->shiftDate($d, 3), $this->adminId);

        $this->assertSame($first->id, $second->id);
        $this->assertCount(1, $this->service->periods());
        $slips = $this->service->slipsForPeriod($second->id);
        $this->assertCount(1, $slips);
        $this->assertSame(2, $slips[0]->daysPresent);
        $this->assertSame(200000.0, $slips[0]->baseTotal);
    }

    public function testSlipIsSnapshotUntilRegenerated(): void
    {
        $employee = $this->makeHarian("Snapshot", "S001");
        $d = $this->futureDate(1);
        $d2 = $this->futureDate(2);
        $this->createGlobalWage("100000", "2026-01-01", $d);
        $this->createGlobalWage("200000", $d2);
        $this->attend($employee, $d);

        $period = $this->service->generate($d, $d, $this->adminId);
        $slip = $this->service->slipsForPeriod($period->id)[0];

        $this->attend($employee, $d2);
        (new EmployeeService(self::$pdo))->update($employee->id, [
            "name" => "Nama Diubah",
            "nip" => "S001",
            "category" => "harian",
            "division_id" => (string) $this->defaultDivisionId(),
            "position" => "",
            "phone" => "",
            "join_date" => "2026-01-01",
            "user_id" => "",
            "is_active" => true,
        ]);
        self::$pdo->exec("UPDATE daily_wages SET amount = 250000 WHERE effective_from = '" . $d2 . "'");

        $unchanged = $this->service->findSlip($slip->id);
        $this->assertNotNull($unchanged);
        $this->assertSame("Snapshot", $unchanged->employeeName);
        $this->assertSame(1, $unchanged->daysPresent);
        $this->assertSame(100000.0, $unchanged->baseTotal);
        $this->assertSame(100000.0, $unchanged->takeHomePay);

        $regenerated = $this->service->generate($d, $d2, $this->adminId);
        $updated = $this->service->slipsForPeriod($regenerated->id)[0];
        $this->assertSame("Nama Diubah", $updated->employeeName);
        $this->assertSame(2, $updated->daysPresent);
        $this->assertSame(350000.0, $updated->baseTotal);
        $this->assertSame(250000.0, $updated->dailyWage);
        $this->assertSame(350000.0, $updated->takeHomePay);
    }

    public function testFinalPeriodCannotBeRegeneratedOrFinalizedAgain(): void
    {
        $employee = $this->makeHarian("Final", "F001");
        $d = $this->futureDate(1);
        $this->createGlobalWage("100000", "2026-01-01");
        $this->attend($employee, $d);
        $this->clockOut($employee, $d);

        $period = $this->service->generate($d, $d, $this->adminId);
        $this->service->setStatus($period->id, "final");
        $this->assertSame("final", $this->service->findPeriod($period->id)?->status);

        try {
            $this->service->generate($d, $d, $this->adminId);
            $this->fail("Generate ulang periode final seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/final/i', $exception->getMessage());
        }

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/sudah final/i');
        $this->service->setStatus($period->id, "final");
    }

    public function testGenerateValidationErrors(): void
    {
        $cases = [
            ["start" => "2026-13-01", "end" => "2026-12-31", "expected" => "/tidak valid/i"],
            ["start" => "2026-12-31", "end" => "2026-12-01", "expected" => "/setelah/i"],
        ];

        foreach ($cases as $case) {
            try {
                $this->service->generate($case["start"], $case["end"], $this->adminId);
                $this->fail("Periode tidak valid seharusnya ditolak");
            } catch (ValidationException $exception) {
                $this->assertMatchesRegularExpression($case["expected"], $exception->getMessage());
            }
        }
    }

    public function testSetStatusValidatesPeriodAndStatus(): void
    {
        $employee = $this->makeHarian("Status", "ST001");
        $d = $this->futureDate(1);
        $this->attend($employee, $d);
        $period = $this->service->generate($d, $d, $this->adminId);

        try {
            $this->service->setStatus($period->id, "invalid");
            $this->fail("Status tidak valid seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/status/i', $exception->getMessage());
        }

        try {
            $this->service->setStatus(999999, "final");
            $this->fail("Periode tidak ditemukan seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("tidak ditemukan", $exception->getMessage());
        }

        $this->expectException(ValidationException::class);
        $this->service->setStatus(999999, "draft");
    }

    public function testEmployeeWithoutWageGetsZeroPay(): void
    {
        $employee = $this->makeHarian("Tanpa Upah", "TU001");
        $d = $this->futureDate(1);
        $this->attend($employee, $d);

        $period = $this->service->generate($d, $d, $this->adminId);
        $slip = $this->service->slipsForPeriod($period->id)[0];

        $this->assertSame(1, $slip->daysPresent);
        $this->assertSame(0.0, $slip->dailyWage);
        $this->assertSame(0.0, $slip->baseTotal);
        $this->assertSame(0.0, $slip->takeHomePay);
    }

    public function testFinalizeRejectedWithoutSlips(): void
    {
        $d = $this->futureDate(1);
        $period = $this->service->generate($d, $d, $this->adminId);

        $issues = $this->service->finalizeIssues($period);
        $this->assertCount(1, $issues);
        $this->assertStringContainsString("Belum ada slip", $issues[0]);

        try {
            $this->service->setStatus($period->id, "final");
            $this->fail("Finalisasi tanpa slip seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("Belum ada slip", $exception->getMessage());
        }

        $this->assertSame("draft", $this->service->findPeriod($period->id)?->status);
    }

    public function testFinalizeRejectedWithoutPaidWorkday(): void
    {
        $this->makeHarian("Tanpa Kehadiran", "TK001");
        $d = $this->futureDate(1);
        $period = $this->service->generate($d, $d, $this->adminId);

        $issues = $this->service->finalizeIssues($period);
        $this->assertNotEmpty($issues);
        $this->assertStringContainsString("Belum ada hari kerja berbayar", implode(" ", $issues));

        try {
            $this->service->setStatus($period->id, "final");
            $this->fail("Finalisasi tanpa hari berbayar seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("Belum ada hari kerja berbayar", $exception->getMessage());
        }

        $this->assertSame("draft", $this->service->findPeriod($period->id)?->status);
    }

    public function testFinalizeRejectedWhenPaidAttendanceMissingClockOut(): void
    {
        $employee = $this->makeHarian("Belum Pulang", "BP001");
        $d = $this->futureDate(1);
        $this->createGlobalWage("100000", "2026-01-01");
        $this->attend($employee, $d);

        $period = $this->service->generate($d, $d, $this->adminId);
        $issues = implode(" ", $this->service->finalizeIssues($period));

        $this->assertStringContainsString("Slip belum memuat jam kerja lengkap", $issues);
        $this->assertStringContainsString("Belum Pulang (" . $d . ")", $issues);
        $this->assertStringContainsString("belum lengkap clock in/clock out", $issues);

        try {
            $this->service->setStatus($period->id, "final");
            $this->fail("Finalisasi dengan clock out kosong seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("Tidak dapat finalkan", $exception->getMessage());
        }

        $this->assertSame("draft", $this->service->findPeriod($period->id)?->status);
    }

    public function testFinalizeSucceedsWhenAllPaidDaysCompleteAndLeaveIgnored(): void
    {
        $present = $this->makeHarian("Jam Lengkap", "JL001");
        $leaveOnly = $this->makeHarian("Hanya Cuti", "HC001");
        $d = $this->futureDate(1);
        $d2 = $this->shiftDate($d, 1);
        $this->createGlobalWage("100000", "2026-01-01");
        $this->attend($present, $d, "07:50:00");
        $this->clockOut($present, $d, "17:00:00");
        $this->markLeave($leaveOnly, $d, "cuti");

        $period = $this->service->generate($d, $d2, $this->adminId);

        $this->assertSame([], $this->service->finalizeIssues($period));
        $this->service->setStatus($period->id, "final");
        $this->assertSame("final", $this->service->findPeriod($period->id)?->status);
    }

    public function testFinalizeRequiresRegenerateWhenSlipSnapshotIsStale(): void
    {
        $employee = $this->makeHarian("Snapshot Jam", "SJ001");
        $d = $this->futureDate(1);
        $this->createGlobalWage("100000", "2026-01-01");
        $this->attend($employee, $d);
        $period = $this->service->generate($d, $d, $this->adminId);
        $this->clockOut($employee, $d, "17:00:00");

        $issues = implode(" ", $this->service->finalizeIssues($period));
        $this->assertStringContainsString("Slip belum memuat jam kerja lengkap", $issues);
        $this->assertStringNotContainsString("belum lengkap clock in/clock out", $issues);

        try {
            $this->service->setStatus($period->id, "final");
            $this->fail("Finalisasi dengan snapshot slip belum lengkap seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("Generate ulang periode", $exception->getMessage());
        }
        $this->assertSame("draft", $this->service->findPeriod($period->id)?->status);

        $regenerated = $this->service->generate($d, $d, $this->adminId);
        $this->assertSame($period->id, $regenerated->id);
        $this->assertSame([], $this->service->finalizeIssues($regenerated));
        $this->service->setStatus($regenerated->id, "final");
        $this->assertSame("final", $this->service->findPeriod($period->id)?->status);
    }

    public function testFinalizeRejectedWhenIncompleteAttendanceAddedAfterGenerate(): void
    {
        $employee = $this->makeHarian("Absen Baru", "AB001");
        $d = $this->futureDate(1);
        $d2 = $this->shiftDate($d, 1);
        $this->createGlobalWage("100000", "2026-01-01");
        $this->attend($employee, $d);
        $this->clockOut($employee, $d);
        $period = $this->service->generate($d, $d2, $this->adminId);
        $this->attend($employee, $d2);

        $issues = implode(" ", $this->service->finalizeIssues($period));
        $this->assertStringContainsString("Masih ada 1 absensi", $issues);
        $this->assertStringContainsString("Absen Baru (" . $d2 . ")", $issues);
        $this->assertStringNotContainsString("Slip belum memuat", $issues);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/clock out/i');
        $this->service->setStatus($period->id, "final");
    }

    public function testSlipQueriesAndNumber(): void
    {
        $this->makeHarian("Alpha", "AL001");
        $d = $this->futureDate(1);
        $period = $this->service->generate($d, $d, $this->adminId);
        $slip = $this->service->slipsForPeriod($period->id)[0];

        $this->assertSame(1, count($this->service->allSlips()));
        $this->assertSame(1, count($this->service->allSlips($slip->employeeId)));
        $this->assertSame(0, count($this->service->allSlips(999999)));
        $this->assertSame(1, count($this->service->slipsForEmployee($slip->employeeId)));
        $this->assertSame(0, count($this->service->slipsForEmployee($slip->employeeId, "final")));
        $this->assertSame(1, count($this->service->slipsForEmployee($slip->employeeId, "draft")));
        $this->assertSame("draft", $slip->periodStatus);
        $this->assertSame(1, count($this->service->periods("draft")));
        $this->assertSame(0, count($this->service->periods("final")));
        $this->assertSame("SLIP-" . date("Ym", strtotime($d)) . "-AL001", $slip->slipNumber());
        $this->assertNull($this->service->findSlip(999999));
        $this->assertNull($this->service->findPeriod(999999));
        $this->assertSame($d, $period->startDate);
        $this->assertSame($d, $period->endDate);
        $this->assertSame($this->adminId, $period->generatedBy);

        $employee = (new EmployeeRepository(self::$pdo))->findById($slip->employeeId);
        $this->assertNotNull($employee);
    }
}
