<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\App\Router;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Controller\HomeController;
use Programmerkeren\AbsensiOnline\Controller\LeaveController;
use Programmerkeren\AbsensiOnline\Controller\OvertimeController;
use Programmerkeren\AbsensiOnline\Controller\PayrollController;
use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Domain\LeaveRequest;
use Programmerkeren\AbsensiOnline\Domain\OvertimeRequest;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Middleware\MustLogin;
use Programmerkeren\AbsensiOnline\Middleware\MustPermission;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\LeaveService;
use Programmerkeren\AbsensiOnline\Service\OvertimeService;
use Programmerkeren\AbsensiOnline\Service\PayrollService;
use Programmerkeren\AbsensiOnline\Service\PermissionService;
use Programmerkeren\AbsensiOnline\Service\SessionService;
use Programmerkeren\AbsensiOnline\Service\WageService;

final class DashboardNotificationTest extends TestCase
{
    private const LAT = -6.2088;
    private const LNG = 106.8456;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Router::get("/", [HomeController::class, "index"], [MustLogin::class, [MustPermission::class, "dashboard.view"]]);
        Router::get("/leaves", [LeaveController::class, "index"], [MustLogin::class, [MustPermission::class, "leave.view"]]);
        Router::get("/overtimes", [OvertimeController::class, "index"], [MustLogin::class, [MustPermission::class, "overtime.view"]]);
        Router::get("/payslips", [PayrollController::class, "slips"], [MustLogin::class, [MustPermission::class, "payroll.view"]]);
    }

    private function loginAs(User $user): void
    {
        (new SessionService(self::$pdo))->create($user->id);
    }

    private function visit(string $path): string
    {
        View::resetJson();
        ob_start();
        try {
            Router::dispatch($path, "GET");
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    private function tileHtml(string $html, string $href): string
    {
        $pattern = '#<a class="menu-tile" href="' . preg_quote($href, "#") . '">(.*?)</a>#s';
        if (preg_match($pattern, $html, $matches) !== 1) {
            return "";
        }

        return $matches[1];
    }

    private function tileBadge(string $html, string $href): ?string
    {
        $tile = $this->tileHtml($html, $href);
        if (preg_match('#nav-count-badge">([^<]+)<#', $tile, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    private function employeeWithUser(string $email, string $name, string $nip): array
    {
        $user = $this->createUser($email, "user", true, $name);
        $employee = $this->createEmployee([
            "name" => $name . " Karyawan",
            "nip" => $nip,
            "user_id" => (string) $user->id,
            "category" => "harian",
            "is_active" => true,
        ]);

        return [$user, $employee];
    }

    private function makeLeave(Employee $employee, int $daysAhead): LeaveRequest
    {
        $date = $this->futureDate($daysAhead);

        return (new LeaveService(self::$pdo))->create($employee->id, "cuti", $date, $date, "Keperluan keluarga");
    }

    private function makeOvertime(Employee $employee, int $daysAhead): OvertimeRequest
    {
        return (new OvertimeService(self::$pdo))->create(
            $employee->id,
            $this->futureDate($daysAhead),
            "17:00",
            "19:00",
            "Penyelesaian laporan"
        );
    }

    private function createFinalSlips(array $employees, string $date): \Programmerkeren\AbsensiOnline\Domain\PayrollPeriod
    {
        (new WageService(self::$pdo))->create([
            "employee_id" => "",
            "amount" => "100000",
            "effective_from" => "2026-01-01",
            "effective_to" => "",
            "is_active" => true,
        ], $this->adminId());

        $attendance = new AttendanceService(self::$pdo);
        foreach ($employees as $employee) {
            $attendance->clockIn($employee->id, self::LAT, self::LNG, $this->photoDataUrl(), $date . " 07:50:00");
        }

        $payroll = new PayrollService(self::$pdo);
        $payroll->generate($date, $date, $this->adminId());

        foreach ($employees as $employee) {
            $attendance->clockOut($employee->id, self::LAT, self::LNG, $this->photoDataUrl(), $date . " 17:00:00");
        }
        $period = $payroll->generate($date, $date, $this->adminId());
        $payroll->setStatus($period->id, "final");

        return $payroll->findPeriod($period->id);
    }

    public function testAdminDashboardShowsPendingLeaveAndOvertimeCounts(): void
    {
        [, $employee] = $this->employeeWithUser("admin.badge.emp@local.test", "Staf Pending", "BDG-A1");
        $leave1 = $this->makeLeave($employee, 1);
        $leave2 = $this->makeLeave($employee, 2);
        $overtime = $this->makeOvertime($employee, 3);

        $admin = $this->adminUser();
        $this->loginAs($admin);

        $html = $this->visit("/");
        $this->assertSame("2", $this->tileBadge($html, "/leaves"));
        $this->assertSame("1", $this->tileBadge($html, "/overtimes"));
        $this->assertNotNull($this->tileHtml($html, "/payslips"));
        $this->assertNull($this->tileBadge($html, "/payslips"));

        $this->visit("/leaves");
        $this->assertSame("2", $this->tileBadge($this->visit("/"), "/leaves"));

        $leaveService = new LeaveService(self::$pdo);
        $leaveService->approve($leave1->id, $admin->id);
        $this->assertSame("1", $this->tileBadge($this->visit("/"), "/leaves"));

        $leaveService->reject($leave2->id, $admin->id);
        (new OvertimeService(self::$pdo))->reject($overtime->id, $admin->id);
        $after = $this->visit("/");
        $this->assertNull($this->tileBadge($after, "/leaves"));
        $this->assertNull($this->tileBadge($after, "/overtimes"));
    }

    public function testEmployeeDashboardShowsUnreadReviewedResultsAndClearsOnOpeningList(): void
    {
        [$user, $employee] = $this->employeeWithUser("staf.notif@local.test", "Staf Notif", "BDG-E1");
        $leave1 = $this->makeLeave($employee, 1);
        $leave2 = $this->makeLeave($employee, 2);
        $overtime = $this->makeOvertime($employee, 3);
        $admin = $this->adminUser();

        $this->loginAs($user);
        $this->visit("/leaves");
        $this->visit("/overtimes");
        $initial = $this->visit("/");
        $this->assertNull($this->tileBadge($initial, "/leaves"));
        $this->assertNull($this->tileBadge($initial, "/overtimes"));

        (new LeaveService(self::$pdo))->approve($leave1->id, $admin->id);
        (new LeaveService(self::$pdo))->reject($leave2->id, $admin->id);
        (new OvertimeService(self::$pdo))->approve($overtime->id, $admin->id);

        $this->loginAs($user);
        $first = $this->visit("/");
        $this->assertSame("2", $this->tileBadge($first, "/leaves"));
        $this->assertSame("1", $this->tileBadge($first, "/overtimes"));
        $second = $this->visit("/");
        $this->assertSame("2", $this->tileBadge($second, "/leaves"));

        $unreadLeaves = (int) self::$pdo->query(
            "SELECT COUNT(*) FROM leave_requests WHERE employee_id = " . $employee->id . " AND result_seen_at IS NULL"
        )->fetchColumn();
        $this->assertSame(2, $unreadLeaves);

        $_GET = ["status" => "approved"];
        $this->visit("/leaves");
        $_GET = [];
        $afterLeaves = $this->visit("/");
        $this->assertNull($this->tileBadge($afterLeaves, "/leaves"));
        $this->assertSame("1", $this->tileBadge($afterLeaves, "/overtimes"));

        $this->visit("/overtimes");
        $afterOvertimes = $this->visit("/");
        $this->assertNull($this->tileBadge($afterOvertimes, "/overtimes"));

        $newLeave = $this->makeLeave($employee, 5);
        (new LeaveService(self::$pdo))->approve($newLeave->id, $admin->id);
        $this->assertSame("1", $this->tileBadge($this->visit("/"), "/leaves"));
    }

    public function testEmployeeDashboardShowsUnreadFinalSlipsAndClearsOnOpeningPayslips(): void
    {
        [$userA, $employeeA] = $this->employeeWithUser("slip.notif.a@local.test", "Slip Notif A", "BDG-S1");
        [$userB, $employeeB] = $this->employeeWithUser("slip.notif.b@local.test", "Slip Notif B", "BDG-S2");
        $date = $this->futureDate(1);

        (new WageService(self::$pdo))->create([
            "employee_id" => "",
            "amount" => "100000",
            "effective_from" => "2026-01-01",
            "effective_to" => "",
            "is_active" => true,
        ], $this->adminId());
        $attendance = new AttendanceService(self::$pdo);
        foreach ([$employeeA, $employeeB] as $employee) {
            $attendance->clockIn($employee->id, self::LAT, self::LNG, $this->photoDataUrl(), $date . " 07:50:00");
        }
        $payroll = new PayrollService(self::$pdo);
        $period = $payroll->generate($date, $date, $this->adminId());

        $this->loginAs($userA);
        $draftHtml = $this->visit("/");
        $this->assertNotNull($this->tileHtml($draftHtml, "/payslips"));
        $this->assertNull($this->tileBadge($draftHtml, "/payslips"));

        foreach ([$employeeA, $employeeB] as $employee) {
            $attendance->clockOut($employee->id, self::LAT, self::LNG, $this->photoDataUrl(), $date . " 17:00:00");
        }
        $payroll->generate($date, $date, $this->adminId());
        $payroll->setStatus($period->id, "final");

        $this->loginAs($userA);
        $this->assertSame("1", $this->tileBadge($this->visit("/"), "/payslips"));

        $this->loginAs($this->adminUser());
        $this->visit("/payslips");
        $unseenAfterAdmin = (int) self::$pdo->query("SELECT COUNT(*) FROM daily_payslips WHERE seen_at IS NULL")->fetchColumn();
        $this->assertSame(2, $unseenAfterAdmin);
        $this->assertNull($this->tileBadge($this->visit("/"), "/payslips"));

        $this->loginAs($userA);
        $this->assertSame("1", $this->tileBadge($this->visit("/"), "/payslips"));
        $this->visit("/payslips");
        $this->assertNull($this->tileBadge($this->visit("/"), "/payslips"));

        $seen = self::$pdo->query(
            "SELECT employee_id, seen_at FROM daily_payslips ORDER BY employee_id"
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
        $this->assertNotNull($seen[$employeeA->id]);
        $this->assertNull($seen[$employeeB->id]);

        $this->loginAs($userB);
        $this->assertSame("1", $this->tileBadge($this->visit("/"), "/payslips"));
        $this->visit("/payslips");
        $this->assertNull($this->tileBadge($this->visit("/"), "/payslips"));
    }

    public function testBadgeCountCapsAt99Plus(): void
    {
        [, $employee] = $this->employeeWithUser("badge.99@local.test", "Staf 99", "BDG-99");
        $insert = self::$pdo->prepare(
            "INSERT INTO leave_requests (employee_id, type, start_date, end_date, reason, status)
             VALUES (?, 'cuti', ?, ?, 'massal', 'pending')"
        );
        $date = $this->futureDate(1);
        for ($i = 0; $i < 100; $i++) {
            $insert->execute([$employee->id, $date, $date]);
        }

        $this->assertSame(100, (new LeaveService(self::$pdo))->countPending());
        $this->loginAs($this->adminUser());
        $this->assertSame("99+", $this->tileBadge($this->visit("/"), "/leaves"));
    }

    public function testEmployeeBadgesAreScopedToOwnData(): void
    {
        [$userA, $employeeA] = $this->employeeWithUser("scope.a@local.test", "Scope A", "BDG-SC1");
        [$userB, $employeeB] = $this->employeeWithUser("scope.b@local.test", "Scope B", "BDG-SC2");
        $admin = $this->adminUser();
        $leaveA = $this->makeLeave($employeeA, 1);
        $leaveB = $this->makeLeave($employeeB, 2);
        $leaveService = new LeaveService(self::$pdo);
        $leaveService->approve($leaveA->id, $admin->id);
        $leaveService->approve($leaveB->id, $admin->id);

        $this->loginAs($userA);
        $this->assertSame("1", $this->tileBadge($this->visit("/"), "/leaves"));
        $this->visit("/leaves");
        $this->assertNull($this->tileBadge($this->visit("/"), "/leaves"));

        $this->loginAs($userB);
        $this->assertSame("1", $this->tileBadge($this->visit("/"), "/leaves"));
    }

    public function testUnlinkedEmployeeUserSeesTilesWithoutBadges(): void
    {
        $user = $this->createUser("tanpa.tautan@local.test", "user", true, "Tanpa Tautan");
        $this->loginAs($user);
        $html = $this->visit("/");
        $this->assertNotNull($this->tileHtml($html, "/leaves"));
        $this->assertNull($this->tileBadge($html, "/leaves"));
        $this->assertNotNull($this->tileHtml($html, "/overtimes"));
        $this->assertNull($this->tileBadge($html, "/overtimes"));
        $this->assertNotNull($this->tileHtml($html, "/payslips"));
        $this->assertNull($this->tileBadge($html, "/payslips"));
    }

    public function testDashboardHidesPayslipTileWhenPermissionMissing(): void
    {
        [$user, $employee] = $this->employeeWithUser("tanpa.izin.slip@local.test", "Tanpa Izin Slip", "BDG-NV");
        (new PermissionService(self::$pdo))->saveRolePermissions("user", ["dashboard.view", "leave.view"]);
        $leave = $this->makeLeave($employee, 1);
        (new LeaveService(self::$pdo))->approve($leave->id, $this->adminId());

        $this->loginAs($user);
        $html = $this->visit("/");
        $this->assertSame("1", $this->tileBadge($html, "/leaves"));
        $this->assertSame("", $this->tileHtml($html, "/payslips"));
        $this->assertSame("", $this->tileHtml($html, "/overtimes"));
    }

    public function testMigrationBackfillsLegacyRowsOnceAndKeepsNewUnread(): void
    {
        [, $employee] = $this->employeeWithUser("migrasi.notif@local.test", "Migrasi Notif", "BDG-MG");

        $insertLeave = self::$pdo->prepare(
            "INSERT INTO leave_requests (employee_id, type, start_date, end_date, reason, status, reviewed_at)
             VALUES (?, 'cuti', ?, ?, 'legacy', ?, ?)"
        );
        $insertLeave->execute([$employee->id, "2026-10-01", "2026-10-01", "approved", "2026-09-30 10:00:00"]);
        $insertLeave->execute([$employee->id, "2026-10-02", "2026-10-02", "pending", null]);

        $insertOvertime = self::$pdo->prepare(
            "INSERT INTO overtime_requests (employee_id, overtime_date, start_time, end_time, duration_minutes, description, status, reviewed_at)
             VALUES (?, ?, '17:00:00', '18:00:00', 60, 'legacy', ?, ?)"
        );
        $insertOvertime->execute([$employee->id, "2026-10-01", "approved", "2026-09-30 11:00:00"]);
        $insertOvertime->execute([$employee->id, "2026-10-02", "pending", null]);

        self::$pdo->prepare(
            "INSERT INTO payroll_periods (start_date, end_date, status, generated_at) VALUES ('2026-10-01', '2026-10-02', 'final', NOW())"
        )->execute();
        $finalPeriodId = (int) self::$pdo->lastInsertId();
        self::$pdo->prepare(
            "INSERT INTO payroll_periods (start_date, end_date, status, generated_at) VALUES ('2026-10-03', '2026-10-04', 'draft', NOW())"
        )->execute();
        $draftPeriodId = (int) self::$pdo->lastInsertId();

        $insertSlip = self::$pdo->prepare(
            "INSERT INTO daily_payslips (period_id, employee_id, employee_name, category) VALUES (?, ?, 'Legacy', 'harian')"
        );
        $insertSlip->execute([$finalPeriodId, $employee->id]);
        $insertSlip->execute([$draftPeriodId, $employee->id]);

        try {
            self::$pdo->exec("ALTER TABLE leave_requests DROP COLUMN result_seen_at");
            self::$pdo->exec("ALTER TABLE overtime_requests DROP COLUMN result_seen_at");
            self::$pdo->exec("ALTER TABLE daily_payslips DROP COLUMN seen_at");

            migrateSchema(self::$pdo);

            $leaveSeen = self::$pdo->query(
                "SELECT status, result_seen_at FROM leave_requests ORDER BY id"
            )->fetchAll(\PDO::FETCH_ASSOC);
            $this->assertNotNull($leaveSeen[0]["result_seen_at"]);
            $this->assertNull($leaveSeen[1]["result_seen_at"]);

            $overtimeSeen = self::$pdo->query(
                "SELECT status, result_seen_at FROM overtime_requests ORDER BY id"
            )->fetchAll(\PDO::FETCH_ASSOC);
            $this->assertNotNull($overtimeSeen[0]["result_seen_at"]);
            $this->assertNull($overtimeSeen[1]["result_seen_at"]);

            $slipSeen = self::$pdo->query(
                "SELECT period_id, seen_at FROM daily_payslips ORDER BY id"
            )->fetchAll(\PDO::FETCH_ASSOC);
            $this->assertNotNull($slipSeen[0]["seen_at"]);
            $this->assertNull($slipSeen[1]["seen_at"]);

            $this->assertFalse(ensureColumn(self::$pdo, "leave_requests", "result_seen_at", "DATETIME NULL"));
            $this->assertFalse(ensureColumn(self::$pdo, "overtime_requests", "result_seen_at", "DATETIME NULL"));
            $this->assertFalse(ensureColumn(self::$pdo, "daily_payslips", "seen_at", "DATETIME NULL"));

            self::$pdo->exec("UPDATE leave_requests SET result_seen_at = NULL WHERE status = 'approved'");
            migrateSchema(self::$pdo);
            $stillUnread = self::$pdo->query(
                "SELECT result_seen_at FROM leave_requests WHERE status = 'approved'"
            )->fetchColumn();
            $this->assertNull($stillUnread);
        } finally {
            migrateSchema(self::$pdo);
        }
    }
}
