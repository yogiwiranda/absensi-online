<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\App;

use Programmerkeren\AbsensiOnline\Exception\ValidationException;

class Image
{
    private const ALLOWED = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/gif" => "gif",
        "image/webp" => "webp",
    ];

    private const DATA_URL_MIMES = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp",
    ];

    private const MAX_SIDE = 1280;
    private const WEBP_QUALITY = 80;
    private const JPEG_FALLBACK_QUALITY = 78;
    private const MAX_PIXELS = 25_000_000;

    public static function upload(array $file, string $directory, int $maxBytes = 2_000_000): string
    {
        if (($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new ValidationException("File gambar wajib dipilih");
        }
        if (($file["error"] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new ValidationException("Gagal mengunggah gambar");
        }
        if ($file["size"] > $maxBytes) {
            throw new ValidationException("Ukuran gambar maksimal " . round($maxBytes / 1048576, 1) . " MB");
        }

        $mime = mime_content_type($file["tmp_name"]) ?: ($file["type"] ?? "");
        if (!isset(self::ALLOWED[$mime])) {
            throw new ValidationException("Format gambar tidak didukung (JPEG/PNG/GIF/WEBP)");
        }

        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $filename = uniqid("img_", true) . "." . self::ALLOWED[$mime];
        $destination = rtrim($directory, "/") . "/" . $filename;

        if (!move_uploaded_file($file["tmp_name"], $destination)) {
            throw new ValidationException("Gagal menyimpan gambar");
        }

        return $filename;
    }

    public static function hasUpload(?array $file): bool
    {
        return is_array($file) && ($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    }

    public static function fromDataUrl(string $dataUrl, string $directory, int $maxBytes = 2_000_000): string
    {
        $dataUrl = trim($dataUrl);
        if ($dataUrl === "") {
            throw new ValidationException("Foto dari kamera wajib diambil");
        }
        if (!preg_match('/^data:(image\/(?:jpeg|png|webp));base64,([A-Za-z0-9+\/=]+)$/D', $dataUrl, $matches)) {
            throw new ValidationException("Format foto tidak valid (JPEG/PNG/WEBP)");
        }
        if (strlen($matches[2]) > (int) ceil($maxBytes / 3) * 4) {
            throw new ValidationException("Ukuran foto maksimal " . round($maxBytes / 1048576, 1) . " MB");
        }

        $binary = base64_decode($matches[2], true);
        if ($binary === false || $binary === "") {
            throw new ValidationException("Data foto tidak valid");
        }
        if (strlen($binary) > $maxBytes) {
            throw new ValidationException("Ukuran foto maksimal " . round($maxBytes / 1048576, 1) . " MB");
        }

        $info = @getimagesizefromstring($binary);
        $mime = is_array($info) ? ($info["mime"] ?? "") : "";
        if (!isset(self::DATA_URL_MIMES[$mime])) {
            throw new ValidationException("Format foto tidak didukung (JPEG/PNG/WEBP)");
        }

        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);
        if ($width <= 0 || $height <= 0 || ($width * $height) > self::MAX_PIXELS) {
            throw new ValidationException("Resolusi foto terlalu besar (maks 25 MP)");
        }

        if (!function_exists("imagecreatefromstring") || !function_exists("imagejpeg")) {
            throw new ValidationException("Pemrosesan gambar tidak tersedia di server");
        }

        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        $directory = rtrim($directory, "/");

        $source = @imagecreatefromstring($binary);
        if ($source === false) {
            throw new ValidationException("Data foto tidak valid");
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min(1.0, self::MAX_SIDE / max($sourceWidth, $sourceHeight));
        $targetWidth = max(1, (int) round($sourceWidth * $scale));
        $targetHeight = max(1, (int) round($sourceHeight * $scale));

        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($target === false) {
            imagedestroy($source);
            throw new ValidationException("Gagal memproses foto");
        }

        imagealphablending($target, false);
        imagesavealpha($target, true);
        $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
        if ($transparent !== false) {
            imagefill($target, 0, 0, $transparent);
        }
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);
        imagedestroy($source);

        $baseName = uniqid("img_", true);
        $webpSupported = function_exists("imagewebp");
        if ($webpSupported) {
            $webpPath = $directory . "/" . $baseName . ".webp";
            $webpSaved = @imagewebp($target, $webpPath, self::WEBP_QUALITY);
            if ($webpSaved && is_file($webpPath) && (int) @filesize($webpPath) > 0) {
                imagedestroy($target);

                return $baseName . ".webp";
            }
            if (is_file($webpPath)) {
                @unlink($webpPath);
            }
        }

        $jpegFilename = $baseName . ".jpg";
        $jpegPath = $directory . "/" . $jpegFilename;
        $jpegSaved = @imagejpeg($target, $jpegPath, self::JPEG_FALLBACK_QUALITY);
        imagedestroy($target);
        if (!$jpegSaved || !is_file($jpegPath) || (int) @filesize($jpegPath) === 0) {
            if (is_file($jpegPath)) {
                @unlink($jpegPath);
            }
            throw new ValidationException("Gagal menyimpan foto");
        }

        Logging::get("app")->warning("Konversi WebP gagal, foto disimpan sebagai JPEG", ["file" => $jpegFilename]);

        return $jpegFilename;
    }

    public static function uploadAsWebp(
        array $file,
        string $directory,
        string $filename,
        int $maxBytes = 1_000_000,
        int $maxSide = 256,
        int $quality = 80
    ): string {
        if (($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new ValidationException("File logo wajib dipilih");
        }
        if (($file["error"] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new ValidationException("Gagal mengunggah logo");
        }
        if ((int) ($file["size"] ?? 0) > $maxBytes) {
            throw new ValidationException("Ukuran logo maksimal " . round($maxBytes / 1048576, 1) . " MB");
        }

        $tmp = $file["tmp_name"] ?? "";
        if (!is_string($tmp) || $tmp === "" || !is_file($tmp)) {
            throw new ValidationException("Gagal mengunggah logo");
        }
        $binary = @file_get_contents($tmp);
        if ($binary === false || $binary === "") {
            throw new ValidationException("Data logo tidak valid");
        }
        if (strlen($binary) > $maxBytes) {
            throw new ValidationException("Ukuran logo maksimal " . round($maxBytes / 1048576, 1) . " MB");
        }

        $info = @getimagesizefromstring($binary);
        $mime = is_array($info) ? ($info["mime"] ?? "") : "";
        if (!in_array($mime, ["image/jpeg", "image/png", "image/webp"], true)) {
            throw new ValidationException("Format logo tidak didukung (JPEG/PNG/WEBP)");
        }
        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);
        if ($width <= 0 || $height <= 0 || ($width * $height) > self::MAX_PIXELS) {
            throw new ValidationException("Resolusi logo terlalu besar (maks 25 MP)");
        }

        if (!function_exists("imagecreatefromstring") || !function_exists("imagewebp")) {
            throw new ValidationException("Pemrosesan gambar tidak tersedia di server");
        }
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new ValidationException("Gagal menyiapkan folder logo");
        }
        $directory = rtrim($directory, "/");

        $source = @imagecreatefromstring($binary);
        if ($source === false) {
            throw new ValidationException("Data logo tidak valid");
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min(1.0, $maxSide / max($sourceWidth, $sourceHeight));
        $targetWidth = max(1, (int) round($sourceWidth * $scale));
        $targetHeight = max(1, (int) round($sourceHeight * $scale));

        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($target === false) {
            imagedestroy($source);
            throw new ValidationException("Gagal memproses logo");
        }

        imagealphablending($target, false);
        imagesavealpha($target, true);
        $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
        if ($transparent !== false) {
            imagefill($target, 0, 0, $transparent);
        }
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);
        imagedestroy($source);

        $baseName = pathinfo($filename, PATHINFO_FILENAME);
        $finalName = $baseName . ".webp";
        $tempPath = $directory . "/." . $baseName . "-" . bin2hex(random_bytes(6)) . ".webp";
        $saved = @imagewebp($target, $tempPath, $quality);
        imagedestroy($target);
        if (!$saved || !is_file($tempPath) || (int) @filesize($tempPath) === 0) {
            if (is_file($tempPath)) {
                @unlink($tempPath);
            }
            throw new ValidationException("Gagal menyimpan logo");
        }

        $storedInfo = @getimagesize($tempPath);
        if (!is_array($storedInfo) || ($storedInfo["mime"] ?? "") !== "image/webp") {
            @unlink($tempPath);
            throw new ValidationException("Gagal menyimpan logo");
        }

        if (!@rename($tempPath, $directory . "/" . $finalName)) {
            @unlink($tempPath);
            throw new ValidationException("Gagal menyimpan logo");
        }

        return $finalName;
    }

    public static function mimeForPath(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            "jpg", "jpeg" => "image/jpeg",
            "png" => "image/png",
            "gif" => "image/gif",
            "webp" => "image/webp",
            default => "application/octet-stream",
        };
    }

    public static function delete(string $path): void
    {
        $full = UPLOAD_PATH . "/" . ltrim($path, "/");
        if (is_file($full)) {
            @unlink($full);
        }
    }
}
