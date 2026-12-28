<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use DateTimeImmutable;
use Programmerkeren\AbsensiOnline\App\Csrf;
use Programmerkeren\AbsensiOnline\App\Router;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Controller\PayrollController;
use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Domain\PayrollPeriod;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Middleware\MustLogin;
use Programmerkeren\AbsensiOnline\Middleware\MustPermission;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\PayrollService;
use Programmerkeren\AbsensiOnline\Service\SessionService;
use Programmerkeren\AbsensiOnline\Service\WageService;

final class PayrollDeleteDraftTest extends TestCase
{
    private const LAT = -6.2088;
    private const LNG = 106.8456;

    private PayrollService $service;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Router::get("/payroll", [PayrollController::class, "index"], [MustLogin::class, [MustPermission::class, "payroll.generate"]]);
        Router::get("/payroll/(\d+)", [PayrollController::class, "show"], [MustLogin::class, [MustPermission::class, "payroll.generate"]]);
        Router::post("/payroll/(\d+)/delete", [PayrollController::class, "delete"], [MustLogin::class, [MustPermission::class, "payroll.generate"]]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PayrollService(self::$pdo);
    }

    private function makeHarian(string $name, string $nip): Employee
    {
        return $this->createEmployee([
            "name" => $name,
            "nip" => $nip,
            "category" => "harian",
            "is_active" => true,
        ]);
    }

    private function createGlobalWage(): void
    {
        if ((int) self::$pdo->query("SELECT COUNT(*) FROM daily_wages WHERE employee_id IS NULL")->fetchColumn() > 0) {
            return;
        }
        (new WageService(self::$pdo))->create([
            "employee_id" => "",
            "amount" => "100000",
            "effective_from" => "2026-01-01",
            "effective_to" => "",
            "is_active" => true,
        ], $this->adminId());
    }

    /** @param Employee[] $employees */
    private function clockInAll(array $employees, string $date): void
    {
        $attendance = new AttendanceService(self::$pdo);
        foreach ($employees as $employee) {
            $attendance->clockIn($employee->id, self::LAT, self::LNG, $this->photoDataUrl(), $date . " 07:50:00");
        }
    }

    /** @param Employee[] $employees */
    private function clockOutAll(array $employees, string $date): void
    {
        $attendance = new AttendanceService(self::$pdo);
        foreach ($employees as $employee) {
            $attendance->clockOut($employee->id, self::LAT, self::LNG, $this->photoDataUrl(), $date . " 17:00:00");
        }
    }

    /**
     * @param Employee[] $employees
     * @return array{period: PayrollPeriod, date: string}
     */
    private function createPeriod(array $employees, string $date, bool $finalize = false): array
    {
        $this->createGlobalWage();
        $this->clockInAll($employees, $date);
        if ($finalize) {
            $this->clockOutAll($employees, $date);
        }
        $period = $this->service->generate($date, $date, $this->adminId());
        if ($finalize) {
            $this->service->setStatus($period->id, "final");
            $period = $this->service->findPeriod($period->id);
        }
        $this->assertNotNull($period);

        return ["period" => $period, "date" => $date];
    }

    private function loginAs(User $user): void
    {
        (new SessionService(self::$pdo))->create($user->id);
    }

    private function dispatchRequest(string $path, string $method): string
    {
        View::resetJson();
        ob_start();
        try {
            Router::dispatch($path, $method);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    public function testDeleteDraftPeriodRemovesPeriodAndAllSlipsAndAllowsRegenerate(): void
    {
        $empA = $this->makeHarian("Karyawan A", "DEL-A");
        $empB = $this->makeHarian("Karyawan B", "DEL-B");
        $date = $this->futureDate(1);
        $created = $this->createPeriod([$empA, $empB], $date);
        $period = $created["period"];
        $this->assertCount(2, $this->service->slipsForPeriod($period->id));

        $this->service->deletePeriod($period->id);

        $this->assertNull($this->service->findPeriod($period->id));
        $this->assertSame([], $this->service->slipsForPeriod($period->id));
        $this->assertSame(0, (int) self::$pdo->query("SELECT COUNT(*) FROM daily_payslips WHERE period_id = " . $period->id)->fetchColumn());
        $this->assertSame(2, (int) self::$pdo->query("SELECT COUNT(*) FROM attendances")->fetchColumn());
        $this->assertSame(2, (int) self::$pdo->query("SELECT COUNT(*) FROM employees")->fetchColumn());

        $regenerated = $this->service->generate($date, $date, $this->adminId());
        $this->assertNotSame($period->id, $regenerated->id);
        $this->assertCount(2, $this->service->slipsForPeriod($regenerated->id));
    }

    public function testDeleteFinalPeriodIsRejectedAndDataRemains(): void
    {
        $emp = $this->makeHarian("Karyawan Final", "DEL-F");
        $date = $this->futureDate(1);
        $period = $this->createPeriod([$emp], $date, true)["period"];
        $this->assertSame("final", $period->status);

        try {
            $this->service->deletePeriod($period->id);
            $this->fail("Periode final seharusnya tidak dapat dihapus");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("draft", strtolower($exception->getMessage()));
        }

        $reloaded = $this->service->findPeriod($period->id);
        $this->assertNotNull($reloaded);
        $this->assertSame("final", $reloaded->status);
        $this->assertCount(1, $this->service->slipsForPeriod($period->id));
    }

    public function testDeleteMissingPeriodThrows(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("tidak ditemukan");
        $this->service->deletePeriod(999999);
    }

    public function testDeleteOnlyRemovesTargetDraftPeriod(): void
    {
        $emp = $this->makeHarian("Karyawan Target", "DEL-T");
        $this->createGlobalWage();
        $dateA = $this->futureDate(1);
        $dateB = (new DateTimeImmutable($dateA))->modify("+1 day")->format("Y-m-d");

        $this->clockInAll([$emp], $dateA);
        $this->clockInAll([$emp], $dateB);
        $periodA = $this->service->generate($dateA, $dateA, $this->adminId());
        $periodB = $this->service->generate($dateB, $dateB, $this->adminId());

        $this->service->deletePeriod($periodA->id);

        $this->assertNull($this->service->findPeriod($periodA->id));
        $this->assertNotNull($this->service->findPeriod($periodB->id));
        $this->assertCount(1, $this->service->slipsForPeriod($periodB->id));
    }

    public function testDeleteRouteForAdminRemovesDraftAndRedirects(): void
    {
        $emp = $this->makeHarian("Karyawan Route", "DEL-R");
        $period = $this->createPeriod([$emp], $this->futureDate(1))["period"];

        $this->loginAs($this->adminUser());
        $_POST["_csrf"] = Csrf::token();
        $output = $this->dispatchRequest("/payroll/" . $period->id . "/delete", "POST");

        $this->assertSame("", $output);
        $this->assertSame("/payroll", View::$lastRedirect);
        $this->assertNull($this->service->findPeriod($period->id));
        $this->assertSame(0, (int) self::$pdo->query("SELECT COUNT(*) FROM daily_payslips WHERE period_id = " . $period->id)->fetchColumn());
    }

    public function testDeleteRouteWithoutCsrfTokenReturns419AndKeepsDraft(): void
    {
        $emp = $this->makeHarian("Karyawan Csrf", "DEL-C");
        $period = $this->createPeriod([$emp], $this->futureDate(1))["period"];

        $this->loginAs($this->adminUser());
        $_POST = [];
        $output = $this->dispatchRequest("/payroll/" . $period->id . "/delete", "POST");

        $this->assertStringContainsString("419", $output);
        $this->assertNotNull($this->service->findPeriod($period->id));
        $this->assertCount(1, $this->service->slipsForPeriod($period->id));
    }

    public function testDeleteRouteOnFinalPeriodShowsErrorAndKeepsFinalPeriod(): void
    {
        $emp = $this->makeHarian("Karyawan Tetap Final", "DEL-FF");
        $period = $this->createPeriod([$emp], $this->futureDate(1), true)["period"];

        $this->loginAs($this->adminUser());
        $_POST["_csrf"] = Csrf::token();
        $this->dispatchRequest("/payroll/" . $period->id . "/delete", "POST");

        $this->assertSame("/payroll", View::$lastRedirect);
        $this->assertNotNull($this->service->findPeriod($period->id));
        $this->assertSame(1, (int) self::$pdo->query("SELECT COUNT(*) FROM daily_payslips WHERE period_id = " . $period->id)->fetchColumn());
        $flash = json_decode((string) ($_COOKIE[FLASH_COOKIE] ?? ""), true);
        $this->assertIsArray($flash);
        $this->assertSame("danger", $flash["type"] ?? null);
        $this->assertStringContainsString("draft", strtolower((string) ($flash["message"] ?? "")));
    }

    public function testDeleteRouteForbiddenForUserWithoutPayrollGenerate(): void
    {
        $emp = $this->makeHarian("Karyawan User", "DEL-U");
        $user = $this->createUser("hapus.draft.user@local.test", "user", true, "User Biasa");
        $period = $this->createPeriod([$emp], $this->futureDate(1))["period"];

        $this->loginAs($user);
        $_POST["_csrf"] = Csrf::token();
        $output = $this->dispatchRequest("/payroll/" . $period->id . "/delete", "POST");

        $this->assertStringContainsString("403", $output);
        $this->assertStringContainsString("tidak memiliki izin", $output);
    }

    public function testDeleteRouteUnauthenticatedRedirectsToLogin(): void
    {
        $emp = $this->makeHarian("Karyawan Unauth", "DEL-NA");
        $period = $this->createPeriod([$emp], $this->futureDate(1))["period"];

        $output = $this->dispatchRequest("/payroll/" . $period->id . "/delete", "POST");

        $this->assertStringContainsString("419", $output);
        $this->assertSame("/login", View::$lastRedirect);
        $this->assertNotNull($this->service->findPeriod($period->id));
    }

    public function testPayrollPagesShowDeleteButtonOnlyForDraftPeriods(): void
    {
        $emp = $this->makeHarian("Karyawan View", "DEL-V");
        $draft = $this->createPeriod([$emp], $this->futureDate(1))["period"];
        $finalDate = $this->futureDate(3);
        $final = $this->createPeriod([$emp], $finalDate, true)["period"];

        $this->loginAs($this->adminUser());
        $index = $this->dispatchRequest("/payroll", "GET");
        $this->assertStringContainsString('action="/payroll/' . $draft->id . '/delete"', $index);
        $this->assertStringNotContainsString('action="/payroll/' . $final->id . '/delete"', $index);
        $this->assertDoesNotMatchRegularExpression('#<a\b[^>]*>(?:(?!</a>).)*<form\b#s', $index);

        $draftShow = $this->dispatchRequest("/payroll/" . $draft->id, "GET");
        $this->assertStringContainsString('action="/payroll/' . $draft->id . '/delete"', $draftShow);
        $this->assertStringContainsString("Hapus", $draftShow);

        $finalShow = $this->dispatchRequest("/payroll/" . $final->id, "GET");
        $this->assertStringNotContainsString('/delete"', $finalShow);
        $this->assertStringNotContainsString("Hapus", $finalShow);
    }
}
