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

        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $filename = uniqid("img_", true) . "." . self::DATA_URL_MIMES[$mime];
        if (file_put_contents(rtrim($directory, "/") . "/" . $filename, $binary, LOCK_EX) === false) {
            throw new ValidationException("Gagal menyimpan foto");
        }

        return $filename;
    }

    public static function delete(string $path): void
    {
        $full = UPLOAD_PATH . "/" . ltrim($path, "/");
        if (is_file($full)) {
            @unlink($full);
        }
    }
}
