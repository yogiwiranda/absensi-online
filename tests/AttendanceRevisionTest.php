<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use DateTimeImmutable;
use DateTimeZone;
use Programmerkeren\AbsensiOnline\App\Csrf;
use Programmerkeren\AbsensiOnline\App\Router;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Controller\Api\ApiController;
use Programmerkeren\AbsensiOnline\Controller\Api\AttendanceRevisionController as ApiAttendanceRevisionController;
use Programmerkeren\AbsensiOnline\Controller\AttendanceController;
use Programmerkeren\AbsensiOnline\Controller\AttendanceRevisionController;
use Programmerkeren\AbsensiOnline\Controller\DocsController;
use Programmerkeren\AbsensiOnline\Controller\HomeController;
use Programmerkeren\AbsensiOnline\Controller\PayrollController;
use Programmerkeren\AbsensiOnline\Domain\Attendance;
use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Domain\PayrollPeriod;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Middleware\ApiAuth;
use Programmerkeren\AbsensiOnline\Middleware\MustLogin;
use Programmerkeren\AbsensiOnline\Middleware\MustPermission;
use Programmerkeren\AbsensiOnline\Repository\AttendanceRepository;
use Programmerkeren\AbsensiOnline\Service\ApiClientService;
use Programmerkeren\AbsensiOnline\Service\AttendanceRevisionService;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\PayrollService;
use Programmerkeren\AbsensiOnline\Service\SessionService;
use Programmerkeren\AbsensiOnline\Service\WageService;

final class AttendanceRevisionTest extends TestCase
{
    private const LAT = -6.2088;
    private const LNG = 106.8456;

    private AttendanceRevisionService $service;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Router::get("/", [HomeController::class, "index"], [MustLogin::class, [MustPermission::class, "dashboard.view"]]);
        Router::get("/attendances", [AttendanceController::class, "history"], [MustLogin::class, [MustPermission::class, "attendance.view"]]);
        Router::get("/attendance-revisions", [AttendanceRevisionController::class, "index"], [MustLogin::class, [MustPermission::class, "revision.view"]]);
        Router::get("/attendance-revisions/create", [AttendanceRevisionController::class, "create"], [MustLogin::class, [MustPermission::class, "revision.create"]]);
        Router::post("/attendance-revisions", [AttendanceRevisionController::class, "store"], [MustLogin::class, [MustPermission::class, "revision.create"]]);
        Router::post("/attendance-revisions/(\d+)/approve", [AttendanceRevisionController::class, "approve"], [MustLogin::class, [MustPermission::class, "revision.approve"]]);
        Router::post("/attendance-revisions/(\d+)/reject", [AttendanceRevisionController::class, "reject"], [MustLogin::class, [MustPermission::class, "revision.approve"]]);
        Router::get("/payroll/(\d+)", [PayrollController::class, "show"], [MustLogin::class, [MustPermission::class, "payroll.generate"]]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AttendanceRevisionService(self::$pdo);
        $_GET = [];
        $_POST = [];
        View::resetJson();
        View::$lastRedirect = null;
        ApiController::$rawBody = null;
        ApiAuth::reset();
    }

    protected function tearDown(): void
    {
        ApiController::$rawBody = null;
        ApiAuth::reset();
        $_GET = [];
        $_POST = [];
        View::resetJson();
        parent::tearDown();
    }

    private function pastDate(int $daysAgo): string
    {
        return (new DateTimeImmutable("now", new DateTimeZone("Asia/Jakarta")))
            ->modify("-" . $daysAgo . " day")
            ->format("Y-m-d");
    }

    private function loginAs(User $user): void
    {
        (new SessionService(self::$pdo))->create($user->id);
    }

    private function post(string $path, array $data): string
    {
        $_POST = array_merge($data, ["_csrf" => Csrf::token()]);
        View::resetJson();
        View::$lastRedirect = null;
        ob_start();
        try {
            Router::dispatch($path, "POST");
        } finally {
            $output = (string) ob_get_clean();
        }
        $_POST = [];

        return $output;
    }

    private function visit(string $path): string
    {
        View::resetJson();
        $_GET = [];
        ob_start();
        try {
            Router::dispatch($path, "GET");
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    private function assertValidation(callable $action, string $messagePart): void
    {
        try {
            $action();
            $this->fail("ValidationException expected: " . $messagePart);
        } catch (ValidationException $exception) {
            $this->assertStringContainsString($messagePart, $exception->getMessage());
        }
    }

    /** @return array{0:User,1:Employee} */
    private function employeeWithUser(string $email, string $name): array
    {
        $user = $this->createUser($email, "user", true, $name);
        $employee = $this->createEmployee([
            "name" => $name . " Karyawan",
            "user_id" => (string) $user->id,
            "category" => "harian",
        ]);

        return [$user, $employee];
    }

    private function createAttendance(Employee $employee, string $date, string $in = "07:50:00", string $out = "17:00:00"): Attendance
    {
        $service = new AttendanceService(self::$pdo);
        $service->clockIn($employee->id, self::LAT, self::LNG, $this->photoDataUrl(), $date . " " . $in);
        $service->clockOut($employee->id, self::LAT, self::LNG, $this->photoDataUrl(), $date . " " . $out);

        $attendance = (new AttendanceRepository(self::$pdo))->findByEmployeeDate($employee->id, $date);
        $this->assertNotNull($attendance);

        return $attendance;
    }

    private function insertGlobalWage(): void
    {
        (new WageService(self::$pdo))->create([
            "employee_id" => "",
            "amount" => "100000",
            "effective_from" => "2026-01-01",
            "effective_to" => "",
            "is_active" => true,
        ], $this->adminId());
    }

    private function finalizeIssuesFor(PayrollPeriod $period): array
    {
        return (new PayrollService(self::$pdo))->finalizeIssues($period);
    }

    private function createApiKey(int $ownerId, array $scopes): string
    {
        $result = (new ApiClientService(self::$pdo))->create([
            "name" => "Client Revisi " . implode(",", $scopes),
            "description" => "",
            "scopes" => $scopes,
            "expires_at" => "",
            "is_active" => true,
        ], $ownerId);

        return $result["key"];
    }

    private function apiAuth(string $key, string $permission): void
    {
        $_SERVER["HTTP_X_API_KEY"] = $key;
        ApiAuth::reset();
        (new ApiAuth($permission, self::$pdo))->before();
        $this->assertFalse(ApiAuth::denied());
    }

    /** @return array{status:int,json:mixed} */
    private function callApi(callable $action): array
    {
        View::resetJson();
        $action(new ApiAttendanceRevisionController());

        return ["status" => View::$lastStatus, "json" => View::$lastJson];
    }

    public function testCreateDerivesShift3DateAndValidatesAllRules(): void
    {
        [, $employee] = $this->employeeWithUser("rev.val@local.test", "Revisi Validasi");
        $shift3Date = $this->pastDate(10);
        $morningAfter = $this->pastDate(9);

        $created = $this->service->create(
            $employee->id,
            "shift_3",
            $morningAfter . " 01:00:00",
            $morningAfter . " 07:00:00",
            "Lupa clock in shift 3"
        );
        $this->assertSame("pending", $created->status);
        $this->assertSame("shift_3", $created->shift);
        $this->assertSame($shift3Date, $created->attendanceDate);
        $this->assertSame($morningAfter . " 01:00:00", $created->clockInAt);

        $this->assertValidation(
            fn () => $this->service->create($employee->id, "shift_x", $shift3Date . " 08:00", $shift3Date . " 17:00", "x"),
            "Shift tidak valid"
        );
        $this->assertValidation(
            fn () => $this->service->create($employee->id, "non_shift", $shift3Date . " 08:00", $shift3Date . " 08:00", "x"),
            "Jam pulang harus setelah jam masuk"
        );
        $zone = new DateTimeZone("Asia/Jakarta");
        $futureIn = (new DateTimeImmutable("now", $zone))->modify("+1 hour")->format("Y-m-d H:i:s");
        $futureOut = (new DateTimeImmutable("now", $zone))->modify("+2 hours")->format("Y-m-d H:i:s");
        $this->assertValidation(
            fn () => $this->service->create($employee->id, "non_shift", $futureIn, $futureOut, "x"),
            "tidak boleh di masa depan"
        );
        $nextTwoDays = (new DateTimeImmutable($shift3Date . " 08:00:00", new DateTimeZone("Asia/Jakarta")))->modify("+2 days")->format("Y-m-d");
        $this->assertValidation(
            fn () => $this->service->create($employee->id, "non_shift", $shift3Date . " 08:00", $nextTwoDays . " 08:01", "x"),
            "maksimal 24 jam"
        );
        $this->assertValidation(
            fn () => $this->service->create($employee->id, "non_shift", $shift3Date . " 08:00", $shift3Date . " 17:00", "   "),
            "Alasan revisi wajib diisi"
        );
        $longReason = str_repeat("a", 501);
        $this->assertValidation(
            fn () => $this->service->create($employee->id, "non_shift", $shift3Date . " 08:00", $shift3Date . " 17:00", $longReason),
            "maksimal 500 karakter"
        );

        $this->assertValidation(
            fn () => $this->service->create($employee->id, "non_shift", $shift3Date . " 08:00", $shift3Date . " 17:00", "Duplikat pending"),
            "pending untuk tanggal tersebut"
        );

        $cutiDate = $this->pastDate(12);
        (new AttendanceRepository(self::$pdo))->markLeave($employee->id, $cutiDate, "cuti", "Cuti disetujui");
        $this->assertValidation(
            fn () => $this->service->create($employee->id, "non_shift", $cutiDate . " 08:00", $cutiDate . " 17:00", "Revisi cuti"),
            "tidak dapat direvisi"
        );

        $finalDate = $this->pastDate(14);
        $stmt = self::$pdo->prepare("INSERT INTO payroll_periods (start_date, end_date, status) VALUES (?, ?, 'final')");
        $stmt->execute([$finalDate, $finalDate]);
        $this->assertValidation(
            fn () => $this->service->create($employee->id, "non_shift", $finalDate . " 08:00", $finalDate . " 17:00", "Revisi final"),
            "sudah masuk periode penggajian final"
        );
    }

    public function testApproveExistingAttendancePreservesPhotosGpsCloudAndRecordsPreviousValues(): void
    {
        $employee = $this->createEmployee(["name" => "Karyawan Revisi Existing"]);
        $date = $this->pastDate(2);
        $attendance = $this->createAttendance($employee, $date, "07:50:00", "17:00:00");

        self::$pdo->prepare(
            "UPDATE attendances SET clock_in_cloud_at = '2026-01-01 00:00:00', clock_out_cloud_at = '2026-01-02 00:00:00' WHERE id = ?"
        )->execute([$attendance->id]);
        $before = (new AttendanceRepository(self::$pdo))->findByEmployeeDate($employee->id, $date);
        $this->assertNotNull($before);

        $revision = $this->service->create(
            $employee->id,
            "non_shift",
            $date . " 08:20:00",
            $date . " 17:30:00",
            "Salah catat jam masuk",
            );
        $this->service->approve($revision->id, $this->adminId(), "Disetujui setelah cek log");

        $approved = $this->service->findById($revision->id);
        $this->assertNotNull($approved);
        $this->assertSame("approved", $approved->status);
        $this->assertSame("Disetujui setelah cek log", $approved->reviewNote);
        $this->assertSame($date . " 07:50:00", $approved->previousClockInAt);
        $this->assertSame($date . " 17:00:00", $approved->previousClockOutAt);
        $this->assertSame("non_shift", $approved->previousShift);
        $this->assertSame("hadir", $approved->previousStatus);
        $this->assertSame($attendance->id, $approved->attendanceId);
        $this->assertFalse($approved->wasCreatedNew());
        $this->assertNotNull($approved->reviewedAt);
        $unread = (int) self::$pdo->query(
            "SELECT COUNT(*) FROM attendance_revisions WHERE id = " . $revision->id . " AND result_seen_at IS NULL"
        )->fetchColumn();
        $this->assertSame(1, $unread);

        $after = (new AttendanceRepository(self::$pdo))->findByEmployeeDate($employee->id, $date);
        $this->assertNotNull($after);
        $this->assertSame($attendance->id, $after->id);
        $this->assertSame($date . " 08:20:00", $after->clockInAt);
        $this->assertSame($date . " 17:30:00", $after->clockOutAt);
        $this->assertSame("terlambat", $after->status);
        $this->assertSame("Revisi #" . $revision->id, $after->notes);

        $this->assertSame($before->clockInPhoto, $after->clockInPhoto);
        $this->assertSame($before->clockOutPhoto, $after->clockOutPhoto);
        $this->assertSame($before->clockInLat, $after->clockInLat);
        $this->assertSame($before->clockInLng, $after->clockInLng);
        $this->assertSame($before->clockOutLat, $after->clockOutLat);
        $this->assertSame($before->clockInDistanceM, $after->clockInDistanceM);
        $this->assertSame($before->clockOutDistanceM, $after->clockOutDistanceM);

        $cloud = self::$pdo->query(
            "SELECT clock_in_cloud_at, clock_out_cloud_at FROM attendances WHERE id = " . $attendance->id
        )->fetch();
        $this->assertSame("2026-01-01 00:00:00", $cloud["clock_in_cloud_at"]);
        $this->assertSame("2026-01-02 00:00:00", $cloud["clock_out_cloud_at"]);
    }

    public function testApproveCreatesNewAttendanceRowWhenNoneExists(): void
    {
        $employee = $this->createEmployee(["name" => "Karyawan Revisi Baru"]);
        $date = $this->pastDate(3);
        $revision = $this->service->create(
            $employee->id,
            "non_shift",
            $date . " 08:30:00",
            $date . " 17:05:00",
            "Lupa clock in dan clock out"
        );

        $this->service->approve($revision->id, $this->adminId());

        $after = (new AttendanceRepository(self::$pdo))->findByEmployeeDate($employee->id, $date);
        $this->assertNotNull($after);
        $this->assertSame("non_shift", $after->shift);
        $this->assertSame($date . " 08:30:00", $after->clockInAt);
        $this->assertSame($date . " 17:05:00", $after->clockOutAt);
        $this->assertSame("terlambat", $after->status);
        $this->assertSame("Revisi #" . $revision->id, $after->notes);
        $this->assertNull($after->clockInPhoto);
        $this->assertNull($after->clockOutPhoto);
        $this->assertNull($after->clockInLat);
        $this->assertNull($after->clockOutLat);
        $this->assertNull($after->clockInDistanceM);
        $this->assertNull($after->clockOutDistanceM);

        $cloud = self::$pdo->query(
            "SELECT clock_in_cloud_at, clock_out_cloud_at FROM attendances WHERE id = " . $after->id
        )->fetch();
        $this->assertNull($cloud["clock_in_cloud_at"]);
        $this->assertNull($cloud["clock_out_cloud_at"]);

        $approved = $this->service->findById($revision->id);
        $this->assertNotNull($approved);
        $this->assertSame($after->id, $approved->attendanceId);
        $this->assertNull($approved->previousClockInAt);
        $this->assertNull($approved->previousClockOutAt);
        $this->assertNull($approved->previousShift);
        $this->assertNull($approved->previousStatus);
        $this->assertTrue($approved->wasCreatedNew());
    }

    public function testSelfApprovalIsRejectedAndRejectedRevisionAllowsNewSubmission(): void
    {
        [$user, $employee] = $this->employeeWithUser("rev.self@local.test", "Revisi Self");
        $date = $this->pastDate(2);
        $first = $this->service->create($employee->id, "non_shift", $date . " 08:00:00", $date . " 17:00:00", "Pengajuan pertama");

        $this->assertValidation(
            fn () => $this->service->approve($first->id, $user->id),
            "Tidak dapat memproses pengajuan revisi absensi milik sendiri"
        );
        $this->assertSame("pending", $this->service->findById($first->id)?->status);
        $this->assertNull((new AttendanceRepository(self::$pdo))->findByEmployeeDate($employee->id, $date));

        $this->service->reject($first->id, $this->adminId(), "Bukti belum cukup");
        $rejected = $this->service->findById($first->id);
        $this->assertSame("rejected", $rejected?->status);
        $this->assertSame("Bukti belum cukup", $rejected?->reviewNote);
        $this->assertNull((new AttendanceRepository(self::$pdo))->findByEmployeeDate($employee->id, $date));
        $unread = (int) self::$pdo->query(
            "SELECT COUNT(*) FROM attendance_revisions WHERE id = " . $first->id . " AND result_seen_at IS NULL"
        )->fetchColumn();
        $this->assertSame(1, $unread);

        $second = $this->service->create($employee->id, "non_shift", $date . " 08:05:00", $date . " 17:10:00", "Pengajuan ulang");
        $this->assertNotSame($first->id, $second->id);
        $this->service->approve($second->id, $this->adminId());
        $this->assertSame("approved", $this->service->findById($second->id)?->status);

        $this->assertValidation(
            fn () => $this->service->reject($second->id, $this->adminId()),
            "sudah diproses"
        );
    }

    public function testDraftPayrollFlowRequiresRegenerateAfterRevisionBeforeFinalize(): void
    {
        $this->insertGlobalWage();
        $employee = $this->createEmployee(["name" => "Karyawan Payroll Revisi", "category" => "harian"]);
        $attendanceService = new AttendanceService(self::$pdo);
        $payroll = new PayrollService(self::$pdo);

        $incompleteDate = $this->pastDate(4);
        $attendanceService->clockIn($employee->id, self::LAT, self::LNG, $this->photoDataUrl(), $incompleteDate . " 07:50:00");
        $draftA = $payroll->generate($incompleteDate, $incompleteDate, $this->adminId());
        $issuesBefore = $this->finalizeIssuesFor($draftA);
        $this->assertNotEmpty($issuesBefore);

        $revisionA = $this->service->create(
            $employee->id,
            "non_shift",
            $incompleteDate . " 07:50:00",
            $incompleteDate . " 17:10:00",
            "Lupa clock out"
        );
        $this->service->approve($revisionA->id, $this->adminId());

        $issuesAfterApprove = implode(" ", $this->finalizeIssuesFor($draftA));
        $this->assertStringContainsString("Slip belum memuat", $issuesAfterApprove);
        $this->assertStringNotContainsString("belum lengkap clock in/clock out", $issuesAfterApprove);

        $regeneratedA = $payroll->generate($incompleteDate, $incompleteDate, $this->adminId());
        $this->assertSame($draftA->id, $regeneratedA->id);
        $this->assertSame([], $this->finalizeIssuesFor($regeneratedA));
        $payroll->setStatus($regeneratedA->id, "final");

        $staleDate = $this->pastDate(6);
        $this->createAttendance($employee, $staleDate, "07:50:00", "17:00:00");
        $draftB = $payroll->generate($staleDate, $staleDate, $this->adminId());
        $this->assertSame([], $this->finalizeIssuesFor($draftB));

        $revisionB = $this->service->create(
            $employee->id,
            "non_shift",
            $staleDate . " 08:20:00",
            $staleDate . " 17:30:00",
            "Koreksi jam masuk dan pulang"
        );
        $this->service->approve($revisionB->id, $this->adminId());

        $issuesStale = $this->finalizeIssuesFor($draftB);
        $this->assertNotSame([], $issuesStale);
        $staleText = implode(" ", $issuesStale);
        $this->assertStringContainsString("Data absensi terbaru berbeda dari slip draft", $staleText);
        $this->assertStringContainsString($staleDate, $staleText);
        $this->assertStringNotContainsString("Slip belum memuat", $staleText);
        $this->assertStringNotContainsString("belum lengkap clock in/clock out", $staleText);

        $this->assertValidation(
            fn () => $payroll->setStatus($draftB->id, "final"),
            "Data absensi terbaru berbeda dari slip draft"
        );
        $payroll->generate($staleDate, $staleDate, $this->adminId());
        $this->assertSame([], $this->finalizeIssuesFor($payroll->findPeriod($draftB->id)));
        $payroll->setStatus($draftB->id, "final");
        $this->assertSame("final", $payroll->findPeriod($draftB->id)?->status);

        $this->assertValidation(
            fn () => $this->service->create($employee->id, "non_shift", $staleDate . " 08:00:00", $staleDate . " 17:00:00", "Revisi setelah final"),
            "sudah masuk periode penggajian final"
        );

        $missingDate = $this->pastDate(8);
        $newDate = $this->pastDate(7);
        $insert = self::$pdo->prepare(
            "INSERT INTO attendances (employee_id, attendance_date, shift, clock_in_at, clock_out_at, status) VALUES (?, ?, 'non_shift', ?, ?, 'hadir')"
        );
        $insert->execute([$employee->id, $missingDate, $missingDate . " 07:50:00", $missingDate . " 17:00:00"]);
        $draftC = $payroll->generate($missingDate, $newDate, $this->adminId());
        $this->assertSame([], $this->finalizeIssuesFor($draftC));

        self::$pdo->prepare("DELETE FROM attendances WHERE employee_id = ? AND attendance_date = ?")
            ->execute([$employee->id, $missingDate]);
        $insert->execute([$employee->id, $newDate, $newDate . " 07:50:00", $newDate . " 17:00:00"]);
        $staleC = implode(" ", $this->finalizeIssuesFor($draftC));
        $this->assertStringContainsString($missingDate, $staleC);
        $this->assertStringContainsString($newDate, $staleC);
        $this->assertStringContainsString("2 hari", $staleC);

        $this->loginAs($this->adminUser());
        $payrollHtml = $this->visit("/payroll/" . $draftC->id);
        $this->assertStringContainsString("Generate Ulang Draft", $payrollHtml);
        $this->assertStringContainsString("/attendance-revisions", $payrollHtml);
    }

    public function testWebFlowRbacBadgesAndHistoryShortcut(): void
    {
        [$user1, $employee1] = $this->employeeWithUser("rev.web1@local.test", "Revisi Web Satu");
        [$user2, $employee2] = $this->employeeWithUser("rev.web2@local.test", "Revisi Web Dua");
        $date1 = $this->pastDate(10);
        $date2 = $this->pastDate(11);
        $this->createAttendance($employee1, $date1);
        $this->createAttendance($employee2, $date2);

        $this->loginAs($user1);
        $_GET = ["date" => $date1];
        View::resetJson();
        ob_start();
        try {
            Router::dispatch("/attendance-revisions/create", "GET");
        } finally {
            $formHtml = (string) ob_get_clean();
        }
        $_GET = [];
        $this->assertStringContainsString("Form Revisi Absensi", $formHtml);
        $this->assertStringContainsString('value="' . $date1 . 'T07:50"', $formHtml);

        $this->post("/attendance-revisions", [
            "shift" => "non_shift",
            "clock_in_at" => $date1 . "T07:50",
            "clock_out_at" => $date1 . "T17:05",
            "reason" => "Lupa clock out dinas user satu",
        ]);
        $this->assertSame("/attendance-revisions", View::$lastRedirect);
        $revision1 = (new AttendanceRepository(self::$pdo))->findByEmployeeDate($employee1->id, $date1);
        $this->assertNotNull($revision1);
        $row1 = self::$pdo->query("SELECT * FROM attendance_revisions WHERE employee_id = " . $employee1->id)->fetch();
        $this->assertNotFalse($row1);
        $this->assertSame("pending", $row1["status"]);

        $revision2 = $this->service->create(
            $employee2->id,
            "non_shift",
            $date2 . " 07:55:00",
            $date2 . " 17:15:00",
            "Lupa clock out dinas user dua"
        );

        $this->loginAs($user1);
        $ownList = $this->visit("/attendance-revisions");
        $this->assertStringContainsString("Lupa clock out dinas user satu", $ownList);
        $this->assertStringNotContainsString("Lupa clock out dinas user dua", $ownList);
        $this->assertStringNotContainsString("/attendance-revisions/" . $revision2->id . "/approve", $ownList);

        $revision3 = $this->service->create(
            $employee2->id,
            "non_shift",
            $this->pastDate(12) . " 07:55:00",
            $this->pastDate(12) . " 17:15:00",
            "Lupa clock out dinas user tiga"
        );
        $forbidden = $this->post("/attendance-revisions/" . $revision3->id . "/approve", ["note" => "Coba"]);
        $this->assertStringContainsString("403", $forbidden);
        $this->assertStringContainsString("tidak memiliki izin", $forbidden);
        $this->assertSame("pending", $this->service->findById($revision2->id)?->status);

        $history = $this->visit("/attendances");
        $this->assertStringContainsString("/attendance-revisions/create?date=" . $date1, $history);
        $this->assertStringNotContainsString("/attendance-revisions/create?date=" . $date2, $history);

        $admin = $this->adminUser();
        $this->loginAs($admin);
        $adminList = $this->visit("/attendance-revisions");
        $this->assertStringContainsString("Lupa clock out dinas user satu", $adminList);
        $this->assertStringContainsString("Lupa clock out dinas user dua", $adminList);
        $this->assertStringContainsString("/attendance-revisions/" . (int) $row1["id"] . "/approve", $adminList);
        $this->assertSame("2", $this->tileBadge($this->visit("/"), "Revisi"));

        $this->post("/attendance-revisions/" . (int) $row1["id"] . "/approve", ["note" => "Disetujui via web"]);
        $this->assertSame("/attendance-revisions", View::$lastRedirect);
        $this->assertSame("approved", $this->service->findById((int) $row1["id"])?->status);
        $this->assertSame("1", $this->tileBadge($this->visit("/"), "Revisi"));

        $this->post("/attendance-revisions/" . $revision2->id . "/reject", ["note" => "Tidak sesuai"]);
        $this->assertSame("rejected", $this->service->findById($revision2->id)?->status);
        $this->assertNull($this->tileBadge($this->visit("/"), "Revisi"));

        $this->loginAs($user1);
        $this->assertSame("1", $this->tileBadge($this->visit("/"), "Revisi"));
        $this->visit("/attendance-revisions");
        $this->assertNull($this->tileBadge($this->visit("/"), "Revisi"));

        $updated = (new AttendanceRepository(self::$pdo))->findByEmployeeDate($employee1->id, $date1);
        $this->assertSame($date1 . " 17:05:00", $updated?->clockOutAt);
        $this->assertStringContainsString("Revisi #" . (int) $row1["id"], (string) $updated?->notes);
    }

    private function tileBadge(string $html, string $label): ?string
    {
        $pattern = '#<a class="menu-tile" href="([^"]+)">(.*?)</a>#s';
        if (preg_match_all($pattern, $html, $matches, PREG_SET_ORDER) === false) {
            return null;
        }
        foreach ($matches as $match) {
            if (!str_contains($match[2], ">" . $label . "<")) {
                continue;
            }
            if (preg_match('#nav-count-badge">([^<]+)<#', $match[2], $badge) === 1) {
                return $badge[1];
            }

            return null;
        }

        return null;
    }

    public function testApiListScopeCreateApproveAndOpenApiSpec(): void
    {
        $admin = $this->adminUser();
        [$user, $employee] = $this->employeeWithUser("rev.api@local.test", "Revisi API");
        $employee2 = $this->createEmployee(["name" => "Karyawan Lain Revisi", "category" => "harian"]);
        $date = $this->pastDate(2);

        $userKey = $this->createApiKey($user->id, ["revision.view", "revision.create"]);
        $adminKey = $this->createApiKey($admin->id, ["revision.view", "revision.approve"]);

        $this->apiAuth($userKey, "revision.create");
        ApiController::$rawBody = json_encode([
            "shift" => "non_shift",
            "clock_in_at" => $date . " 08:05:00",
            "clock_out_at" => $date . " 17:05:00",
            "reason" => "Revisi lewat API",
        ], JSON_UNESCAPED_UNICODE);
        $created = $this->callApi(fn (ApiAttendanceRevisionController $c) => $c->store());
        $this->assertSame(201, $created["status"]);
        $this->assertTrue($created["json"]["success"]);
        $revisionId = (int) $created["json"]["data"]["id"];
        $this->assertSame("pending", $created["json"]["data"]["status"]);
        $this->assertSame("non_shift", $created["json"]["data"]["shift"]);
        $this->assertSame($date, $created["json"]["data"]["attendance_date"]);

        $this->service->create($employee2->id, "non_shift", $date . " 08:00:00", $date . " 17:00:00", "Milik karyawan lain");

        $this->apiAuth($userKey, "revision.view");
        $listUser = $this->callApi(fn (ApiAttendanceRevisionController $c) => $c->index());
        $this->assertSame(200, $listUser["status"]);
        $this->assertCount(1, $listUser["json"]["data"]);
        $this->assertSame($revisionId, $listUser["json"]["data"][0]["id"]);

        $this->apiAuth($adminKey, "revision.view");
        $listAdmin = $this->callApi(fn (ApiAttendanceRevisionController $c) => $c->index());
        $this->assertCount(2, $listAdmin["json"]["data"]);

        $this->apiAuth($userKey, "revision.create");
        $selfApprove = $this->callApi(fn (ApiAttendanceRevisionController $c) => $c->approve((string) $revisionId));
        $this->assertSame("pending", $this->service->findById($revisionId)?->status);
        $this->assertFalse($selfApprove["json"]["success"] ?? false);

        $this->apiAuth($adminKey, "revision.approve");
        ApiController::$rawBody = json_encode(["note" => "OK via API"]);
        $approved = $this->callApi(fn (ApiAttendanceRevisionController $c) => $c->approve((string) $revisionId));
        $this->assertSame(200, $approved["status"]);
        $this->assertTrue($approved["json"]["success"]);
        $this->assertSame("approved", $approved["json"]["data"]["status"]);
        $this->assertSame("OK via API", $approved["json"]["data"]["review_note"]);

        $this->apiAuth($adminKey, "revision.approve");
        $rejectOwn = $this->callApi(fn (ApiAttendanceRevisionController $c) => $c->reject((string) $revisionId));
        $this->assertFalse($rejectOwn["json"]["success"] ?? false);

        View::resetJson();
        (new DocsController())->spec();
        $spec = View::$lastJson;
        $this->assertIsArray($spec);
        $this->assertArrayHasKey("/api/v1/attendance-revisions", $spec["paths"]);
        $this->assertArrayHasKey("/api/v1/attendance-revisions/{id}/approve", $spec["paths"]);
        $this->assertArrayHasKey("/api/v1/attendance-revisions/{id}/reject", $spec["paths"]);
        $input = $spec["components"]["schemas"]["AttendanceRevisionInput"]["properties"];
        $this->assertArrayHasKey("shift", $input);
        $this->assertArrayHasKey("clock_in_at", $input);
        $this->assertArrayHasKey("clock_out_at", $input);
        $this->assertArrayHasKey("reason", $input);
        $this->assertSame(
            ["non_shift", "shift_1", "shift_2", "shift_3", "wfa"],
            $input["shift"]["enum"]
        );
        $revisionSchema = $spec["components"]["schemas"]["AttendanceRevision"]["properties"];
        $this->assertArrayHasKey("attendance_date", $revisionSchema);
        $this->assertArrayHasKey("previous_status", $revisionSchema);
    }
}
