<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Controller\Api\PayrollController as ApiPayrollController;
use Programmerkeren\AbsensiOnline\Domain\DailyPayslip;
use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Domain\PayrollPeriod;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Middleware\ApiAuth;
use Programmerkeren\AbsensiOnline\Service\ApiClientService;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\PayrollService;
use Programmerkeren\AbsensiOnline\Service\WageService;

final class ApiPayrollScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        View::resetJson();
        ApiAuth::reset();
    }

    protected function tearDown(): void
    {
        ApiAuth::reset();
        unset($_SERVER["HTTP_X_API_KEY"]);
        View::resetJson();
        parent::tearDown();
    }

    /**
     * @return array{
     *     userA: User,
     *     empA: Employee,
     *     finalPeriod: PayrollPeriod,
     *     draftPeriod: PayrollPeriod,
     *     finalSlip: DailyPayslip,
     *     draftSlip: DailyPayslip
     * }
     */
    private function scenario(): array
    {
        $userA = $this->createUser("api.user@local.test", "user", true, "API User");
        $empA = $this->createEmployee([
            "name" => "Karyawan API",
            "nip" => "KAAPI001",
            "user_id" => (string) $userA->id,
        ]);

        (new WageService(self::$pdo))->create([
            "employee_id" => "",
            "amount" => "100000",
            "effective_from" => "2026-01-01",
            "effective_to" => "",
            "is_active" => true,
        ], $this->adminId());

        $attendance = new AttendanceService(self::$pdo);
        $payroll = new PayrollService(self::$pdo);

        $finalDate = $this->futureDate(1);
        $attendance->clockIn($empA->id, -6.2088, 106.8456, $this->photoDataUrl(), $finalDate . " 07:50:00");
        $attendance->clockOut($empA->id, -6.2088, 106.8456, $this->photoDataUrl(), $finalDate . " 17:00:00");
        $finalPeriod = $payroll->generate($finalDate, $finalDate, $this->adminId());
        $payroll->setStatus($finalPeriod->id, "final");
        $finalPeriod = $payroll->findPeriod($finalPeriod->id);

        $draftDate = $this->futureDate(60);
        $attendance->clockIn($empA->id, -6.2088, 106.8456, $this->photoDataUrl(), $draftDate . " 07:50:00");
        $draftPeriod = $payroll->generate($draftDate, $draftDate, $this->adminId());

        return [
            "userA" => $userA,
            "empA" => $empA,
            "finalPeriod" => $finalPeriod,
            "draftPeriod" => $draftPeriod,
            "finalSlip" => $payroll->slipsForPeriod($finalPeriod->id, $empA->id)[0],
            "draftSlip" => $payroll->slipsForPeriod($draftPeriod->id, $empA->id)[0],
        ];
    }

    private function createClient(int $ownerId): string
    {
        $result = (new ApiClientService(self::$pdo))->create([
            "name" => "Client API Payroll",
            "description" => "",
            "scopes" => ["payroll.view"],
            "expires_at" => "",
            "is_active" => true,
        ], $ownerId);

        return $result["key"];
    }

    private function authenticate(string $key): void
    {
        $_SERVER["HTTP_X_API_KEY"] = $key;
        (new ApiAuth("payroll.view", self::$pdo))->before();
        $this->assertFalse(ApiAuth::denied());
    }

    /** @return array{status: int, json: mixed} */
    private function call(callable $action): array
    {
        View::resetJson();
        $action(new ApiPayrollController());

        return ["status" => View::$lastStatus, "json" => View::$lastJson];
    }

    public function testUserApiListsOnlyFinalSlipsAndPeriods(): void
    {
        $data = $this->scenario();
        $this->authenticate($this->createClient($data["userA"]->id));

        $slips = $this->call(fn (ApiPayrollController $controller) => $controller->slips());
        $this->assertSame(200, $slips["status"]);
        $this->assertTrue($slips["json"]["success"]);
        $this->assertCount(1, $slips["json"]["data"]);
        $this->assertSame($data["finalSlip"]->id, $slips["json"]["data"][0]["id"]);
        $this->assertSame("final", $slips["json"]["data"][0]["period_status"]);

        $periods = $this->call(fn (ApiPayrollController $controller) => $controller->periods());
        $this->assertSame(200, $periods["status"]);
        $this->assertCount(1, $periods["json"]["data"]);
        $this->assertSame($data["finalPeriod"]->id, $periods["json"]["data"][0]["id"]);
    }

    public function testUserApiCannotAccessDraftSlipOrDraftPeriodSlips(): void
    {
        $data = $this->scenario();
        $this->authenticate($this->createClient($data["userA"]->id));

        $draftSlip = $this->call(fn (ApiPayrollController $controller) => $controller->slipShow((string) $data["draftSlip"]->id));
        $this->assertSame(403, $draftSlip["status"]);
        $this->assertFalse($draftSlip["json"]["success"]);
        $this->assertStringContainsString("draft", $draftSlip["json"]["message"]);

        $finalSlip = $this->call(fn (ApiPayrollController $controller) => $controller->slipShow((string) $data["finalSlip"]->id));
        $this->assertSame(200, $finalSlip["status"]);
        $this->assertSame("final", $finalSlip["json"]["data"]["period_status"]);

        $draftPeriod = $this->call(fn (ApiPayrollController $controller) => $controller->periodSlips((string) $data["draftPeriod"]->id));
        $this->assertSame(403, $draftPeriod["status"]);
        $this->assertFalse($draftPeriod["json"]["success"]);
        $this->assertStringContainsString("draft", $draftPeriod["json"]["message"]);

        $finalPeriod = $this->call(fn (ApiPayrollController $controller) => $controller->periodSlips((string) $data["finalPeriod"]->id));
        $this->assertSame(200, $finalPeriod["status"]);
        $this->assertCount(1, $finalPeriod["json"]["data"]["slips"]);
        $this->assertSame($data["finalSlip"]->id, $finalPeriod["json"]["data"]["slips"][0]["id"]);
    }

    public function testAdminApiStillSeesDraftSlipsAndPeriods(): void
    {
        $data = $this->scenario();
        $this->authenticate($this->createClient($this->adminId()));

        $slips = $this->call(fn (ApiPayrollController $controller) => $controller->slips());
        $this->assertSame(200, $slips["status"]);
        $this->assertCount(2, $slips["json"]["data"]);
        $ids = array_column($slips["json"]["data"], "id");
        $this->assertContains($data["finalSlip"]->id, $ids);
        $this->assertContains($data["draftSlip"]->id, $ids);

        $periods = $this->call(fn (ApiPayrollController $controller) => $controller->periods());
        $periodIds = array_column($periods["json"]["data"], "id");
        $this->assertContains($data["finalPeriod"]->id, $periodIds);
        $this->assertContains($data["draftPeriod"]->id, $periodIds);

        $draftSlip = $this->call(fn (ApiPayrollController $controller) => $controller->slipShow((string) $data["draftSlip"]->id));
        $this->assertSame(200, $draftSlip["status"]);
        $this->assertSame("draft", $draftSlip["json"]["data"]["period_status"]);

        $draftPeriod = $this->call(fn (ApiPayrollController $controller) => $controller->periodSlips((string) $data["draftPeriod"]->id));
        $this->assertSame(200, $draftPeriod["status"]);
        $this->assertCount(1, $draftPeriod["json"]["data"]["slips"]);
        $this->assertSame($data["draftSlip"]->id, $draftPeriod["json"]["data"]["slips"][0]["id"]);
    }
}
