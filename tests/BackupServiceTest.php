<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\BackupService;

final class BackupServiceTest extends TestCase
{
    /** @param list<string> $expected */
    private function assertSplitsAs(string $sql, array $expected): void
    {
        $this->assertSame($expected, BackupService::splitSql($sql));
    }

    public function testSplitsSimpleStatements(): void
    {
        $this->assertSplitsAs(
            "DROP TABLE IF EXISTS a; CREATE TABLE a (id INT);",
            ["DROP TABLE IF EXISTS a", "CREATE TABLE a (id INT)"]
        );
    }

    public function testIgnoresEmptySegments(): void
    {
        $this->assertSplitsAs("SELECT 1;;;   ;SELECT 2;", ["SELECT 1", "SELECT 2"]);
    }

    public function testEmptyInputReturnsEmptyArray(): void
    {
        $this->assertSame([], BackupService::splitSql(""));
        $this->assertSame([], BackupService::splitSql("   \n\t "));
        $this->assertSame([], BackupService::splitSql(";;;"));
    }

    public function testKeepsSemicolonInsideSingleQuotedString(): void
    {
        $this->assertSplitsAs("INSERT INTO t VALUES ('a; b', 'c;d'); SELECT 1;", [
            "INSERT INTO t VALUES ('a; b', 'c;d')",
            "SELECT 1",
        ]);
    }

    public function testKeepsSemicolonInsideDoubleQuotedString(): void
    {
        $this->assertSplitsAs('INSERT INTO t SET a = "x;y"; SELECT 1;', [
            'INSERT INTO t SET a = "x;y"',
            "SELECT 1",
        ]);
    }

    public function testKeepsSemicolonInsideBacktickIdentifier(): void
    {
        $this->assertSplitsAs('SELECT `a;b` FROM t; SELECT 2;', [
            'SELECT `a;b` FROM t',
            "SELECT 2",
        ]);
    }

    public function testKeepsLineCommentTextButNotItsSemicolonAsSeparator(): void
    {
        $this->assertSplitsAs("-- catatan pembuat;\nSELECT 1;", ["-- catatan pembuat;\nSELECT 1"]);
    }

    public function testHashLineCommentIsKept(): void
    {
        $this->assertSplitsAs("# komentar; baris\nSELECT 1;", ["# komentar; baris\nSELECT 1"]);
    }

    public function testKeepsBlockCommentInStatement(): void
    {
        $this->assertSplitsAs("/* blok; komentar */SELECT 1;", ["/* blok; komentar */SELECT 1"]);
    }

    public function testQuoteCharactersInsideCommentsDoNotStartStrings(): void
    {
        $this->assertSplitsAs("-- komentar 'tidak ditutup;\nSELECT 1;", ["-- komentar 'tidak ditutup;\nSELECT 1"]);
        $this->assertSplitsAs("/* ' \" ` */SELECT 1;SELECT 2;", ["/* ' \" ` */SELECT 1", "SELECT 2"]);
    }

    public function testSingleStatementWithoutTrailingSemicolon(): void
    {
        $this->assertSplitsAs("SELECT 1", ["SELECT 1"]);
    }

    public function testUploadRoundTripCreatesArchiveListsAndDeletes(): void
    {
        $directory = BackupService::directory();
        $this->assertDirectoryExists($directory);
        $before = glob($directory . "/*") ?: [];
        $created = [];

        try {
            $employee = $this->createEmployee(["name" => "Backup Roundtrip", "nip" => "BK001"]);
            $service = new BackupService(self::$pdo);

            $filename = $service->run();
            $created[] = $filename;
            $this->assertMatchesRegularExpression('/^backup-\d{8}-\d{6}\.(zip|sql)$/', $filename);
            $path = $directory . "/" . $filename;
            $this->assertFileExists($path);
            $this->assertGreaterThan(0, filesize($path));

            $listed = array_column($service->list(), "name");
            $this->assertContains($filename, $listed);

            if (str_ends_with($filename, ".zip")) {
                $zip = new \ZipArchive();
                $this->assertTrue($zip->open($path) === true);
                $sql = $zip->getFromName("database.sql");
                $zip->close();
                $this->assertIsString($sql);
                $this->assertStringContainsString("CREATE TABLE", $sql);
                $this->assertStringContainsString("Backup Roundtrip", $sql);
                $this->assertStringContainsString("INSERT INTO `employees`", $sql);
            }

            $service->delete($filename);
            $this->assertFileDoesNotExist($path);
            $this->assertNotContains($filename, array_column($service->list(), "name"));
            $this->assertNotContains($filename, glob($directory . "/*") ?: []);
        } finally {
            foreach (glob($directory . "/*") ?: [] as $file) {
                if (!in_array($file, $before, true) && is_file($file)) {
                    @unlink($file);
                }
            }
        }
    }

    public function testRestoreBringsBackDataAndCreatesPreRestoreArchive(): void
    {
        $directory = BackupService::directory();
        $before = glob($directory . "/*") ?: [];

        try {
            $employee = $this->createEmployee(["name" => "Sebelum Restore", "nip" => "RS001"]);
            $service = new BackupService(self::$pdo);

            $filename = $service->run();
            self::$pdo->prepare("DELETE FROM employees WHERE id = ?")->execute([$employee->id]);
            $this->assertNull((new \Programmerkeren\AbsensiOnline\Service\EmployeeService(self::$pdo))->findById($employee->id));

            $service->restore($filename);

            $restored = (new \Programmerkeren\AbsensiOnline\Service\EmployeeService(self::$pdo))->findById($employee->id);
            $this->assertNotNull($restored);
            $this->assertSame("Sebelum Restore", $restored->name);
            $this->assertSame(1, (int) self::$pdo->query("SELECT COUNT(*) FROM users WHERE email = 'admin@local.com'")->fetchColumn());

            $prerestores = glob($directory . "/prerestore-*") ?: [];
            $this->assertNotEmpty($prerestores);
        } finally {
            foreach (glob($directory . "/*") ?: [] as $file) {
                if (!in_array($file, $before, true) && is_file($file)) {
                    @unlink($file);
                }
            }
        }
    }

    public function testDeleteIgnoresUnknownOrTraversalNamesAndRestoreRequiresExistingFile(): void
    {
        $directory = BackupService::directory();
        $service = new BackupService(self::$pdo);

        $service->delete("../outside.zip");
        $service->delete("bukan-backup.zip");
        $service->delete("backup-20260101-000000.txt");
        $this->assertFileDoesNotExist(dirname($directory) . "/outside.zip");

        try {
            $service->restore("backup-2000-01-01-00-00-00.zip");
            $this->fail("Restore file tidak ada seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/tidak ditemukan/i', $exception->getMessage());
        }

        $this->expectException(ValidationException::class);
        $service->restore("backup-20000101-000000.zip");
    }
}
