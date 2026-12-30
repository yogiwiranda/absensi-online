<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Programmerkeren\AbsensiOnline\App\Image;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Repository\UserRepository;
use Programmerkeren\AbsensiOnline\Service\EmployeeService;

abstract class TestCase extends BaseTestCase
{
    protected static PDO $pdo;
    private static int $nipSequence = 0;

    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . "/../scripts/seed.php";
        self::$pdo = Database::freshConnection("test");
        migrateSchema(self::$pdo);
        seedMasterData(self::$pdo);
        seedPermissions(self::$pdo);
        seedAdminUser(self::$pdo);
    }

    protected function setUp(): void
    {
        $this->wipe();
        $_COOKIE = [];
        $_POST = [];
        unset($_SERVER["HTTP_X_API_KEY"], $_SERVER["PATH_INFO"], $_SERVER["REQUEST_URI"], $_SERVER["REQUEST_METHOD"]);
    }

    protected function wipe(): void
    {
        $this->deleteAttendancePhotos();
        $this->deleteBrandingLogo();

        foreach ([
            "DELETE FROM daily_payslips",
            "DELETE FROM payroll_periods",
            "DELETE FROM overtime_requests",
            "DELETE FROM leave_requests",
            "DELETE FROM attendance_revisions",
            "DELETE FROM attendances",
            "DELETE FROM daily_wages",
            "DELETE FROM employees",
            "DELETE FROM divisions",
            "DELETE FROM api_clients",
            "DELETE FROM login_attempts",
            "DELETE FROM sessions",
            "DELETE FROM users WHERE email <> 'admin@local.com'",
            "DELETE FROM role_permissions",
            "DELETE FROM app_settings",
        ] as $sql) {
            self::$pdo->exec($sql);
        }

        seedMasterData(self::$pdo);
        seedPermissions(self::$pdo);
    }

    protected function tearDown(): void
    {
        $this->deleteAttendancePhotos();
        $this->deleteBrandingLogo();
        parent::tearDown();
    }

    private function deleteBrandingLogo(): void
    {
        $logo = rtrim(UPLOAD_PATH, "/") . "/branding/company-logo.webp";
        if (is_file($logo)) {
            @unlink($logo);
        }
    }

    private function deleteAttendancePhotos(): void
    {
        $rows = self::$pdo->query("SELECT clock_in_photo, clock_out_photo FROM attendances")
            ->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            foreach ($row as $path) {
                if (is_string($path) && $path !== "") {
                    Image::delete($path);
                }
            }
        }
    }

    protected function defaultDivisionId(): int
    {
        return (int) self::$pdo->query(
            "SELECT id FROM divisions ORDER BY (name = 'Umum') DESC, id ASC LIMIT 1"
        )->fetchColumn();
    }

    protected function adminId(): int
    {
        return (int) self::$pdo->query("SELECT id FROM users WHERE email = 'admin@local.com'")->fetchColumn();
    }

    protected function adminUser(): User
    {
        $user = (new UserRepository(self::$pdo))->findByEmail("admin@local.com");
        $this->assertNotNull($user);
        /** @var User $user */
        return $user;
    }

    protected function createUser(string $email, string $role = "user", bool $active = true, string $name = "User Test"): User
    {
        $hash = password_hash("rahasia123", PASSWORD_DEFAULT);

        return (new UserRepository(self::$pdo))->create($name, $email, $hash, $role, $active);
    }

    protected function photoDataUrl(): string
    {
        return "data:image/jpeg;base64,/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=";
    }

    /** @param array<string,mixed> $overrides */
    protected function createEmployee(array $overrides = []): Employee
    {
        self::$nipSequence++;
        $input = array_merge([
            "name" => "Karyawan Test",
            "nip" => "TST" . str_pad((string) self::$nipSequence, 4, "0", STR_PAD_LEFT),
            "category" => "harian",
            "division_id" => (string) $this->defaultDivisionId(),
            "position" => "Operator",
            "phone" => "08123456789",
            "join_date" => "2026-01-01",
            "user_id" => "",
            "is_active" => true,
        ], $overrides);

        return (new EmployeeService(self::$pdo))->create($input);
    }

    protected function futureDate(int $daysFromToday = 1): string
    {
        return (new DateTimeImmutable("now", new DateTimeZone("Asia/Jakarta")))
            ->modify("+" . $daysFromToday . " day")
            ->format("Y-m-d");
    }

    protected function todayWib(): string
    {
        return (new DateTimeImmutable("now", new DateTimeZone("Asia/Jakarta")))->format("Y-m-d");
    }
}
