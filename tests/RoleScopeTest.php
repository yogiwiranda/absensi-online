<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\App\Router;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Controller\PayrollController;
use Programmerkeren\AbsensiOnline\Domain\DailyPayslip;
use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Middleware\MustLogin;
use Programmerkeren\AbsensiOnline\Middleware\MustPermission;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\PayrollService;
use Programmerkeren\AbsensiOnline\Service\SessionService;
use Programmerkeren\AbsensiOnline\Service\WageService;

final class RoleScopeTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Router::get("/payslips", [PayrollController::class, "slips"], [MustLogin::class, [MustPermission::class, "payroll.view"]]);
        Router::get("/payslips/(\d+)", [PayrollController::class, "slipShow"], [MustLogin::class, [MustPermission::class, "payroll.view"]]);
        Router::get("/payslips/(\d+)/pdf", [PayrollController::class, "slipPdf"], [MustLogin::class, [MustPermission::class, "payroll.view"]]);
    }

    /**
     * @return array{
     *     userA: User,
     *     userB: User,
     *     empA: Employee,
     *     empB: Employee,
     *     slipA: DailyPayslip,
     *     slipB: DailyPayslip,
     *     periodId: int
     * }
     */
    private function scenario(): array
    {
        $userA = $this->createUser("kariawan.a@local.test", "user", true, "Kariawan A");
        $userB = $this->createUser("kariawan.b@local.test", "user", true, "Kariawan B");

        $empA = $this->createEmployee([
            "name" => "Karyawan A",
            "nip" => "KA001",
            "user_id" => (string) $userA->id,
        ]);
        $empB = $this->createEmployee([
            "name" => "Karyawan B",
            "nip" => "KB001",
            "user_id" => (string) $userB->id,
        ]);

        (new WageService(self::$pdo))->create([
            "employee_id" => "",
            "amount" => "100000",
            "effective_from" => "2026-01-01",
            "effective_to" => "",
            "is_active" => true,
        ], $this->adminId());

        $date = $this->futureDate(1);
        $attendance = new AttendanceService(self::$pdo);
        foreach ([$empA, $empB] as $employee) {
            $attendance->clockIn(
                $employee->id,
                -6.2088,
                106.8456,
                $this->photoDataUrl(),
                $date . " 07:50:00"
            );
            $attendance->clockOut(
                $employee->id,
                -6.2088,
                106.8456,
                $this->photoDataUrl(),
                $date . " 17:00:00"
            );
        }

        $payroll = new PayrollService(self::$pdo);
        $period = $payroll->generate($date, $date, $this->adminId());
        $payroll->setStatus($period->id, "final");
        $slipA = $payroll->slipsForPeriod($period->id, $empA->id)[0];
        $slipB = $payroll->slipsForPeriod($period->id, $empB->id)[0];

        return [
            "userA" => $userA,
            "userB" => $userB,
            "empA" => $empA,
            "empB" => $empB,
            "slipA" => $slipA,
            "slipB" => $slipB,
            "periodId" => $period->id,
        ];
    }

    /**
     * @param Employee[] $employees
     * @return array{periodId: int, slipA: DailyPayslip, slipB: DailyPayslip}
     */
    private function createDraftPeriod(array $employees, string $date): array
    {
        $attendance = new AttendanceService(self::$pdo);
        foreach ($employees as $employee) {
            $attendance->clockIn(
                $employee->id,
                -6.2088,
                106.8456,
                $this->photoDataUrl(),
                $date . " 07:50:00"
            );
        }

        $payroll = new PayrollService(self::$pdo);
        $period = $payroll->generate($date, $date, $this->adminId());

        return [
            "periodId" => $period->id,
            "slipA" => $payroll->slipsForPeriod($period->id, $employees[0]->id)[0],
            "slipB" => $payroll->slipsForPeriod($period->id, $employees[1]->id)[0],
        ];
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

    public function testUserOnlySeesOwnSlipsInList(): void
    {
        $data = $this->scenario();

        $this->loginAs($data["userA"]);
        $htmlA = $this->visit("/payslips");
        $this->assertStringContainsString("Karyawan A", $htmlA);
        $this->assertStringNotContainsString("Karyawan B", $htmlA);

        $this->loginAs($data["userB"]);
        $htmlB = $this->visit("/payslips");
        $this->assertStringContainsString("Karyawan B", $htmlB);
        $this->assertStringNotContainsString("Karyawan A", $htmlB);
    }

    public function testUserCanViewOwnSlipDetailButGets403ForOthers(): void
    {
        $data = $this->scenario();
        $this->loginAs($data["userA"]);

        $own = $this->visit("/payslips/" . $data["slipA"]->id);
        $this->assertStringNotContainsString("tidak berhak", $own);
        $this->assertStringContainsString("Karyawan A", $own);

        $other = $this->visit("/payslips/" . $data["slipB"]->id);
        $this->assertStringContainsString("403", $other);
        $this->assertStringContainsString("tidak berhak", $other);
        $this->assertStringNotContainsString("Karyawan B", $other);
    }

    public function testUserCannotPrintOthersPayslipPdf(): void
    {
        $data = $this->scenario();
        $this->loginAs($data["userA"]);

        $otherPdf = $this->visit("/payslips/" . $data["slipB"]->id . "/pdf");
        $this->assertStringContainsString("403", $otherPdf);
        $this->assertStringContainsString("tidak berhak", $otherPdf);
        $this->assertStringNotContainsString("%PDF-", $otherPdf);
    }

    public function testUserWithoutLinkedEmployeeSeesNoSlipsAndOwnershipDenied(): void
    {
        $data = $this->scenario();
        $unlinked = $this->createUser("tanpa.karyawan@local.test", "user", true, "Tanpa Karyawan");
        $this->loginAs($unlinked);

        $list = $this->visit("/payslips");
        $this->assertStringContainsString("Belum ada slip", $list);
        $this->assertStringNotContainsString("Karyawan A", $list);
        $this->assertStringNotContainsString("Karyawan B", $list);

        $detail = $this->visit("/payslips/" . $data["slipA"]->id);
        $this->assertStringContainsString("403", $detail);
        $this->assertStringContainsString("tidak berhak", $detail);
    }

    public function testAdminWithPermissionCanSeeAllSlipsAndOpenAnyDetail(): void
    {
        $data = $this->scenario();
        $this->loginAs($this->adminUser());

        $list = $this->visit("/payslips");
        $this->assertStringContainsString("Karyawan A", $list);
        $this->assertStringContainsString("Karyawan B", $list);

        $detailA = $this->visit("/payslips/" . $data["slipA"]->id);
        $this->assertStringNotContainsString("tidak berhak", $detailA);
        $this->assertStringContainsString("Karyawan A", $detailA);

        $detailB = $this->visit("/payslips/" . $data["slipB"]->id);
        $this->assertStringNotContainsString("tidak berhak", $detailB);
        $this->assertStringContainsString("Karyawan B", $detailB);
    }

    public function testUserOnlySeesFinalSlipsInList(): void
    {
        $data = $this->scenario();
        $draft = $this->createDraftPeriod([$data["empA"], $data["empB"]], $this->futureDate(60));
        $this->assertNotSame($data["slipA"]->slipNumber(), $draft["slipA"]->slipNumber());

        $this->loginAs($data["userA"]);
        $html = $this->visit("/payslips");
        $this->assertStringContainsString($data["slipA"]->slipNumber(), $html);
        $this->assertStringNotContainsString($draft["slipA"]->slipNumber(), $html);
        $this->assertStringNotContainsString("Karyawan B", $html);
    }

    public function testUserCannotOpenOrPrintOwnDraftSlipUntilFinalized(): void
    {
        $data = $this->scenario();
        $draftDate = $this->futureDate(60);
        $draft = $this->createDraftPeriod([$data["empA"], $data["empB"]], $draftDate);
        $this->loginAs($data["userA"]);

        $detail = $this->visit("/payslips/" . $draft["slipA"]->id);
        $this->assertStringContainsString("403", $detail);
        $this->assertStringContainsString("masih draft", $detail);
        $this->assertStringNotContainsString($draft["slipA"]->slipNumber(), $detail);

        $pdf = $this->visit("/payslips/" . $draft["slipA"]->id . "/pdf");
        $this->assertStringContainsString("403", $pdf);
        $this->assertStringContainsString("masih draft", $pdf);
        $this->assertStringNotContainsString("%PDF-", $pdf);

        $other = $this->visit("/payslips/" . $draft["slipB"]->id);
        $this->assertStringContainsString("tidak berhak", $other);

        $attendance = new AttendanceService(self::$pdo);
        $payroll = new PayrollService(self::$pdo);
        foreach ([$data["empA"], $data["empB"]] as $employee) {
            $attendance->clockOut(
                $employee->id,
                -6.2088,
                106.8456,
                $this->photoDataUrl(),
                $draftDate . " 17:00:00"
            );
        }
        $regenerated = $payroll->generate($draftDate, $draftDate, $this->adminId());
        $payroll->setStatus($regenerated->id, "final");
        $finalSlipA = $payroll->slipsForPeriod($regenerated->id, $data["empA"]->id)[0];

        $detailAfter = $this->visit("/payslips/" . $finalSlipA->id);
        $this->assertStringNotContainsString("403", $detailAfter);
        $this->assertStringContainsString($finalSlipA->slipNumber(), $detailAfter);

        $pdfAfter = $this->visit("/payslips/" . $finalSlipA->id . "/pdf");
        $this->assertStringNotContainsString("403", $pdfAfter);
        $this->assertStringNotContainsString("masih draft", $pdfAfter);
    }

    public function testAdminCanSeeAndOpenDraftSlip(): void
    {
        $data = $this->scenario();
        $draft = $this->createDraftPeriod([$data["empA"], $data["empB"]], $this->futureDate(60));
        $this->loginAs($this->adminUser());

        $list = $this->visit("/payslips");
        $this->assertStringContainsString($draft["slipA"]->slipNumber(), $list);

        $detail = $this->visit("/payslips/" . $draft["slipA"]->id);
        $this->assertStringNotContainsString("403", $detail);
        $this->assertStringContainsString($draft["slipA"]->slipNumber(), $detail);

        $pdf = $this->visit("/payslips/" . $draft["slipA"]->id . "/pdf");
        $this->assertStringNotContainsString("403", $pdf);
        $this->assertStringNotContainsString("masih draft", $pdf);
    }

    public function testMissingSlipReturns404EvenForUser(): void
    {
        $data = $this->scenario();
        $this->loginAs($data["userA"]);

        $html = $this->visit("/payslips/999999");
        $this->assertStringContainsString("404", $html);
        $this->assertStringNotContainsString("tidak berhak", $html);
    }

    public function testPermissionsAreScopedPerRole(): void
    {
        $data = $this->scenario();
        $permissions = new \Programmerkeren\AbsensiOnline\Service\PermissionService(self::$pdo);

        $this->assertTrue($permissions->userHas($data["userA"], "payslip.view.own"));
        $this->assertTrue($permissions->userHas($data["userA"], "payroll.view"));
        $this->assertFalse($permissions->userHas($data["userA"], "payroll.generate"));
        $this->assertFalse($permissions->userHas($data["userA"], "payroll.print"));
        $this->assertTrue($permissions->userHas($this->adminUser(), "payroll.print"));
        $this->assertTrue($permissions->userHas($this->adminUser(), "payroll.generate"));
        $this->assertTrue($permissions->userHas($this->adminUser(), "payroll.view"));
    }
}
