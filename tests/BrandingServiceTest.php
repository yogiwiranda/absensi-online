<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\App\Csrf;
use Programmerkeren\AbsensiOnline\App\Router;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Controller\FaviconController;
use Programmerkeren\AbsensiOnline\Controller\HomeController;
use Programmerkeren\AbsensiOnline\Controller\PermissionController;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Middleware\MustLogin;
use Programmerkeren\AbsensiOnline\Middleware\MustNotLogin;
use Programmerkeren\AbsensiOnline\Middleware\MustPermission;
use Programmerkeren\AbsensiOnline\Repository\AttendanceRepository;
use Programmerkeren\AbsensiOnline\Service\BrandingService;
use Programmerkeren\AbsensiOnline\Service\SessionService;

final class BrandingServiceTest extends TestCase
{
    /** @var string[] */
    private array $tempFiles = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Router::get("/favicon", [FaviconController::class, "show"]);
        Router::get("/login", [HomeController::class, "login"], [MustNotLogin::class]);
        Router::get("/permissions", [PermissionController::class, "index"], [MustLogin::class, [MustPermission::class, "permissions.manage"]]);
        Router::post("/permissions/logo", [PermissionController::class, "uploadLogo"], [MustLogin::class, [MustPermission::class, "permissions.manage"]]);
        Router::post("/permissions/logo/delete", [PermissionController::class, "deleteLogo"], [MustLogin::class, [MustPermission::class, "permissions.manage"]]);
    }

    protected function tearDown(): void
    {
        unset($_FILES);
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];
        parent::tearDown();
    }

    private function logoFullPath(): string
    {
        return rtrim(UPLOAD_PATH, "/") . "/" . BrandingService::RELATIVE_PATH;
    }

    /** @return array{name:string,type:string,tmp_name:string,error:int,size:int} */
    private function imageFile(int $width, int $height, string $format = "png"): array
    {
        $image = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($image);
        $background = imagecolorallocate($image, 20, 110, 190);
        imagefilledrectangle($image, 0, 0, $width, $height, $background);

        $path = tempnam(sys_get_temp_dir(), "logo_");
        $this->assertNotFalse($path);
        $this->tempFiles[] = $path;

        if ($format === "jpeg") {
            imagejpeg($image, $path, 90);
            $mime = "image/jpeg";
            $name = "logo.jpg";
        } else {
            imagepng($image, $path);
            $mime = "image/png";
            $name = "logo.png";
        }
        imagedestroy($image);

        return [
            "name" => $name,
            "type" => $mime,
            "tmp_name" => $path,
            "error" => UPLOAD_ERR_OK,
            "size" => (int) filesize($path),
        ];
    }

    /** @return array{name:string,type:string,tmp_name:string,error:int,size:int} */
    private function invalidFile(): array
    {
        $path = tempnam(sys_get_temp_dir(), "logo_bad_");
        $this->assertNotFalse($path);
        $this->tempFiles[] = $path;
        file_put_contents($path, "bukan file gambar");

        return [
            "name" => "bad.txt",
            "type" => "text/plain",
            "tmp_name" => $path,
            "error" => UPLOAD_ERR_OK,
            "size" => (int) filesize($path),
        ];
    }

    private function uploadValidLogo(): void
    {
        (new BrandingService(self::$pdo))->upload($this->imageFile(64, 64, "png"));
    }

    private function loginAsAdmin(): void
    {
        (new SessionService(self::$pdo))->create($this->adminId());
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

    public function testUploadConvertsLogoToFixedWebpPathAndUpdatesSettingAndFavicon(): void
    {
        $service = new BrandingService(self::$pdo);
        $service->upload($this->imageFile(800, 400, "png"));

        $full = $this->logoFullPath();
        $this->assertFileExists($full);
        $info = getimagesize($full);
        $this->assertIsArray($info);
        $this->assertSame("image/webp", $info["mime"]);
        $this->assertSame(256, $info[0]);
        $this->assertSame(128, $info[1]);
        $this->assertSame($full, $service->logoFullPath());

        $repository = new \Programmerkeren\AbsensiOnline\Repository\SettingRepository(self::$pdo);
        $this->assertSame(BrandingService::RELATIVE_PATH, $repository->get(BrandingService::SETTING_KEY));

        $url = $service->logoUrl();
        $this->assertNotNull($url);
        $this->assertStringStartsWith("/uploads/branding/company-logo.webp?v=", $url);
        $this->assertSame($full, $service->faviconFile()["path"]);
        $this->assertSame("image/webp", $service->faviconFile()["mime"]);
        $this->assertStringStartsWith("/favicon?v=", $service->faviconUrl());
    }

    public function testSmallLogoIsNotUpscaled(): void
    {
        $service = new BrandingService(self::$pdo);
        $service->upload($this->imageFile(40, 20, "jpeg"));

        $info = getimagesize($this->logoFullPath());
        $this->assertIsArray($info);
        $this->assertSame("image/webp", $info["mime"]);
        $this->assertSame(40, $info[0]);
        $this->assertSame(20, $info[1]);
    }

    public function testInvalidUploadKeepsExistingLogoIntact(): void
    {
        $service = new BrandingService(self::$pdo);
        $service->upload($this->imageFile(100, 100));
        $hashBefore = sha1_file($this->logoFullPath());

        try {
            $service->upload($this->invalidFile());
            $this->fail("Upload file bukan gambar seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("Format logo tidak didukung", $exception->getMessage());
        }

        $this->assertFileExists($this->logoFullPath());
        $this->assertSame($hashBefore, sha1_file($this->logoFullPath()));
        $this->assertSame($this->logoFullPath(), $service->logoFullPath());
    }

    public function testOversizedLogoIsRejected(): void
    {
        $file = $this->imageFile(64, 64);
        $file["size"] = BrandingService::MAX_BYTES + 1;

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("Ukuran logo maksimal");
        (new BrandingService(self::$pdo))->upload($file);
    }

    public function testRemoveDeletesLogoAndRestoresDefaultCameraFavicon(): void
    {
        $service = new BrandingService(self::$pdo);
        $service->upload($this->imageFile(64, 64));
        $service->remove();

        $this->assertFileDoesNotExist($this->logoFullPath());
        $this->assertNull($service->logoUrl());
        $favicon = $service->faviconFile();
        $this->assertSame("image/svg+xml", $favicon["mime"]);
        $this->assertStringEndsWith("/public/favicon.svg", str_replace("\\", "/", $favicon["path"]));
        $this->assertFileExists($favicon["path"]);
    }

    public function testBrandingLogoIsNeverAnAttendanceArchiveCandidate(): void
    {
        $this->uploadValidLogo();
        $repository = new AttendanceRepository(self::$pdo);

        $this->assertSame([], $repository->findArchiveCandidates("9999-12-31"));
        $this->assertSame(0, $repository->countPendingArchivePhotos("9999-12-31"));
        $this->assertFileExists($this->logoFullPath());
    }

    public function testPermissionsPageShowsBrandingSectionAndUploadForm(): void
    {
        $this->loginAsAdmin();
        $html = $this->visit("/permissions");

        $this->assertStringContainsString("Logo Perusahaan", $html);
        $this->assertStringContainsString("Belum ada logo", $html);
        $this->assertStringContainsString('action="/permissions/logo"', $html);
        $this->assertStringContainsString('enctype="multipart/form-data"', $html);
        $this->assertStringContainsString('rel="icon" href="/favicon?v=', $html);
    }

    public function testLoginPageUsesCameraDefaultThenCompanyLogoAndFavicon(): void
    {
        $html = $this->visit("/login");
        $this->assertStringContainsString('rel="icon" href="/favicon?v=', $html);
        $this->assertStringContainsString('bg-teal-600', $html);
        $this->assertStringNotContainsString("/uploads/branding/company-logo.webp", $html);

        $this->uploadValidLogo();
        $html = $this->visit("/login");
        $this->assertStringContainsString("/uploads/branding/company-logo.webp", $html);
        $this->assertStringContainsString('rel="icon" href="/favicon?v=', $html);
    }

    public function testUploadAndDeleteLogoRoutesUpdatePageAndFavicon(): void
    {
        $this->loginAsAdmin();

        $_FILES["logo"] = $this->imageFile(400, 200, "png");
        $_POST = ["_csrf" => Csrf::token()];
        $this->visit("/permissions/logo", "POST");
        $this->assertSame("/permissions", View::$lastRedirect);
        $this->assertFileExists($this->logoFullPath());

        $html = $this->visit("/permissions");
        $this->assertStringContainsString("Logo aktif", $html);
        $this->assertStringContainsString("/uploads/branding/company-logo.webp", $html);

        $favicon = $this->visit("/favicon");
        $this->assertStringStartsWith("RIFF", $favicon);
        $this->assertStringContainsString("WEBP", $favicon);

        $_POST = ["_csrf" => Csrf::token()];
        $this->visit("/permissions/logo/delete", "POST");
        $this->assertSame("/permissions", View::$lastRedirect);
        $this->assertFileDoesNotExist($this->logoFullPath());

        $html = $this->visit("/permissions");
        $this->assertStringContainsString("Belum ada logo", $html);
        $favicon = $this->visit("/favicon");
        $this->assertStringContainsString("<svg", $favicon);
    }

    public function testFaviconRouteServesDefaultCameraSvgWhenNoLogo(): void
    {
        $svg = $this->visit("/favicon");
        $this->assertStringContainsString("<svg", $svg);
        $this->assertStringContainsString("viewBox=\"0 0 64 64\"", $svg);
    }
}
