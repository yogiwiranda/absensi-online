<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\B2Client;
use Programmerkeren\AbsensiOnline\Service\BackupService;
use Programmerkeren\AbsensiOnline\Service\PhotoArchiveService;
use Programmerkeren\AbsensiOnline\Service\SessionService;
use Programmerkeren\AbsensiOnline\Service\SettingService;

class BackupController
{
    public function index(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $settings = new SettingService($pdo);
        $autoEnabled = ($settings->get("backup_auto_enabled", "1") ?? "1") === "1";

        View::render("Backup/index", [
            "pageTitle" => "Backup & Restore",
            "user" => $user,
            "backups" => (new BackupService($pdo))->list(),
            "autoEnabled" => $autoEnabled,
            "lastRun" => (int) ($settings->get("backup_last_run", "0") ?? "0"),
            "archive" => (new PhotoArchiveService($pdo))->statistics(),
        ]);
    }

    public function run(): void
    {
        try {
            $file = (new BackupService())->run();
            Flasher::flash("Backup berhasil dibuat: " . $file, "success");
        } catch (\Throwable $exception) {
            Flasher::flash("Backup gagal: " . $exception->getMessage(), "danger");
        }

        View::redirect("/settings/backup");
    }

    public function restore(): void
    {
        $filename = (string) ($_POST["filename"] ?? "");

        try {
            (new BackupService())->restore($filename);
            Flasher::flash("Restore database berhasil dijalankan.", "success");
        } catch (\Throwable $exception) {
            Flasher::flash("Restore gagal: " . $exception->getMessage(), "danger");
        }

        View::redirect("/settings/backup");
    }

    public function delete(): void
    {
        try {
            (new BackupService())->delete((string) ($_POST["filename"] ?? ""));
            Flasher::flash("File backup berhasil dihapus.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/settings/backup");
    }

    public function toggleAuto(): void
    {
        $settings = new SettingService();
        $current = ($settings->get("backup_auto_enabled", "1") ?? "1") === "1";
        $settings->set("backup_auto_enabled", $current ? "0" : "1");
        Flasher::flash("Backup otomatis harian " . ($current ? "dinonaktifkan" : "diaktifkan") . ".", "success");
        View::redirect("/settings/backup");
    }

    public function saveArchiveSettings(): void
    {
        $enabled = (string) ($_POST["photo_archive_enabled"] ?? "") === "1";
        $days = $_POST["photo_archive_days"] ?? "";

        try {
            (new PhotoArchiveService())->saveSettings($enabled, $days);
            Flasher::flash(
                "Pengaturan arsip foto disimpan (" . ($enabled ? "aktif" : "nonaktif") . ", lebih dari " . (int) $days . " hari).",
                "success"
            );
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        } catch (\Throwable $exception) {
            Flasher::flash("Gagal menyimpan pengaturan arsip foto: " . $exception->getMessage(), "danger");
        }

        View::redirect("/settings/backup");
    }

    public function testArchiveConnection(): void
    {
        try {
            $result = (new B2Client(getB2Config()))->testConnection();
            Flasher::flash(
                "Koneksi B2 berhasil (bucket: " . $result["bucket_name"] . ").",
                "success"
            );
        } catch (\Throwable $exception) {
            Flasher::flash("Tes koneksi B2 gagal: " . $exception->getMessage(), "danger");
        }

        View::redirect("/settings/backup");
    }

    public function runArchive(): void
    {
        try {
            $stats = (new PhotoArchiveService())->runBatch(50, 15.0);
            $message = "Arsip foto: " . $stats["archived"] . " berhasil, " . $stats["failed"] . " gagal, "
                . $stats["missing_local"] . " file lokal hilang.";
            if ($stats["aborted"]) {
                $message .= " Dihentikan lebih awal (batas waktu/file/gagal beruntun).";
            }
            if ($stats["errors"] !== []) {
                $message .= " Error pertama: " . $stats["errors"][0];
            }
            Flasher::flash($message, $stats["failed"] > 0 || $stats["missing_local"] > 0 ? "warning" : "success");
        } catch (\Throwable $exception) {
            Flasher::flash("Arsip foto gagal: " . $exception->getMessage(), "danger");
        }

        View::redirect("/settings/backup");
    }
}
