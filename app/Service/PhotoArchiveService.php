<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Programmerkeren\AbsensiOnline\App\Image;
use Programmerkeren\AbsensiOnline\App\Logging;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\AttendanceRepository;
use Programmerkeren\AbsensiOnline\Repository\SettingRepository;

class PhotoArchiveService
{
    public const DEFAULT_DAYS = 90;
    public const MIN_DAYS = 7;
    public const MAX_DAYS = 3650;

    private const PHOTO_PATH_PATTERN = '~^attendance/[A-Za-z0-9._-]+$~';
    private const MAX_CONSECUTIVE_FAILURES = 5;
    private const AUTO_BATCH_LIMIT = 50;
    private const AUTO_TIME_BUDGET = 10.0;

    private PDO $pdo;
    private AttendanceRepository $repository;
    private SettingRepository $settings;
    private ?B2Client $client;

    public function __construct(?PDO $pdo = null, ?B2Client $client = null)
    {
        $this->pdo = $pdo ?? Database::getConnection(Database::defaultEnv());
        $this->repository = new AttendanceRepository($this->pdo);
        $this->settings = new SettingRepository($this->pdo);
        $this->client = $client;
    }

    public function isEnabled(): bool
    {
        return ($this->settings->get("photo_archive_enabled", "0") ?? "0") === "1";
    }

    public function archiveDays(): int
    {
        $raw = trim((string) ($this->settings->get("photo_archive_days", (string) self::DEFAULT_DAYS) ?? (string) self::DEFAULT_DAYS));
        if (!ctype_digit($raw)) {
            return self::DEFAULT_DAYS;
        }

        return max(self::MIN_DAYS, min(self::MAX_DAYS, (int) $raw));
    }

    public function cutoffDate(?string $today = null): string
    {
        $zone = new DateTimeZone("Asia/Jakarta");
        $reference = $today !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $today)
            ? new DateTimeImmutable($today . " 00:00:00", $zone)
            : new DateTimeImmutable("now", $zone);

        return $reference->modify("-" . $this->archiveDays() . " days")->format("Y-m-d");
    }

    public function isConfigured(): bool
    {
        return B2Client::isConfigured(getB2Config());
    }

    /** @return string[] */
    public function missingConfig(): array
    {
        return b2ConfigMissing(getB2Config());
    }

    public function saveSettings(bool $enabled, mixed $days): void
    {
        $days = is_string($days) ? trim($days) : $days;
        if (!is_int($days) && !(is_string($days) && ctype_digit($days))) {
            throw new ValidationException("Masa arsip harus berupa angka hari");
        }
        $days = (int) $days;
        if ($days < self::MIN_DAYS || $days > self::MAX_DAYS) {
            throw new ValidationException(
                "Masa arsip harus antara " . self::MIN_DAYS . " dan " . self::MAX_DAYS . " hari"
            );
        }

        if ($enabled) {
            $missing = $this->missingConfig();
            if ($missing !== []) {
                throw new ValidationException(
                    "Lengkapi kredensial B2 di .env sebelum mengaktifkan arsip foto: " . implode(", ", $missing)
                );
            }
        }

        $this->settings->set("photo_archive_enabled", $enabled ? "1" : "0");
        $this->settings->set("photo_archive_days", (string) $days);
    }

    /**
     * @return array{enabled:bool,configured:bool,attempted:int,archived:int,failed:int,missing_local:int,aborted:bool,errors:string[]}
     */
    public function runBatch(int $maxFiles = 50, float $timeBudgetSeconds = 10.0, ?string $today = null): array
    {
        $result = [
            "enabled" => $this->isEnabled(),
            "configured" => $this->isConfigured(),
            "attempted" => 0,
            "archived" => 0,
            "failed" => 0,
            "missing_local" => 0,
            "aborted" => false,
            "errors" => [],
        ];

        if (!$result["enabled"]) {
            throw new ValidationException("Arsip foto ke B2 belum diaktifkan");
        }
        if (!$result["configured"]) {
            $missing = $this->missingConfig();
            throw new ValidationException(
                "Kredensial B2 belum lengkap di .env: " . implode(", ", $missing)
            );
        }

        $maxFiles = max(1, $maxFiles);
        $deadline = microtime(true) + max(0.1, $timeBudgetSeconds);
        $cutoff = $this->cutoffDate($today);
        $rows = $this->repository->findArchiveCandidates($cutoff, $maxFiles);
        $client = $this->client();
        $consecutiveFailures = 0;

        foreach ($rows as $row) {
            $sides = [
                "in" => [
                    "photo" => $row["clock_in_photo"] ?? null,
                    "cloud_at" => $row["clock_in_cloud_at"] ?? null,
                ],
                "out" => [
                    "photo" => $row["clock_out_photo"] ?? null,
                    "cloud_at" => $row["clock_out_cloud_at"] ?? null,
                ],
            ];

            foreach ($sides as $side => $info) {
                $photoPath = $info["photo"];
                if (!is_string($photoPath) || $photoPath === "" || $info["cloud_at"] !== null) {
                    continue;
                }
                if ($result["attempted"] >= $maxFiles) {
                    $result["aborted"] = true;

                    return $result;
                }
                if (microtime(true) >= $deadline) {
                    $result["aborted"] = true;

                    return $result;
                }

                $result["attempted"]++;
                $attendanceId = (int) $row["id"];

                if (!preg_match(self::PHOTO_PATH_PATTERN, $photoPath)) {
                    $result["failed"]++;
                    $consecutiveFailures++;
                    $result["errors"][] = "Absensi #" . $attendanceId . " (" . $side . "): path foto tidak valid";
                    if ($consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                        $result["aborted"] = true;

                        return $result;
                    }
                    continue;
                }

                $localPath = rtrim(UPLOAD_PATH, "/") . "/" . $photoPath;
                if (!is_file($localPath)) {
                    $result["missing_local"]++;
                    Logging::get("backup")->warning("File foto absensi tidak ditemukan saat arsip", [
                        "attendance_id" => $attendanceId,
                        "side" => $side,
                        "path" => $photoPath,
                    ]);
                    $consecutiveFailures = 0;
                    continue;
                }

                try {
                    $client->uploadFile($photoPath, $localPath, Image::mimeForPath($photoPath));
                } catch (\Throwable $exception) {
                    $result["failed"]++;
                    $consecutiveFailures++;
                    $result["errors"][] = "Absensi #" . $attendanceId . " (" . $side . "): " . $exception->getMessage();
                    Logging::get("backup")->warning("Upload arsip foto ke B2 gagal", [
                        "attendance_id" => $attendanceId,
                        "side" => $side,
                        "path" => $photoPath,
                        "error" => $exception->getMessage(),
                    ]);
                    if ($consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                        $result["aborted"] = true;

                        return $result;
                    }
                    continue;
                }

                $archivedAt = (new DateTimeImmutable("now", new DateTimeZone("Asia/Jakarta")))->format("Y-m-d H:i:s");
                if (!$this->repository->markPhotoCloudArchived($attendanceId, $side, $photoPath, $archivedAt)) {
                    $result["failed"]++;
                    $consecutiveFailures++;
                    $result["errors"][] = "Absensi #" . $attendanceId . " (" . $side . "): gagal menandai arsip di database";
                    Logging::get("backup")->warning("Gagal menandai arsip foto di database", [
                        "attendance_id" => $attendanceId,
                        "side" => $side,
                        "path" => $photoPath,
                    ]);
                    if ($consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                        $result["aborted"] = true;

                        return $result;
                    }
                    continue;
                }

                $consecutiveFailures = 0;
                $result["archived"]++;
                if (!@unlink($localPath)) {
                    Logging::get("backup")->warning("Foto arsip berhasil diunggah tetapi file lokal gagal dihapus", [
                        "attendance_id" => $attendanceId,
                        "side" => $side,
                        "path" => $photoPath,
                    ]);
                }
            }
        }

        return $result;
    }

    public function maybeAutoArchive(): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $lastRun = (int) ($this->settings->get("photo_archive_last_run", "0") ?? "0");
        $midnight = (new DateTimeImmutable("midnight", new DateTimeZone("Asia/Jakarta")))->getTimestamp();
        if ($lastRun >= $midnight) {
            return;
        }

        $lockFile = tempnam(sys_get_temp_dir(), "absarchive_");
        if ($lockFile === false) {
            return;
        }
        $lock = fopen($lockFile, "w");
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            @unlink($lockFile);

            return;
        }

        try {
            if (!$this->isConfigured()) {
                Logging::get("backup")->warning("Arsip foto B2 dilewati: kredensial belum lengkap", [
                    "missing" => $this->missingConfig(),
                ]);
                $this->settings->set("photo_archive_last_run", (string) time());

                return;
            }

            $stats = $this->runBatch(self::AUTO_BATCH_LIMIT, self::AUTO_TIME_BUDGET);
            $this->settings->set("photo_archive_last_run", (string) time());
            Logging::get("backup")->info("Arsip foto B2 otomatis dijalankan", $stats);
        } catch (\Throwable $exception) {
            Logging::get("backup")->error("Arsip foto B2 otomatis gagal", ["error" => $exception->getMessage()]);
            try {
                $this->settings->set("photo_archive_last_run", (string) time());
            } catch (\Throwable) {
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
            @unlink($lockFile);
        }
    }

    /**
     * @return array{enabled:bool,configured:bool,missing:string[],days:int,cutoff:string,last_run:int,pending:int,archived:int}
     */
    public function statistics(?string $today = null): array
    {
        $cutoff = $this->cutoffDate($today);

        return [
            "enabled" => $this->isEnabled(),
            "configured" => $this->isConfigured(),
            "missing" => $this->missingConfig(),
            "days" => $this->archiveDays(),
            "cutoff" => $cutoff,
            "last_run" => (int) ($this->settings->get("photo_archive_last_run", "0") ?? "0"),
            "pending" => $this->repository->countPendingArchivePhotos($cutoff),
            "archived" => $this->repository->countArchivedPhotos(),
        ];
    }

    private function client(): B2Client
    {
        if ($this->client !== null) {
            return $this->client;
        }
        $this->client = new B2Client(getB2Config());

        return $this->client;
    }
}
