<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\App\Csrf;
use Programmerkeren\AbsensiOnline\App\Router;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Controller\Api\ApiController;
use Programmerkeren\AbsensiOnline\Controller\Api\AttendanceController as ApiAttendanceController;
use Programmerkeren\AbsensiOnline\Controller\AttendanceController;
use Programmerkeren\AbsensiOnline\Controller\DocsController;
use Programmerkeren\AbsensiOnline\Controller\PermissionController;
use Programmerkeren\AbsensiOnline\Domain\Attendance;
use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Middleware\ApiAuth;
use Programmerkeren\AbsensiOnline\Middleware\MustLogin;
use Programmerkeren\AbsensiOnline\Middleware\MustPermission;
use Programmerkeren\AbsensiOnline\Service\ApiClientService;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\SessionService;
use Programmerkeren\AbsensiOnline\Service\SettingService;

final class AttendanceShiftTest extends TestCase
{
    private const LAT = -6.2088;
    private const LNG = 106.8456;
    private const FAR_LAT = -7.0;
    private const FAR_LNG = 110.0;

    private AttendanceService $service;
    private Employee $employee;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Router::get("/attendance", [AttendanceController::class, "index"], [MustLogin::class, [MustPermission::class, "attendance.clock"]]);
        Router::post("/attendance/clock-in", [AttendanceController::class, "clockIn"], [MustLogin::class, [MustPermission::class, "attendance.clock"]]);
        Router::post("/attendance/clock-out", [AttendanceController::class, "clockOut"], [MustLogin::class, [MustPermission::class, "attendance.clock"]]);
        Router::get("/attendances", [AttendanceController::class, "history"], [MustLogin::class, [MustPermission::class, "attendance.view"]]);
        Router::get("/permissions", [PermissionController::class, "index"], [MustLogin::class, [MustPermission::class, "permissions.manage"]]);
        Router::post("/permissions/settings", [PermissionController::class, "saveSettings"], [MustLogin::class, [MustPermission::class, "permissions.manage"]]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $_GET = [];
        View::resetJson();
        View::$lastRedirect = null;
        ApiController::$rawBody = null;
        ApiAuth::reset();
        $this->service = new AttendanceService(self::$pdo);
        $this->employee = $this->createEmployee(["name" => "Karyawan Shift"]);
    }

    protected function tearDown(): void
    {
        ApiController::$rawBody = null;
        ApiAuth::reset();
        View::resetJson();
        $_GET = [];
        parent::tearDown();
    }

    private function clockIn(string $shift, string $now, ?Employee $employee = null, float $lat = self::LAT, float $lng = self::LNG): Attendance
    {
        return $this->service->clockIn(
            ($employee ?? $this->employee)->id,
            $lat,
            $lng,
            $this->photoDataUrl(),
            $now,
            true,
            $shift
        );
    }

    private function loginAs(User $user): void
    {
        (new SessionService(self::$pdo))->create($user->id);
    }

    private function visit(string $path, string $method = "GET"): string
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

    private function attendanceCount(): int
    {
        return (int) self::$pdo->query("SELECT COUNT(*) FROM attendances")->fetchColumn();
    }

    /** @return array{status:int,json:mixed} */
    private function callApi(callable $action): array
    {
        View::resetJson();
        $action(new ApiAttendanceController());
        return ["status" => View::$lastStatus, "json" => View::$lastJson];
    }

    /** @return array{key:string,employee:Employee,user:User} */
    private function apiActor(): array
    {
        $user = $this->createUser("api.shift@local.test", "user", true, "API Shift User");
        $employee = $this->createEmployee([
            "name" => "API Shift",
            "user_id" => (string) $user->id,
        ]);
        $result = (new ApiClientService(self::$pdo))->create([
            "name" => "Client Shift",
            "description" => "",
            "scopes" => ["attendance.clock"],
            "expires_at" => "",
            "is_active" => true,
        ], $user->id);

        $_SERVER["HTTP_X_API_KEY"] = $result["key"];
        (new ApiAuth("attendance.clock", self::$pdo))->before();
        $this->assertFalse(ApiAuth::denied());

        return ["key" => $result["key"], "employee" => $employee, "user" => $user];
    }

    public function testOpenApiSpecIncludesShiftAndEarlyOutReasonFields(): void
    {
        View::resetJson();
        (new DocsController())->spec();

        $this->assertSame(200, View::$lastStatus);
        $spec = View::$lastJson;
        $this->assertIsArray($spec);
        $clockInput = $spec["components"]["schemas"]["ClockInput"]["properties"];
        $this->assertArrayHasKey("shift", $clockInput);
        $this->assertSame(
            ["non_shift", "shift_1", "shift_2", "shift_3", "wfa"],
            $clockInput["shift"]["enum"]
        );
        $this->assertArrayHasKey("early_out_reason", $clockInput);
        $this->assertSame(180, $clockInput["early_out_reason"]["maxLength"]);
        $this->assertArrayHasKey(
            "shift",
            $spec["components"]["schemas"]["Attendance"]["properties"]
        );
    }

    public function testShiftOptionsUseConfiguredNonShiftHoursAndFixedShiftSchedules(): void
    {
        $settings = new SettingService(self::$pdo);
        $settings->set("work_start_time", "08:30");
        $settings->set("work_end_time", "16:30");

        $options = $this->service->shiftOptions();

        $this->assertSame(["non_shift", "shift_1", "shift_2", "shift_3", "wfa"], array_keys($options));
        $this->assertSame("08:30", $options["non_shift"]["start"]);
        $this->assertSame("16:30", $options["non_shift"]["end"]);
        $this->assertFalse($options["non_shift"]["is_wfa"]);
        $this->assertSame("06:00", $options["shift_1"]["start"]);
        $this->assertSame("15:00", $options["shift_1"]["end"]);
        $this->assertSame("14:00", $options["shift_2"]["start"]);
        $this->assertSame("23:00", $options["shift_2"]["end"]);
        $this->assertSame("22:00", $options["shift_3"]["start"]);
        $this->assertSame("07:00", $options["shift_3"]["end"]);
        $this->assertSame("08:30", $options["wfa"]["start"]);
        $this->assertSame("16:30", $options["wfa"]["end"]);
        $this->assertTrue($options["wfa"]["is_wfa"]);
        $this->assertSame("Non Shift", Attendance::shiftLabel("non_shift"));
        $this->assertSame("Shift 3", Attendance::shiftLabel("shift_3"));
        $this->assertSame("WFA", Attendance::shiftLabel("wfa"));
        $this->assertSame($options["shift_2"], $this->service->shiftSchedule("shift_2"));
        $this->assertSame($options["non_shift"], $this->service->shiftSchedule("tidak_dikenal"));
    }

    public function testNonShiftUsesConfiguredWorkEndTimeForLateAndEarlyOut(): void
    {
        $settings = new SettingService(self::$pdo);
        $settings->set("work_start_time", "09:00");
        $settings->set("work_end_time", "16:00");
        $settings->set("late_tolerance_min", "10");

        $onTime = $this->clockIn("non_shift", "2026-12-01 09:10:00");
        $this->assertSame("hadir", $onTime->status);
        $this->assertSame("non_shift", $onTime->shift);

        $out = $this->service->clockOut(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 16:00:00"
        );
        $this->assertSame("2026-12-01 16:00:00", $out->clockOutAt);
        $this->assertNull($out->notes);

        $lateEmployee = $this->createEmployee(["name" => "Karyawan Terlambat"]);
        $late = $this->clockIn("non_shift", "2026-12-01 09:11:00", $lateEmployee);
        $this->assertSame("terlambat", $late->status);

        try {
            $this->service->clockOut(
                $lateEmployee->id,
                self::LAT,
                self::LNG,
                $this->photoDataUrl(),
                "2026-12-01 15:59:00"
            );
            $this->fail("Clock out sebelum jam selesai shift seharusnya meminta alasan");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("16:00", $exception->getMessage());
            $this->assertStringContainsString("alasan pulang cepat", strtolower($exception->getMessage()));
        }

        $open = $this->service->current($lateEmployee->id, "2026-12-01 16:00:00");
        $this->assertNotNull($open);
        $this->assertNull($open->clockOutAt);
    }

    public function testShiftOneAndShiftTwoApplyTheirOwnLateToleranceAndEndTime(): void
    {
        $shift1 = $this->createEmployee(["name" => "Shift 1"]);
        $in1 = $this->clockIn("shift_1", "2026-12-01 06:15:00", $shift1);
        $this->assertSame("hadir", $in1->status);
        $out1 = $this->service->clockOut(
            $shift1->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 15:00:00"
        );
        $this->assertSame("2026-12-01 15:00:00", $out1->clockOutAt);
        $this->assertNull($out1->notes);

        $late1 = $this->createEmployee(["name" => "Shift 1 Terlambat"]);
        $lateIn1 = $this->clockIn("shift_1", "2026-12-01 06:16:00", $late1);
        $this->assertSame("terlambat", $lateIn1->status);

        $shift2 = $this->createEmployee(["name" => "Shift 2"]);
        $in2 = $this->clockIn("shift_2", "2026-12-01 14:15:00", $shift2);
        $this->assertSame("hadir", $in2->status);
        $late2 = $this->createEmployee(["name" => "Shift 2 Terlambat"]);
        $lateIn2 = $this->clockIn("shift_2", "2026-12-01 14:16:00", $late2);
        $this->assertSame("terlambat", $lateIn2->status);
    }

    public function testShiftThreeCrossesMidnightAndRequiresEarlyOutReasonBeforeSeven(): void
    {
        $in = $this->clockIn("shift_3", "2026-12-01 22:10:00");
        $this->assertSame("shift_3", $in->shift);
        $this->assertSame("2026-12-01", $in->attendanceDate);
        $this->assertSame("hadir", $in->status);

        $current = $this->service->current($this->employee->id, "2026-12-02 03:00:00");
        $this->assertNotNull($current);
        $this->assertSame($in->id, $current->id);

        try {
            $this->service->clockOut(
                $this->employee->id,
                self::LAT,
                self::LNG,
                $this->photoDataUrl(),
                "2026-12-02 06:59:00"
            );
            $this->fail("Pulang Shift 3 sebelum 07:00 seharusnya meminta alasan");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("07:00", $exception->getMessage());
            $this->assertStringContainsString("alasan pulang cepat", strtolower($exception->getMessage()));
        }

        $out = $this->service->clockOut(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-02 06:59:00",
            true,
            "Keperluan keluarga"
        );
        $this->assertSame("2026-12-01", $out->attendanceDate);
        $this->assertSame("2026-12-02 06:59:00", $out->clockOutAt);
        $this->assertSame("hadir", $out->status);
        $this->assertSame("Pulang cepat (06:59): Keperluan keluarga", $out->notes);
        $this->assertNull($this->service->current($this->employee->id, "2026-12-02 08:00:00"));
    }

    public function testShiftThreeEarlyMorningMapsToPreviousDateAndBlocksDuplicate(): void
    {
        $in = $this->clockIn("shift_3", "2026-12-03 01:30:00");
        $this->assertSame("2026-12-02", $in->attendanceDate);
        $this->assertSame("terlambat", $in->status);

        try {
            $this->clockIn("shift_3", "2026-12-03 03:00:00");
            $this->fail("Clock in kedua pada tanggal mulai shift yang sama seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("sudah melakukan clock in", strtolower($exception->getMessage()));
        }

        $other = $this->createEmployee(["name" => "Shift 3 Siang"]);
        $noon = $this->clockIn("shift_3", "2026-12-03 12:00:00", $other);
        $this->assertSame("2026-12-03", $noon->attendanceDate);

        $late = $this->createEmployee(["name" => "Shift 3 Terlambat"]);
        $lateIn = $this->clockIn("shift_3", "2026-12-03 22:16:00", $late);
        $this->assertSame("terlambat", $lateIn->status);
    }

    public function testWfaSkipsRadiusButKeepsScheduleAndFreeClockOut(): void
    {
        $wfaEmployee = $this->createEmployee(["name" => "Karyawan WFA"]);
        $wfa = $this->clockIn("wfa", "2026-12-01 08:16:00", $wfaEmployee, self::FAR_LAT, self::FAR_LNG);
        $this->assertSame("wfa", $wfa->shift);
        $this->assertSame("terlambat", $wfa->status);
        $this->assertGreaterThan(100, $wfa->clockInDistanceM);

        $out = $this->service->clockOut(
            $wfaEmployee->id,
            self::FAR_LAT,
            self::FAR_LNG,
            $this->photoDataUrl(),
            "2026-12-01 09:00:00"
        );
        $this->assertSame("2026-12-01 09:00:00", $out->clockOutAt);
        $this->assertSame("terlambat", $out->status);
        $this->assertGreaterThan(100, $out->clockOutDistanceM);
        $this->assertNull($out->notes);

        $onTimeEmployee = $this->createEmployee(["name" => "WFA Tepat"]);
        $onTime = $this->clockIn("wfa", "2026-12-01 08:15:00", $onTimeEmployee, self::FAR_LAT, self::FAR_LNG);
        $this->assertSame("hadir", $onTime->status);
        $this->assertSame("wfa", $onTime->shift);
    }

    public function testNonWfaOutsideRadiusIsStillRejected(): void
    {
        $employee = $this->createEmployee(["name" => "Di Luar Radius"]);

        try {
            $this->clockIn("shift_1", "2026-12-01 06:00:00", $employee, self::FAR_LAT, self::FAR_LNG);
            $this->fail("Clock in di luar radius untuk shift biasa seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("di luar radius kantor", $exception->getMessage());
        }

        $this->assertSame(0, $this->attendanceCount());
    }

    public function testEarlyOutRequiresReasonAllowsMax180CharactersAndStoresNote(): void
    {
        $in = $this->clockIn("non_shift", "2026-12-01 07:50:00");
        $this->assertSame("hadir", $in->status);

        try {
            $this->service->clockOut(
                $this->employee->id,
                self::LAT,
                self::LNG,
                $this->photoDataUrl(),
                "2026-12-01 16:30:00"
            );
            $this->fail("Clock out sebelum 17:00 tanpa alasan seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("sebelum jam selesai shift (17:00)", $exception->getMessage());
        }

        try {
            $this->service->clockOut(
                $this->employee->id,
                self::LAT,
                self::LNG,
                $this->photoDataUrl(),
                "2026-12-01 16:30:00",
                true,
                str_repeat("a", 181)
            );
            $this->fail("Alasan pulang cepat lebih dari 180 karakter seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("maksimal 180 karakter", $exception->getMessage());
        }

        $open = $this->service->current($this->employee->id, "2026-12-01 16:40:00");
        $this->assertNotNull($open);
        $this->assertNull($open->clockOutAt);

        $out = $this->service->clockOut(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 16:30:00",
            true,
            "Ada keperluan keluarga"
        );
        $this->assertSame("2026-12-01 16:30:00", $out->clockOutAt);
        $this->assertSame("hadir", $out->status);
        $this->assertSame("Pulang cepat (16:30): Ada keperluan keluarga", $out->notes);
    }

    public function testEarlyOutNoteIsAppendedToExistingNotes(): void
    {
        $in = $this->clockIn("shift_1", "2026-12-01 06:00:00");
        self::$pdo->prepare("UPDATE attendances SET notes = ? WHERE id = ?")
            ->execute(["Catatan sebelumnya", $in->id]);

        $out = $this->service->clockOut(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 14:00:00",
            true,
            "Izin keperluan pribadi"
        );

        $this->assertSame(
            "Catatan sebelumnya | Pulang cepat (14:00): Izin keperluan pribadi",
            $out->notes
        );
    }

    public function testClockInRejectsUnknownShiftAndClockOutRejectsTimeBeforeClockIn(): void
    {
        try {
            $this->clockIn("shift_9", "2026-12-01 06:00:00");
            $this->fail("Shift tidak dikenal seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("Shift tidak valid", $exception->getMessage());
        }
        $this->assertSame(0, $this->attendanceCount());

        $in = $this->clockIn("shift_1", "2026-12-01 06:00:00");
        try {
            $this->service->clockOut(
                $this->employee->id,
                self::LAT,
                self::LNG,
                $this->photoDataUrl(),
                "2026-12-01 05:00:00"
            );
            $this->fail("Clock out sebelum clock in seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("sebelum clock in", $exception->getMessage());
        }

        $open = $this->service->current($this->employee->id, "2026-12-01 06:30:00");
        $this->assertNotNull($open);
        $this->assertSame($in->id, $open->id);
        $this->assertNull($open->clockOutAt);
    }

    public function testAdminListCanFilterByShift(): void
    {
        $shift1 = $this->clockIn("shift_1", "2026-12-01 06:00:00");
        $wfa = $this->clockIn("wfa", "2026-12-02 08:00:00", null, self::FAR_LAT, self::FAR_LNG);

        $onlyWfa = $this->service->adminList(null, "2026-12-01", "2026-12-02", null, null, "wfa");
        $this->assertCount(1, $onlyWfa);
        $this->assertSame($wfa->id, $onlyWfa[0]->id);
        $this->assertSame("wfa", $onlyWfa[0]->shift);

        $all = $this->service->adminList(null, "2026-12-01", "2026-12-02");
        $this->assertCount(2, $all);
        $ids = array_map(static fn (Attendance $record) => $record->id, $all);
        $this->assertContains($shift1->id, $ids);
        $this->assertContains($wfa->id, $ids);
    }

    public function testWebAttendancePageRendersShiftDropdownWhenClockingIn(): void
    {
        $user = $this->createUser("web.shift@local.test", "user", true, "Web Shift");
        $employee = $this->createEmployee(["name" => "Web Shift", "user_id" => (string) $user->id]);
        $this->assertGreaterThan(0, $employee->id);
        $this->loginAs($user);

        $html = $this->visit("/attendance");

        $this->assertStringContainsString('name="shift"', $html);
        $this->assertStringContainsString("— Pilih shift terlebih dahulu —", $html);
        $this->assertStringContainsString("Shift 1 (06:00 - 15:00)", $html);
        $this->assertStringContainsString("Shift 3 (22:00 - 07:00)", $html);
        $this->assertStringContainsString("WFA (Work From Anywhere)", $html);
        $this->assertStringContainsString("Clock In", $html);
    }

    public function testWebClockInRequiresShiftThenStoresSelectedShift(): void
    {
        $user = $this->createUser("web.clock@local.test", "user", true, "Web Clock");
        $employee = $this->createEmployee(["name" => "Web Clock", "user_id" => (string) $user->id]);
        $this->loginAs($user);

        $_POST = [
            "_csrf" => Csrf::token(),
            "lat" => self::LAT,
            "lng" => self::LNG,
            "photo_data" => $this->photoDataUrl(),
        ];
        $this->visit("/attendance/clock-in", "POST");

        $this->assertSame("/attendance", View::$lastRedirect);
        $this->assertSame(0, $this->attendanceCount());

        $_POST = [
            "_csrf" => Csrf::token(),
            "lat" => self::LAT,
            "lng" => self::LNG,
            "photo_data" => $this->photoDataUrl(),
            "shift" => "shift_2",
        ];
        $this->visit("/attendance/clock-in", "POST");

        $this->assertSame("/attendance", View::$lastRedirect);
        $row = self::$pdo->query("SELECT employee_id, shift FROM attendances")->fetch();
        $this->assertIsArray($row);
        $this->assertSame($employee->id, (int) $row["employee_id"]);
        $this->assertSame("shift_2", $row["shift"]);
    }

    public function testWebAttendancePageShowsEarlyOutFieldForNonWfaAndHidesItForWfa(): void
    {
        $user = $this->createUser("web.early@local.test", "user", true, "Web Early");
        $employee = $this->createEmployee(["name" => "Web Early", "user_id" => (string) $user->id]);
        $this->loginAs($user);

        $this->service->clockIn(
            $employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            $this->todayWib() . " 06:00:00",
            true,
            "shift_1"
        );
        $html = $this->visit("/attendance");
        $this->assertStringContainsString('name="early_out_reason"', $html);
        $this->assertStringContainsString("Alasan Pulang Cepat", $html);
        $this->assertStringContainsString("Clock Out", $html);

        $wfaUser = $this->createUser("web.wfa@local.test", "user", true, "Web WFA");
        $wfaEmployee = $this->createEmployee(["name" => "Web WFA", "user_id" => (string) $wfaUser->id]);
        $this->service->clockIn(
            $wfaEmployee->id,
            self::FAR_LAT,
            self::FAR_LNG,
            $this->photoDataUrl(),
            $this->todayWib() . " 08:00:00",
            true,
            "wfa"
        );
        $this->loginAs($wfaUser);
        $htmlWfa = $this->visit("/attendance");
        $this->assertStringNotContainsString('name="early_out_reason"', $htmlWfa);
        $this->assertStringContainsString("WFA bebas radius kantor", $htmlWfa);
    }

    public function testHistoryPageShowsShiftFilterAndBadges(): void
    {
        $this->clockIn("shift_1", "2026-12-01 06:00:00");
        $this->clockIn("wfa", "2026-12-02 08:00:00", null, self::FAR_LAT, self::FAR_LNG);
        $this->loginAs($this->adminUser());

        $_GET = ["shift" => "wfa"];
        $html = $this->visit("/attendances");

        $this->assertStringContainsString('name="shift"', $html);
        $this->assertStringContainsString("Semua Shift", $html);
        $this->assertStringContainsString('value="wfa" selected', $html);
        $this->assertStringContainsString("badge-green", $html);
        $this->assertStringNotContainsString("badge-blue", $html);
    }

    public function testPermissionSaveSettingsPersistsWorkEndTimeAndRejectsInvalidValue(): void
    {
        $this->loginAs($this->adminUser());
        $payload = [
            "_csrf" => Csrf::token(),
            "office_latitude" => "-6.2088",
            "office_longitude" => "106.8456",
            "attendance_radius_m" => "100",
            "work_start_time" => "08:00",
            "work_end_time" => "16:30",
            "late_tolerance_min" => "15",
            "overtime_rate_per_hour" => "0",
        ];

        $_POST = $payload;
        $this->visit("/permissions/settings", "POST");
        $this->assertSame("/permissions", View::$lastRedirect);
        $this->assertSame("16:30", (new SettingService(self::$pdo))->workEndTime());

        $_POST = array_merge($payload, ["_csrf" => Csrf::token(), "work_end_time" => "25:99"]);
        $this->visit("/permissions/settings", "POST");
        $this->assertSame("16:30", (new SettingService(self::$pdo))->workEndTime());

        $html = $this->visit("/permissions");
        $this->assertStringContainsString("Jam Pulang Non Shift", $html);
        $this->assertStringContainsString('value="16:30"', $html);
    }

    public function testApiClockInAcceptsShiftDefaultsToNonShiftAndSerializesShift(): void
    {
        $actor = $this->apiActor();
        $employee = $actor["employee"];

        ApiController::$rawBody = json_encode([
            "lat" => self::FAR_LAT,
            "lng" => self::FAR_LNG,
            "now" => "2026-12-01 08:16:00",
            "shift" => "wfa",
        ], JSON_THROW_ON_ERROR);
        $wfa = $this->callApi(fn (ApiAttendanceController $controller) => $controller->clockIn());
        $this->assertSame(201, $wfa["status"]);
        $this->assertTrue($wfa["json"]["success"]);
        $this->assertSame("wfa", $wfa["json"]["data"]["shift"]);
        $this->assertSame("terlambat", $wfa["json"]["data"]["status"]);
        $this->assertGreaterThan(100, $wfa["json"]["data"]["clock_in_distance_m"]);

        ApiController::$rawBody = json_encode([
            "lat" => self::LAT,
            "lng" => self::LNG,
            "now" => "2026-12-02 07:50:00",
        ], JSON_THROW_ON_ERROR);
        $default = $this->callApi(fn (ApiAttendanceController $controller) => $controller->clockIn());
        $this->assertSame(201, $default["status"]);
        $this->assertSame("non_shift", $default["json"]["data"]["shift"]);
        $this->assertSame("hadir", $default["json"]["data"]["status"]);

        $_GET = [];
        $index = $this->callApi(fn (ApiAttendanceController $controller) => $controller->index());
        $this->assertSame(200, $index["status"]);
        $this->assertCount(2, $index["json"]["data"]);
        $shifts = array_column($index["json"]["data"], "shift");
        $this->assertContains("wfa", $shifts);
        $this->assertContains("non_shift", $shifts);
        $this->assertSame($employee->id, $index["json"]["data"][0]["employee_id"]);
    }

    public function testApiClockOutRequiresAndRecordsEarlyOutReason(): void
    {
        $actor = $this->apiActor();
        $employee = $actor["employee"];
        $this->service->clockIn(
            $employee->id,
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 06:00:00",
            false,
            "shift_1"
        );

        ApiController::$rawBody = json_encode([
            "lat" => self::LAT,
            "lng" => self::LNG,
            "now" => "2026-12-01 14:00:00",
        ], JSON_THROW_ON_ERROR);
        $missing = $this->callApi(fn (ApiAttendanceController $controller) => $controller->clockOut());
        $this->assertSame(400, $missing["status"]);
        $this->assertFalse($missing["json"]["success"]);
        $this->assertStringContainsString("alasan pulang cepat", strtolower($missing["json"]["message"]));

        ApiController::$rawBody = json_encode([
            "lat" => self::LAT,
            "lng" => self::LNG,
            "now" => "2026-12-01 14:00:00",
            "early_out_reason" => "Keperluan keluarga",
        ], JSON_THROW_ON_ERROR);
        $success = $this->callApi(fn (ApiAttendanceController $controller) => $controller->clockOut());
        $this->assertSame(201, $success["status"]);
        $this->assertTrue($success["json"]["success"]);
        $this->assertSame("shift_1", $success["json"]["data"]["shift"]);
        $this->assertSame("hadir", $success["json"]["data"]["status"]);
        $this->assertSame("Pulang cepat (14:00): Keperluan keluarga", $success["json"]["data"]["notes"]);
    }
}
