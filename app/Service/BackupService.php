<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Programmerkeren\AbsensiOnline\App\Logging;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\SettingRepository;

class BackupService
{
    private const RETENTION_DAYS = 14;

    private PDO $pdo;
    private SettingRepository $settings;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection(Database::defaultEnv());
        $this->settings = new SettingRepository($this->pdo);
    }

    public static function directory(): string
    {
        $dir = BACKUP_PATH;
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }

    public function run(): string
    {
        $this->pruneOld();
        $filename = $this->writeArchive("backup");
        Logging::get("backup")->info("Backup dibuat", ["file" => $filename]);

        return $filename;
    }

    /** @return array<int,array{name:string,size:int,created_at:string}> */
    public function list(): array
    {
        $this->pruneOld();

        $result = [];
        $files = glob($this->directory() . "/backup-*");
        if ($files === false) {
            return [];
        }

        foreach ($files as $file) {
            $base = basename($file);
            if (preg_match('/^backup-(\d{8})-(\d{6})\.(zip|sql)$/', $base, $m)) {
                $result[] = [
                    "name" => $base,
                    "size" => (int) filesize($file),
                    "created_at" => sprintf(
                        "%s-%s-%s %s:%s:%s",
                        substr($m[1], 0, 4),
                        substr($m[1], 4, 2),
                        substr($m[1], 6, 2),
                        substr($m[2], 0, 2),
                        substr($m[2], 2, 2),
                        substr($m[2], 4, 2)
                    ),
                ];
            }
        }

        usort($result, static fn (array $a, array $b) => strcmp($b["name"], $a["name"]));

        return $result;
    }

    public function delete(string $filename): void
    {
        $base = basename($filename);
        if (!preg_match('/^backup-\d{8}-\d{6}\.(zip|sql)$/', $base)) {
            return;
        }

        $path = $this->directory() . "/" . $base;
        if (is_file($path)) {
            @unlink($path);
            Logging::get("backup")->info("Backup dihapus", ["file" => $base]);
        }
    }

    public function restore(string $filename): void
    {
        $path = $this->directory() . "/" . basename($filename);
        if (!is_file($path)) {
            throw new ValidationException("File backup tidak ditemukan");
        }

        $sql = null;
        $uploads = [];
        $isZip = str_ends_with(strtolower($path), ".zip") && class_exists(\ZipArchive::class);

        if ($isZip) {
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) {
                throw new ValidationException("Gagal membuka file backup");
            }
            $sql = $zip->getFromName("database.sql");
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (is_string($name) && str_starts_with($name, "uploads/")) {
                    $uploads[] = $name;
                }
            }
            $zip->close();
        } else {
            $sql = @file_get_contents($path);
        }

        if ($sql === false || trim($sql) === "") {
            throw new ValidationException("Backup tidak valid (database.sql kosong)");
        }

        $this->writeArchive("prerestore");

        foreach (self::splitSql($sql) as $statement) {
            $this->pdo->exec($statement);
        }

        if ($isZip && $uploads !== []) {
            $zip = new \ZipArchive();
            if ($zip->open($path) === true) {
                foreach ($uploads as $name) {
                    $relative = substr($name, strlen("uploads/"));
                    if ($relative === "" || str_contains($relative, "..")) {
                        continue;
                    }
                    $target = rtrim(UPLOAD_PATH, "/") . "/" . $relative;
                    $dir = dirname($target);
                    if (!is_dir($dir)) {
                        mkdir($dir, 0775, true);
                    }
                    $content = $zip->getFromName($name);
                    if ($content !== false) {
                        file_put_contents($target, $content);
                    }
                }
                $zip->close();
            }
        }

        Logging::get("backup")->info("Restore dijalankan", ["file" => basename($filename)]);
    }

    public function maybeAutoBackup(): void
    {
        $enabled = $this->settings->get("backup_auto_enabled", "1") === "1";
        if (!$enabled) {
            return;
        }

        $lastRun = (int) ($this->settings->get("backup_last_run", "0") ?? "0");
        $midnight = (new DateTimeImmutable("midnight", new DateTimeZone("Asia/Jakarta")))->getTimestamp();
        if ($lastRun >= $midnight) {
            return;
        }

        $lockFile = tempnam(sys_get_temp_dir(), "absbackup_");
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
            $this->run();
            $this->settings->set("backup_last_run", (string) time());
        } catch (\Throwable $e) {
            Logging::get("backup")->error("Auto backup gagal", ["error" => $e->getMessage()]);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
            @unlink($lockFile);
        }
    }

    private function writeArchive(string $prefix): string
    {
        $stamp = date("Ymd-His");
        $sql = $this->dumpSql();

        if (class_exists(\ZipArchive::class)) {
            $filename = $prefix . "-" . $stamp . ".zip";
            $path = $this->directory() . "/" . $filename;
            $zip = new \ZipArchive();
            if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new ValidationException("Gagal membuat file backup");
            }
            $zip->addFromString("database.sql", $sql);
            $this->addUploads($zip);
            $zip->close();

            return $filename;
        }

        $filename = $prefix . "-" . $stamp . ".sql";
        if (file_put_contents($this->directory() . "/" . $filename, $sql, LOCK_EX) === false) {
            throw new ValidationException("Gagal menyimpan file backup");
        }

        return $filename;
    }

    private function pruneOld(): void
    {
        $cutoff = time() - (self::RETENTION_DAYS * 86400);
        $files = glob($this->directory() . "/backup-*");
        if ($files === false) {
            return;
        }

        foreach ($files as $file) {
            if (!preg_match('/^backup-(\d{8})-(\d{6})\.(zip|sql)$/', basename($file), $m)) {
                continue;
            }
            $epoch = strtotime(sprintf(
                "%s-%s-%s %s:%s:%s",
                substr($m[1], 0, 4),
                substr($m[1], 4, 2),
                substr($m[1], 6, 2),
                substr($m[2], 0, 2),
                substr($m[2], 2, 2),
                substr($m[2], 4, 2)
            ));
            if ($epoch !== false && $epoch < $cutoff) {
                @unlink($file);
            }
        }
    }

    private function dumpSql(): string
    {
        $tables = $this->pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

        $sql = "-- Absensi Online database backup\n";
        $sql .= "-- Generated: " . date("Y-m-d H:i:s T") . "\n";
        $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach ($tables as $table) {
            $table = (string) $table;
            $create = $this->pdo->query("SHOW CREATE TABLE `" . $table . "`")->fetch(PDO::FETCH_ASSOC);
            $sql .= "DROP TABLE IF EXISTS `" . $table . "`;\n";
            $sql .= $create["Create Table"] . ";\n\n";

            $rows = $this->pdo->query("SELECT * FROM `" . $table . "`")->fetchAll();
            if ($rows === []) {
                continue;
            }

            $columns = array_keys($rows[0]);
            $colList = implode(", ", array_map(static fn (string $c) => "`" . $c . "`", $columns));

            foreach (array_chunk($rows, 200) as $chunk) {
                $values = [];
                foreach ($chunk as $row) {
                    $escaped = array_map(
                        fn ($value) => $value === null ? "NULL" : $this->pdo->quote((string) $value),
                        $row
                    );
                    $values[] = "(" . implode(", ", $escaped) . ")";
                }
                $sql .= "INSERT INTO `" . $table . "` (" . $colList . ") VALUES\n" . implode(",\n", $values) . ";\n";
            }
            $sql .= "\n";
        }

        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        return $sql;
    }

    private function addUploads(\ZipArchive $zip): void
    {
        if (!is_dir(UPLOAD_PATH)) {
            return;
        }

        $base = rtrim(UPLOAD_PATH, "/");
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if (!$file->isFile()) {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($base) + 1);
            $zip->addFile($file->getPathname(), "uploads/" . str_replace("\\", "/", $relative));
        }
    }

    /** @return string[] */
    public static function splitSql(string $sql): array
    {
        $statements = [];
        $current = "";
        $length = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $inLineComment = false;
        $inBlockComment = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : "";

            if ($inLineComment) {
                $current .= $char;
                if ($char === "\n") {
                    $inLineComment = false;
                }
                continue;
            }

            if ($inBlockComment) {
                $current .= $char;
                if ($char === "*" && $next === "/") {
                    $current .= $next;
                    $i++;
                    $inBlockComment = false;
                }
                continue;
            }

            if (!$inSingle && !$inDouble && !$inBacktick && $char === "-" && $next === "-") {
                $inLineComment = true;
                $current .= "--";
                $i++;
                continue;
            }
            if (!$inSingle && !$inDouble && !$inBacktick && $char === "#") {
                $inLineComment = true;
                $current .= $char;
                continue;
            }
            if (!$inSingle && !$inDouble && !$inBacktick && $char === "/" && $next === "*") {
                $inBlockComment = true;
                $current .= "/*";
                $i++;
                continue;
            }

            if ($char === "'" && !$inDouble && !$inBacktick) {
                $inSingle = !$inSingle;
            } elseif ($char === '"' && !$inSingle && !$inBacktick) {
                $inDouble = !$inDouble;
            } elseif ($char === "`" && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
            } elseif ($char === ";" && !$inSingle && !$inDouble && !$inBacktick) {
                $statement = trim($current);
                if ($statement !== "") {
                    $statements[] = $statement;
                }
                $current = "";
                continue;
            }

            $current .= $char;
        }

        $statement = trim($current);
        if ($statement !== "") {
            $statements[] = $statement;
        }

        return $statements;
    }
}
