<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\App\Image;
use Programmerkeren\AbsensiOnline\App\Router;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Controller\AttendanceController;
use Programmerkeren\AbsensiOnline\Controller\BackupController;
use Programmerkeren\AbsensiOnline\Domain\Attendance;
use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Middleware\MustLogin;
use Programmerkeren\AbsensiOnline\Middleware\MustPermission;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\B2Client;
use Programmerkeren\AbsensiOnline\Service\PhotoArchiveService;
use Programmerkeren\AbsensiOnline\Service\SessionService;
use Programmerkeren\AbsensiOnline\Service\SettingService;

final class PhotoArchiveTest extends TestCase
{
    private const REFERENCE_DAY = "2026-12-28";

    protected function setUp(): void
    {
        parent::setUp();
        FakeB2AttendanceController::$client = null;
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Router::get("/attendances", [AttendanceController::class, "history"], [MustLogin::class, [MustPermission::class, "attendance.view"]]);
        Router::get("/attendances/(\d+)/photo/(in|out)", [FakeB2AttendanceController::class, "photo"], [MustLogin::class, [MustPermission::class, "attendance.view"]]);
        Router::get("/settings/backup", [BackupController::class, "index"], [MustLogin::class, [MustPermission::class, "backup.manage"]]);
    }

    /**
     * @param array<string,string> $values
     */
    private function withB2Env(array $values, callable $callback): void
    {
        $keys = ["B2_KEY_ID", "B2_APPLICATION_KEY", "B2_BUCKET_NAME", "B2_BUCKET_ID", "B2_AUTH_BASE_URL"];
        $saved = [];
        foreach ($keys as $key) {
            $saved[$key] = array_key_exists($key, $_ENV) ? $_ENV[$key] : null;
        }
        foreach ($keys as $key) {
            $_ENV[$key] = $values[$key] ?? "";
        }

        try {
            $callback();
        } finally {
            foreach ($keys as $key) {
                if ($saved[$key] === null) {
                    unset($_ENV[$key]);
                } else {
                    $_ENV[$key] = $saved[$key];
                }
            }
        }
    }

    /** @return array<string,string> */
    private function configuredEnv(): array
    {
        return [
            "B2_KEY_ID" => "test-key-id",
            "B2_APPLICATION_KEY" => "test-app-key",
            "B2_BUCKET_NAME" => "test-bucket",
            "B2_BUCKET_ID" => "test-bucket-id",
            "B2_AUTH_BASE_URL" => "https://auth.b2.test",
        ];
    }

    private function jsonResponse(int $status, array $data): array
    {
        return [
            "status" => $status,
            "headers" => ["content-type" => "application/json"],
            "body" => json_encode($data, JSON_UNESCAPED_SLASHES),
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $uploads
     * @param callable|null $uploadOverride fn(array<string,mixed>):?array
     */
    private function fakeTransport(array &$uploads, ?callable $uploadOverride = null): callable
    {
        return function (string $method, string $url, array $headers, ?string $body) use (&$uploads, $uploadOverride): array {
            if (str_ends_with($url, "/b2_authorize_account")) {
                return $this->jsonResponse(200, [
                    "authorizationToken" => "auth-token",
                    "apiInfo" => [
                        "storageApi" => [
                            "apiUrl" => "https://api.b2.test",
                            "downloadUrl" => "https://download.b2.test",
                            "allowed" => [
                                "capabilities" => ["listFiles", "readFiles", "shareFiles", "writeFiles"],
                                "buckets" => [],
                            ],
                        ],
                    ],
                ]);
            }
            if (str_ends_with($url, "/b2_get_upload_url")) {
                return $this->jsonResponse(200, [
                    "uploadUrl" => "https://upload.b2.test/upload",
                    "authorizationToken" => "upload-token",
                ]);
            }
            if (str_ends_with($url, "/b2_get_download_authorization")) {
                return $this->jsonResponse(200, ["authorizationToken" => "dl-token"]);
            }
            if (str_contains($url, "upload.b2.test")) {
                $request = ["method" => $method, "url" => $url, "headers" => $headers, "body" => (string) $body];
                if ($uploadOverride !== null) {
                    $override = $uploadOverride($request);
                    if ($override !== null) {
                        return $override;
                    }
                }
                $content = (string) $body;
                $uploads[] = $request + ["sha1" => sha1($content), "length" => strlen($content)];

                return $this->jsonResponse(200, [
                    "fileId" => "file-" . count($uploads),
                    "fileName" => "uploaded",
                    "contentLength" => strlen($content),
                    "contentSha1" => sha1($content),
                ]);
            }

            return $this->jsonResponse(404, ["code" => "not_found", "message" => "Unknown URL " . $url]);
        };
    }

    private function createAttendance(Employee $employee, string $date): Attendance
    {
        $service = new AttendanceService(self::$pdo);
        $service->clockIn($employee->id, -6.2088, 106.8456, $this->photoDataUrl(), $date . " 07:50:00");

        return $service->clockOut($employee->id, -6.2088, 106.8456, $this->photoDataUrl(), $date . " 17:00:00");
    }

    /** @return array{0:float,1:float} */
    private function localFileMeta(string $photoPath): array
    {
        $full = rtrim(UPLOAD_PATH, "/") . "/" . $photoPath;

        return is_file($full) ? [(float) filesize($full), (float) filemtime($full)] : [0.0, 0.0];
    }

    private function uploadKeys(array $uploads): array
    {
        $keys = [];
        foreach ($uploads as $upload) {
            foreach ($upload["headers"] as $header) {
                if (stripos($header, "X-Bz-File-Name:") === 0) {
                    $keys[] = rawurldecode(trim(substr($header, strlen("X-Bz-File-Name:"))));
                }
            }
        }
        sort($keys);

        return $keys;
    }

    public function testDefaultsAndCutoffCalculation(): void
    {
        $service = new PhotoArchiveService(self::$pdo);
        $this->assertFalse($service->isEnabled());
        $this->assertSame(90, $service->archiveDays());
        $this->assertSame("2026-09-29", $service->cutoffDate(self::REFERENCE_DAY));

        $settings = new SettingService(self::$pdo);
        $settings->set("photo_archive_days", "3");
        $this->assertSame(7, $service->archiveDays());
        $settings->set("photo_archive_days", "99999");
        $this->assertSame(3650, $service->archiveDays());
        $settings->set("photo_archive_days", "abc");
        $this->assertSame(90, $service->archiveDays());
    }

    public function testRunBatchRequiresEnabledFlag(): void
    {
        $uploads = [];
        $this->withB2Env($this->configuredEnv(), function () use ($uploads): void {
            $client = new B2Client(getB2Config(), $this->fakeTransport($uploads));
            $service = new PhotoArchiveService(self::$pdo, $client);

            $this->expectException(ValidationException::class);
            $this->expectExceptionMessage("belum diaktifkan");
            $service->runBatch(10, 5.0, self::REFERENCE_DAY);
        });
    }

    public function testOldPhotosAreUploadedThenDeletedLocallyWhileRecentPhotosStay(): void
    {
        $employee = $this->createEmployee();
        $old = $this->createAttendance($employee, "2026-09-28");
        $boundary = $this->createAttendance($employee, "2026-09-29");
        $recent = $this->createAttendance($employee, "2026-12-20");
        $uploads = [];

        $this->withB2Env($this->configuredEnv(), function () use ($old, $boundary, $recent, &$uploads): void {
            $client = new B2Client(getB2Config(), $this->fakeTransport($uploads));
            $service = new PhotoArchiveService(self::$pdo, $client);
            $service->saveSettings(true, 90);

            $stats = $service->runBatch(50, 10.0, self::REFERENCE_DAY);

            $this->assertTrue($stats["enabled"]);
            $this->assertTrue($stats["configured"]);
            $this->assertSame(2, $stats["attempted"]);
            $this->assertSame(2, $stats["archived"]);
            $this->assertSame(0, $stats["failed"]);
            $this->assertSame(0, $stats["missing_local"]);
            $this->assertFalse($stats["aborted"]);
            $this->assertSame([], $stats["errors"]);

            $this->assertCount(2, $uploads);
            $expectedKeys = [$old->clockInPhoto, $old->clockOutPhoto];
            sort($expectedKeys);
            $this->assertSame($expectedKeys, $this->uploadKeys($uploads));

            foreach ($uploads as $upload) {
                $this->assertSame($upload["sha1"], $this->headerValue($upload["headers"], "X-Bz-Content-Sha1"));
                $this->assertSame($upload["length"], strlen($upload["body"]));
                $this->assertSame("image/webp", $this->headerValue($upload["headers"], "Content-Type"));
            }

            $this->assertFileDoesNotExist(rtrim(UPLOAD_PATH, "/") . "/" . $old->clockInPhoto);
            $this->assertFileDoesNotExist(rtrim(UPLOAD_PATH, "/") . "/" . $old->clockOutPhoto);
            $this->assertFileExists(rtrim(UPLOAD_PATH, "/") . "/" . $boundary->clockInPhoto);
            $this->assertFileExists(rtrim(UPLOAD_PATH, "/") . "/" . $recent->clockInPhoto);

            $rows = self::$pdo->query(
                "SELECT id, clock_in_cloud_at, clock_out_cloud_at FROM attendances ORDER BY id ASC"
            )->fetchAll(\PDO::FETCH_ASSOC);
            $byId = array_column($rows, null, "id");
            $this->assertNotNull($byId[$old->id]["clock_in_cloud_at"]);
            $this->assertNotNull($byId[$old->id]["clock_out_cloud_at"]);
            $this->assertNull($byId[$boundary->id]["clock_in_cloud_at"]);
            $this->assertNull($byId[$recent->id]["clock_in_cloud_at"]);

            $statsAfter = $service->statistics(self::REFERENCE_DAY);
            $this->assertSame(2, $statsAfter["archived"]);
            $this->assertSame(0, $statsAfter["pending"]);
        });
    }

    public function testFailedUploadKeepsLocalFileAndAbortsAfterConsecutiveFailures(): void
    {
        $rows = [];
        for ($i = 0; $i < 3; $i++) {
            $employee = $this->createEmployee();
            $rows[] = $this->createAttendance($employee, "2026-09-20");
        }
        $uploads = [];

        $this->withB2Env($this->configuredEnv(), function () use ($rows, &$uploads): void {
            $transport = $this->fakeTransport($uploads, function (): array {
                return $this->jsonResponse(503, ["code" => "service_unavailable", "message" => "storage down"]);
            });
            $client = new B2Client(getB2Config(), $transport);
            $service = new PhotoArchiveService(self::$pdo, $client);
            $service->saveSettings(true, 90);

            $stats = $service->runBatch(50, 10.0, self::REFERENCE_DAY);

            $this->assertSame(5, $stats["attempted"]);
            $this->assertSame(0, $stats["archived"]);
            $this->assertSame(5, $stats["failed"]);
            $this->assertTrue($stats["aborted"]);
            $this->assertCount(5, $stats["errors"]);
            $this->assertStringContainsString("storage down", $stats["errors"][0]);
            $this->assertSame([], $uploads);

            foreach ($rows as $row) {
                $this->assertFileExists(rtrim(UPLOAD_PATH, "/") . "/" . $row->clockInPhoto);
                $this->assertFileExists(rtrim(UPLOAD_PATH, "/") . "/" . $row->clockOutPhoto);
            }
            $archived = (int) self::$pdo->query("SELECT COUNT(*) FROM attendances WHERE clock_in_cloud_at IS NOT NULL OR clock_out_cloud_at IS NOT NULL")->fetchColumn();
            $this->assertSame(0, $archived);
        });
    }

    public function testMissingLocalFileIsReportedWithoutMarkingArchived(): void
    {
        $employee = $this->createEmployee();
        $attendance = $this->createAttendance($employee, "2026-09-20");
        Image::delete((string) $attendance->clockInPhoto);
        $uploads = [];

        $this->withB2Env($this->configuredEnv(), function () use ($attendance, &$uploads): void {
            $client = new B2Client(getB2Config(), $this->fakeTransport($uploads));
            $service = new PhotoArchiveService(self::$pdo, $client);
            $service->saveSettings(true, 90);

            $stats = $service->runBatch(50, 10.0, self::REFERENCE_DAY);

            $this->assertSame(2, $stats["attempted"]);
            $this->assertSame(1, $stats["missing_local"]);
            $this->assertSame(1, $stats["archived"]);
            $this->assertSame(0, $stats["failed"]);
            $this->assertCount(1, $uploads);

            $state = self::$pdo->query(
                "SELECT clock_in_cloud_at, clock_out_cloud_at FROM attendances WHERE id = " . (int) $attendance->id
            )->fetch(\PDO::FETCH_ASSOC);
            $this->assertNull($state["clock_in_cloud_at"]);
            $this->assertNotNull($state["clock_out_cloud_at"]);
            $this->assertFileDoesNotExist(rtrim(UPLOAD_PATH, "/") . "/" . $attendance->clockOutPhoto);
        });
    }

    public function testAutoArchiveRunsOncePerDayAndWaitsForNextDay(): void
    {
        $first = $this->createAttendance($this->createEmployee(), "2026-09-20");
        $uploads = [];

        $this->withB2Env($this->configuredEnv(), function () use ($first, &$uploads): void {
            $client = new B2Client(getB2Config(), $this->fakeTransport($uploads));
            $service = new PhotoArchiveService(self::$pdo, $client);
            $service->saveSettings(true, 90);

            $service->maybeAutoArchive();

            $this->assertCount(2, $uploads);
            $settings = new SettingService(self::$pdo);
            $firstRun = (int) ($settings->get("photo_archive_last_run", "0") ?? "0");
            $this->assertGreaterThan(0, $firstRun);
            $this->assertFileDoesNotExist(rtrim(UPLOAD_PATH, "/") . "/" . $first->clockInPhoto);

            $second = $this->createAttendance($this->createEmployee(), "2026-09-21");
            $service->maybeAutoArchive();

            $this->assertCount(2, $uploads);
            $this->assertSame($firstRun, (int) ($settings->get("photo_archive_last_run", "0") ?? "0"));
            $this->assertFileExists(rtrim(UPLOAD_PATH, "/") . "/" . $second->clockInPhoto);

            $settings->set("photo_archive_last_run", "0");
            $service->maybeAutoArchive();

            $this->assertCount(4, $uploads);
            $this->assertFileDoesNotExist(rtrim(UPLOAD_PATH, "/") . "/" . $second->clockInPhoto);
        });
    }

    public function testAutoArchiveSkipsWhenCredentialsMissing(): void
    {
        $attendance = $this->createAttendance($this->createEmployee(), "2026-09-20");
        $uploads = [];

        $this->withB2Env([], function () use ($attendance, &$uploads): void {
            $settings = new SettingService(self::$pdo);
            $settings->set("photo_archive_enabled", "1");
            $client = new B2Client([
                "key_id" => "x",
                "application_key" => "y",
                "bucket_name" => "z",
                "bucket_id" => "",
                "auth_base_url" => "https://auth.b2.test",
            ], $this->fakeTransport($uploads));
            $service = new PhotoArchiveService(self::$pdo, $client);

            $service->maybeAutoArchive();

            $this->assertSame([], $uploads);
            $this->assertFileExists(rtrim(UPLOAD_PATH, "/") . "/" . $attendance->clockInPhoto);
            $this->assertGreaterThan(0, (int) ($settings->get("photo_archive_last_run", "0") ?? "0"));
        });
    }

    public function testSaveSettingsValidation(): void
    {
        $this->withB2Env([], function (): void {
            $service = new PhotoArchiveService(self::$pdo);

            foreach ([6, 3651, "abc", ""] as $invalid) {
                try {
                    $service->saveSettings(false, $invalid);
                    $this->fail("Masa arsip tidak valid seharusnya ditolak: " . var_export($invalid, true));
                } catch (ValidationException $exception) {
                    $this->assertStringContainsString("Masa arsip", $exception->getMessage());
                }
            }

            $this->expectException(ValidationException::class);
            $this->expectExceptionMessage("B2_KEY_ID");
            $service->saveSettings(true, 90);
        });
    }

    public function testSaveSettingsPersistsDaysAndEnabledWhenConfigured(): void
    {
        $this->withB2Env($this->configuredEnv(), function (): void {
            $service = new PhotoArchiveService(self::$pdo);
            $service->saveSettings(true, "30");

            $settings = new SettingService(self::$pdo);
            $this->assertSame("1", $settings->get("photo_archive_enabled"));
            $this->assertSame("30", $settings->get("photo_archive_days"));

            $service->saveSettings(false, 14);
            $this->assertSame("0", $settings->get("photo_archive_enabled"));
            $this->assertSame("14", $settings->get("photo_archive_days"));
        });
    }

    public function testPhotoRouteEnforcesOwnershipAndServesLocalFile(): void
    {
        $userA = $this->createUser("foto.a@local.test", "user", true, "Foto A");
        $userB = $this->createUser("foto.b@local.test", "user", true, "Foto B");
        $empA = $this->createEmployee(["name" => "Karyawan Foto A", "nip" => "FOTO-A", "user_id" => (string) $userA->id]);
        $this->createEmployee(["name" => "Karyawan Foto B", "nip" => "FOTO-B", "user_id" => (string) $userB->id]);
        $attendance = $this->createAttendance($empA, $this->todayWib());
        $path = "/attendances/" . $attendance->id . "/photo/in";

        $this->loginAs($userA);
        $html = $this->visit("/attendances");
        $this->assertStringContainsString($path, $html);
        $this->assertStringNotContainsString("/uploads/attendance/", $html);

        $binary = $this->visit($path);
        $this->assertStringStartsWith("RIFF", $binary);
        $this->assertSame("WEBP", substr($binary, 8, 4));

        $this->loginAs($userB);
        $forbidden = $this->visit($path);
        $this->assertStringContainsString("403", $forbidden);
        $this->assertStringContainsString("Akses Ditolak", $forbidden);

        $this->loginAs($this->adminUser());
        $adminBinary = $this->visit($path);
        $this->assertSame("WEBP", substr($adminBinary, 8, 4));
    }

    public function testArchivedPhotoRedirectsToSignedB2DownloadUrl(): void
    {
        $user = $this->createUser("foto.arsip@local.test", "user", true, "Foto Arsip");
        $employee = $this->createEmployee(["name" => "Karyawan Arsip", "nip" => "FOTO-ARSIP", "user_id" => (string) $user->id]);
        $attendance = $this->createAttendance($employee, $this->todayWib());
        $photoPath = (string) $attendance->clockInPhoto;
        Image::delete($photoPath);

        self::$pdo->prepare("UPDATE attendances SET clock_in_cloud_at = ? WHERE id = ?")
            ->execute(["2026-12-28 10:00:00", $attendance->id]);

        $uploads = [];
        $this->withB2Env($this->configuredEnv(), function () use ($user, $attendance, $photoPath, &$uploads): void {
            FakeB2AttendanceController::$client = new B2Client(getB2Config(), $this->fakeTransport($uploads));

            $this->loginAs($user);
            View::resetJson();
            ob_start();
            try {
                Router::dispatch("/attendances/" . $attendance->id . "/photo/in", "GET");
            } finally {
                $output = (string) ob_get_clean();
            }

            $this->assertSame("", $output);
            $this->assertNotNull(View::$lastRedirect);
            $expected = "https://download.b2.test/file/test-bucket/attendance/"
                . rawurlencode(basename($photoPath))
                . "?Authorization=dl-token";
            $this->assertSame($expected, View::$lastRedirect);
        });
    }

    public function testArchivedPhotoWithoutB2ConfigReturns404(): void
    {
        $user = $this->createUser("foto.nob2@local.test", "user", true, "Foto No B2");
        $employee = $this->createEmployee(["name" => "Karyawan No B2", "nip" => "FOTO-NOB2", "user_id" => (string) $user->id]);
        $attendance = $this->createAttendance($employee, $this->todayWib());
        Image::delete((string) $attendance->clockInPhoto);
        self::$pdo->prepare("UPDATE attendances SET clock_in_cloud_at = ? WHERE id = ?")
            ->execute(["2026-12-28 10:00:00", $attendance->id]);

        $this->withB2Env([], function () use ($user, $attendance): void {
            $this->loginAs($user);
            $html = $this->visit("/attendances/" . $attendance->id . "/photo/in");
            $this->assertStringContainsString("404", $html);
        });
    }

    public function testBackupPageShowsArchiveSectionAndStats(): void
    {
        $employee = $this->createEmployee();
        $this->createAttendance($employee, "2026-09-20");

        $this->withB2Env([], function (): void {
            $this->loginAs($this->adminUser());
            $html = $this->visit("/settings/backup");

            $this->assertStringContainsString("Arsip Foto Absensi ke Backblaze B2", $html);
            $this->assertStringContainsString("Kredensial B2 belum lengkap di .env", $html);
            $this->assertStringContainsString("B2_KEY_ID", $html);
            $this->assertStringContainsString("Menunggu arsip: 2 foto", $html);
            $this->assertStringContainsString("Sudah diarsipkan: 0 foto", $html);
            $this->assertStringContainsString("Tes Koneksi B2", $html);
            $this->assertStringContainsString("Jalankan Sekarang", $html);
        });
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

    private function headerValue(array $headers, string $name): ?string
    {
        foreach ($headers as $header) {
            if (stripos($header, $name . ":") === 0) {
                return trim(substr($header, strlen($name) + 1));
            }
        }

        return null;
    }
}

final class FakeB2AttendanceController extends AttendanceController
{
    public static ?B2Client $client = null;

    protected function makeB2Client(array $config): B2Client
    {
        return self::$client ?? parent::makeB2Client($config);
    }
}
