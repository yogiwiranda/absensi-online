<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;

final class BackfillEmployeeTest extends TestCase
{
    public function testBackfillCreatesEmployeesForUsersWithoutOneIdempotently(): void
    {
        $admin = $this->adminUser();
        $inactive = $this->createUser("lama.nonaktif@local.test", "user", false, "Lama Nonaktif");
        $active = $this->createUser("lama.aktif@local.test", "admin", true, "Lama Aktif");
        $divisionId = $this->defaultDivisionId();

        $created = backfillEmployeesForUsers(self::$pdo);
        $this->assertSame(3, $created);

        $employees = new EmployeeRepository(self::$pdo);
        $adminEmployee = $employees->findByUserId($admin->id);
        $inactiveEmployee = $employees->findByUserId($inactive->id);
        $activeEmployee = $employees->findByUserId($active->id);

        $this->assertNotNull($adminEmployee);
        $this->assertSame($admin->name, $adminEmployee->name);
        $this->assertSame("USR-" . str_pad((string) $admin->id, 5, "0", STR_PAD_LEFT), $adminEmployee->nip);
        $this->assertSame("harian", $adminEmployee->category);
        $this->assertSame($divisionId, $adminEmployee->divisionId);
        $this->assertSame("Umum", $adminEmployee->divisionName);
        $this->assertTrue($adminEmployee->isActive);

        $this->assertNotNull($inactiveEmployee);
        $this->assertSame("Lama Nonaktif", $inactiveEmployee->name);
        $this->assertFalse($inactiveEmployee->isActive);
        $this->assertSame("harian", $inactiveEmployee->category);
        $this->assertSame($divisionId, $inactiveEmployee->divisionId);

        $this->assertNotNull($activeEmployee);
        $this->assertTrue($activeEmployee->isActive);

        $this->assertSame(0, backfillEmployeesForUsers(self::$pdo));
        $this->assertSame(3, (int) self::$pdo->query("SELECT COUNT(*) FROM employees")->fetchColumn());
    }

    public function testBackfillSkipsLinkedUsersAndResolvesNipCollisionDeterministically(): void
    {
        $linked = $this->createUser("sudah.tertaut@local.test", "user", true, "Sudah Tertaut");
        $employee = $this->createEmployee([
            "name" => "Sudah Tertaut",
            "nip" => "LINKED001",
            "user_id" => (string) $linked->id,
        ]);

        $collisionUser = $this->createUser("bentrok.nip@local.test", "user", true, "Bentrok NIP");
        $placeholder = "USR-" . str_pad((string) $collisionUser->id, 5, "0", STR_PAD_LEFT);
        $this->createEmployee(["name" => "Pemakai Placeholder", "nip" => $placeholder]);

        $created = backfillEmployeesForUsers(self::$pdo);
        $this->assertSame(2, $created);

        $employees = new EmployeeRepository(self::$pdo);
        $this->assertSame($employee->id, $employees->findByUserId($linked->id)?->id);
        $this->assertSame(1, (int) self::$pdo->query("SELECT COUNT(*) FROM employees WHERE user_id = " . $linked->id)->fetchColumn());

        $collisionEmployee = $employees->findByUserId($collisionUser->id);
        $this->assertNotNull($collisionEmployee);
        $this->assertSame("USR-" . $collisionUser->id . "-1", $collisionEmployee->nip);
        $this->assertSame("harian", $collisionEmployee->category);
    }
}
