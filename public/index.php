<?php

declare(strict_types=1);

require __DIR__ . "/../vendor/autoload.php";

use Programmerkeren\AbsensiOnline\App\Logging;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Service\BackupService;
use Programmerkeren\AbsensiOnline\Service\PhotoArchiveService;

// Self-heal: migrate schema + seed master data + permissions (aman untuk update file-only di hosting).
try {
    require_once __DIR__ . "/../scripts/seed.php";
    $pdo = Database::getConnection("prod");
    migrateSchema($pdo);
    seedMasterData($pdo);
    seedPermissions($pdo);
    seedAdminUser($pdo);
    backfillEmployeesForUsers($pdo);
} catch (\Throwable $exception) {
    Logging::get("app")->error("Boot self-heal gagal", ["message" => $exception->getMessage()]);
}

// Arsip foto absensi ke Backblaze B2 (lazy harian, maks 50 file / 10 detik per siklus).
try {
    (new PhotoArchiveService())->maybeAutoArchive();
} catch (\Throwable $exception) {
    Logging::get("backup")->error("Arsip foto B2 otomatis gagal", ["message" => $exception->getMessage()]);
}

// Backup otomatis harian (lazy, saat ada request).
try {
    (new BackupService())->maybeAutoBackup();
} catch (\Throwable $exception) {
    Logging::get("backup")->error("Auto backup gagal", ["message" => $exception->getMessage()]);
}

require __DIR__ . "/../app/routes.php";
