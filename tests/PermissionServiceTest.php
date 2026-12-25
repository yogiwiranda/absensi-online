<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\Service\PermissionService;

final class PermissionServiceTest extends TestCase
{
    private PermissionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PermissionService(self::$pdo);
    }

    public function testSuperadminHasEveryPermission(): void
    {
        $admin = $this->adminUser();
        $this->assertSame("superadmin", $admin->role);

        foreach ($this->service->allKeys() as $key) {
            $this->assertTrue($this->service->userHas($admin, $key), "superadmin harus punya $key");
        }
    }

    public function testAdminDefaults(): void
    {
        $admin = $this->createUser("admin.role@local.test", "admin");

        foreach ([
            "dashboard.view",
            "attendance.view",
            "attendance.clock",
            "attendance.manage",
            "employee.view",
            "employee.manage",
            "wage.manage",
            "payroll.view",
            "payroll.generate",
            "payroll.print",
            "leave.view",
            "leave.create",
            "leave.approve",
            "overtime.view",
            "overtime.create",
            "overtime.approve",
            "report.view",
            "report.export",
            "user.manage",
            "backup.manage",
        ] as $key) {
            $this->assertTrue($this->service->userHas($admin, $key), "admin harus punya $key");
        }

        foreach (["permissions.manage", "api_client.manage", "payslip.view.own"] as $key) {
            $this->assertFalse($this->service->userHas($admin, $key), "admin tidak boleh punya $key");
        }
    }

    public function testUserDefaults(): void
    {
        $user = $this->createUser("user.role@local.test", "user");

        foreach ([
            "dashboard.view",
            "attendance.clock",
            "attendance.view",
            "leave.view",
            "leave.create",
            "overtime.view",
            "overtime.create",
            "payroll.view",
            "payslip.view.own",
        ] as $key) {
            $this->assertTrue($this->service->userHas($user, $key), "user harus punya $key");
        }

        foreach ([
            "attendance.manage",
            "employee.view",
            "employee.manage",
            "wage.manage",
            "payroll.generate",
            "payroll.print",
            "leave.approve",
            "overtime.approve",
            "report.view",
            "report.export",
            "user.manage",
            "permissions.manage",
            "api_client.manage",
            "backup.manage",
        ] as $key) {
            $this->assertFalse($this->service->userHas($user, $key), "user tidak boleh punya $key");
        }
    }

    public function testInactiveUsersAreAlwaysDenied(): void
    {
        $inactiveAdmin = $this->createUser("nonaktif.admin@local.test", "admin", false);
        $inactiveUser = $this->createUser("nonaktif.user@local.test", "user", false);

        $this->assertFalse($this->service->userHas($inactiveAdmin, "dashboard.view"));
        $this->assertFalse($this->service->userHas($inactiveUser, "attendance.clock"));

        $superadmin = $this->adminUser();
        self::$pdo->prepare("UPDATE users SET is_active = 0 WHERE id = ?")->execute([$superadmin->id]);
        try {
            $reloaded = (new \Programmerkeren\AbsensiOnline\Repository\UserRepository(self::$pdo))->findById($superadmin->id);
            $this->assertNotNull($reloaded);
            $this->assertFalse($reloaded->isActive);
            $this->assertFalse($this->service->userHas($reloaded, "dashboard.view"));
        } finally {
            self::$pdo->prepare("UPDATE users SET is_active = 1 WHERE id = ?")->execute([$superadmin->id]);
        }
    }

    public function testKeysForRole(): void
    {
        $all = $this->service->allKeys();
        $this->assertCount(23, $all);
        $this->assertSame($all, $this->service->keysForRole("superadmin"));
        $this->assertEqualsCanonicalizing(PermissionService::DEFAULTS["admin"], $this->service->keysForRole("admin"));
        $this->assertEqualsCanonicalizing(PermissionService::DEFAULTS["user"], $this->service->keysForRole("user"));
        $this->assertSame([], $this->service->keysForRole("role-tidak-ada"));
        $this->assertSame($all, array_values(array_unique($all)));
    }

    public function testSaveRolePermissionsFiltersKeysAndRoles(): void
    {
        $user = $this->createUser("custom.user@local.test", "user");

        $this->service->saveRolePermissions("user", ["dashboard.view", "employee.view", "tidak.ada", "dashboard.view"]);
        $this->assertEqualsCanonicalizing(["dashboard.view", "employee.view"], $this->service->keysForRole("user"));
        $this->assertTrue($this->service->userHas($user, "employee.view"));
        $this->assertFalse($this->service->userHas($user, "attendance.clock"));

        $this->assertFalse($this->service->userHas($user, "api_client.manage"));
        $this->service->saveRolePermissions("user", ["api_client.manage"]);
        $this->assertTrue($this->service->userHas($user, "api_client.manage"));

        $beforeAdmin = $this->service->keysForRole("admin");
        $this->service->saveRolePermissions("superadmin", []);
        $this->service->saveRolePermissions("role-aneh", ["dashboard.view"]);
        $this->assertSame($beforeAdmin, $this->service->keysForRole("admin"));
        $this->assertCount(23, $this->service->keysForRole("superadmin"));
    }

    public function testEnsureSeededRestoresDefaultsForNewVersion(): void
    {
        $user = $this->createUser("reseed.user@local.test", "user");
        $this->service->saveRolePermissions("user", ["dashboard.view"]);
        $this->assertSame(["dashboard.view"], $this->service->keysForRole("user"));

        $this->service->ensureSeeded(APP_VERSION);
        $this->assertSame(["dashboard.view"], $this->service->keysForRole("user"));

        $this->service->ensureSeeded("9.9.9");
        $this->assertEqualsCanonicalizing(PermissionService::DEFAULTS["user"], $this->service->keysForRole("user"));
        $this->assertTrue($this->service->userHas($user, "attendance.clock"));

        $seedVersion = self::$pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'seed_version'")->fetchColumn();
        $this->assertSame("9.9.9", $seedVersion);
    }

    public function testModuleOfMapping(): void
    {
        $this->assertSame("Dashboard", PermissionService::moduleOf("dashboard.view"));
        $this->assertSame("Absensi", PermissionService::moduleOf("attendance.clock"));
        $this->assertSame("Karyawan", PermissionService::moduleOf("employee.manage"));
        $this->assertSame("Upah", PermissionService::moduleOf("wage.manage"));
        $this->assertSame("Gaji", PermissionService::moduleOf("payroll.generate"));
        $this->assertSame("Pengajuan", PermissionService::moduleOf("leave.approve"));
        $this->assertSame("Laporan", PermissionService::moduleOf("report.export"));
        $this->assertSame("Pengaturan", PermissionService::moduleOf("backup.manage"));
        $this->assertSame("Lainnya", PermissionService::moduleOf("tidak.ada"));
    }
}
