<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\App\Image;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;

final class ImageWebpTest extends TestCase
{
    /** @var string[] */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $path) {
            Image::delete($path);
        }
        $this->files = [];
        parent::tearDown();
    }

    private function directory(): string
    {
        return rtrim(UPLOAD_PATH, "/") . "/attendance";
    }

    private function imageDataUrl(int $width, int $height, string $format = "jpeg"): string
    {
        $image = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($image);
        $background = imagecolorallocate($image, 20, 110, 190);
        imagefilledrectangle($image, 0, 0, $width, $height, $background);

        ob_start();
        if ($format === "png") {
            imagepng($image);
        } else {
            imagejpeg($image, null, 90);
        }
        $binary = (string) ob_get_clean();
        imagedestroy($image);

        $mime = $format === "png" ? "image/png" : "image/jpeg";

        return "data:" . $mime . ";base64," . base64_encode($binary);
    }

    public function testSmallPhotoIsConvertedToWebpWithoutUpscaling(): void
    {
        $filename = Image::fromDataUrl($this->photoDataUrl(), $this->directory());
        $this->files[] = "attendance/" . $filename;

        $this->assertStringEndsWith(".webp", $filename);
        $full = $this->directory() . "/" . $filename;
        $this->assertFileExists($full);

        $info = getimagesize($full);
        $this->assertIsArray($info);
        $this->assertSame("image/webp", $info["mime"]);
        $this->assertSame(1, $info[0]);
        $this->assertSame(1, $info[1]);
    }

    public function testLargePhotoIsResizedToMax1280KeepingAspectRatio(): void
    {
        $filename = Image::fromDataUrl($this->imageDataUrl(2000, 1000), $this->directory());
        $this->files[] = "attendance/" . $filename;

        $full = $this->directory() . "/" . $filename;
        $info = getimagesize($full);
        $this->assertIsArray($info);
        $this->assertSame("image/webp", $info["mime"]);
        $this->assertSame(1280, $info[0]);
        $this->assertSame(640, $info[1]);
    }

    public function testPortraitPngIsConvertedToWebpWithScaledHeight(): void
    {
        $filename = Image::fromDataUrl($this->imageDataUrl(960, 1600, "png"), $this->directory());
        $this->files[] = "attendance/" . $filename;

        $full = $this->directory() . "/" . $filename;
        $info = getimagesize($full);
        $this->assertIsArray($info);
        $this->assertSame("image/webp", $info["mime"]);
        $this->assertSame(768, $info[0]);
        $this->assertSame(1280, $info[1]);
    }

    public function testPhotoExceedingMaxPixelsIsRejectedBeforeDecode(): void
    {
        $ihdr = pack("NNCCCCC", 6000, 5000, 8, 2, 0, 0, 0);
        $png = "\x89PNG\r\n\x1a\n"
            . pack("N", strlen($ihdr)) . "IHDR" . $ihdr . pack("N", crc32("IHDR" . $ihdr))
            . pack("N", 0) . "IEND" . pack("N", crc32("IEND"));
        $dataUrl = "data:image/png;base64," . base64_encode($png);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("Resolusi foto terlalu besar");
        Image::fromDataUrl($dataUrl, $this->directory());
    }

    public function testMimeForPathCoversKnownExtensions(): void
    {
        $this->assertSame("image/webp", Image::mimeForPath("attendance/a.webp"));
        $this->assertSame("image/jpeg", Image::mimeForPath("attendance/a.JPG"));
        $this->assertSame("image/png", Image::mimeForPath("attendance/a.png"));
        $this->assertSame("application/octet-stream", Image::mimeForPath("attendance/a.bin"));
    }
}
