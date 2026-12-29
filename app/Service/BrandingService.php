<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use PDO;
use Programmerkeren\AbsensiOnline\App\Image;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Repository\SettingRepository;

class BrandingService
{
    public const SETTING_KEY = "company_logo";
    public const DIRECTORY = "branding";
    public const FILENAME = "company-logo.webp";
    public const RELATIVE_PATH = "branding/company-logo.webp";
    public const MAX_BYTES = 1_000_000;
    public const MAX_SIDE = 256;

    private SettingRepository $settings;

    public function __construct(?PDO $pdo = null)
    {
        $this->settings = new SettingRepository($pdo ?? Database::getConnection(Database::defaultEnv()));
    }

    /** @param array<string,mixed> $file */
    public function upload(array $file): void
    {
        $directory = rtrim(UPLOAD_PATH, "/") . "/" . self::DIRECTORY;
        Image::uploadAsWebp($file, $directory, self::FILENAME, self::MAX_BYTES, self::MAX_SIDE);
        $this->settings->set(self::SETTING_KEY, self::RELATIVE_PATH);
    }

    public function remove(): void
    {
        $full = rtrim(UPLOAD_PATH, "/") . "/" . self::RELATIVE_PATH;
        if (is_file($full)) {
            @unlink($full);
        }
        $this->settings->set(self::SETTING_KEY, "");
    }

    public function logoFullPath(): ?string
    {
        $value = trim((string) ($this->settings->get(self::SETTING_KEY, "") ?? ""));
        if ($value !== self::RELATIVE_PATH) {
            return null;
        }
        $full = rtrim(UPLOAD_PATH, "/") . "/" . self::RELATIVE_PATH;

        return is_file($full) ? $full : null;
    }

    public function logoUrl(): ?string
    {
        $full = $this->logoFullPath();
        if ($full === null) {
            return null;
        }

        return "/uploads/" . self::RELATIVE_PATH . "?v=" . (int) @filemtime($full);
    }

    /** @return array{path:string,mime:string} */
    public function faviconFile(): array
    {
        $logo = $this->logoFullPath();
        if ($logo !== null) {
            return ["path" => $logo, "mime" => "image/webp"];
        }

        return [
            "path" => dirname(__DIR__, 2) . "/public/favicon.svg",
            "mime" => "image/svg+xml",
        ];
    }

    public function faviconUrl(): string
    {
        $file = $this->faviconFile();
        $version = is_file($file["path"]) ? (int) @filemtime($file["path"]) : 0;

        return "/favicon?v=" . $version;
    }
}
