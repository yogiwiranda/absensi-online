<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Model\UserCreateRequest;
use Programmerkeren\AbsensiOnline\Model\UserRegisterRequest;
use Programmerkeren\AbsensiOnline\Repository\UserRepository;
use Programmerkeren\AbsensiOnline\Service\EmployeeService;
use Programmerkeren\AbsensiOnline\Service\UserService;

final class UserServiceTest extends TestCase
{
    private UserService $service;
    private int $nipSequence = 0;
    private string $divisionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new UserService(self::$pdo);
        $this->divisionId = (string) $this->defaultDivisionId();
    }

    private function nextNip(string $prefix = "EMP"): string
    {
        $this->nipSequence++;

        return $prefix . str_pad((string) $this->nipSequence, 4, "0", STR_PAD_LEFT);
    }

    /** @param array<string,mixed> $overrides */
    private function registerRequest(string $name, string $email, string $password = "rahasia123", array $overrides = []): UserRegisterRequest
    {
        $fields = array_merge([
            "nip" => $this->nextNip(),
            "category" => "harian",
            "divisionId" => $this->divisionId,
            "position" => "Operator",
            "phone" => "08123456789",
            "joinDate" => "2026-01-01",
        ], $overrides);

        return new UserRegisterRequest(
            $name,
            $email,
            $password,
            (string) $fields["nip"],
            (string) $fields["category"],
            (string) $fields["divisionId"],
            (string) $fields["position"],
            (string) $fields["phone"],
            (string) $fields["joinDate"]
        );
    }

    /** @param array<string,mixed> $overrides */
    private function adminRequest(
        string $name,
        string $email,
        string $password = "rahasia123",
        string $role = "user",
        bool $active = true,
        array $overrides = []
    ): UserCreateRequest {
        $fields = array_merge([
            "nip" => $this->nextNip(),
            "category" => "harian",
            "divisionId" => $this->divisionId,
            "position" => "Staf",
            "phone" => "08123456789",
            "joinDate" => "2026-01-01",
        ], $overrides);

        return new UserCreateRequest(
            $name,
            $email,
            $password,
            $role,
            $active,
            (string) $fields["nip"],
            (string) $fields["category"],
            (string) $fields["divisionId"],
            (string) $fields["position"],
            (string) $fields["phone"],
            (string) $fields["joinDate"]
        );
    }

    public function testRegisterCreatesInactiveUserAndEmployeeWithHashedPassword(): void
    {
        $user = $this->service->register($this->registerRequest(
            "Budi Baru",
            "budi.baru@local.test",
            "rahasia123",
            ["nip" => "Budi001"]
        ));

        $this->assertSame("Budi Baru", $user->name);
        $this->assertSame("budi.baru@local.test", $user->email);
        $this->assertSame("user", $user->role);
        $this->assertFalse($user->isActive);
        $this->assertNotSame("rahasia123", $user->password);
        $this->assertTrue(password_verify("rahasia123", $user->password));

        $employee = (new EmployeeService(self::$pdo))->findByUserId($user->id);
        $this->assertNotNull($employee);
        $this->assertSame("Budi Baru", $employee->name);
        $this->assertSame("Budi001", $employee->nip);
        $this->assertSame("harian", $employee->category);
        $this->assertSame((int) $this->divisionId, $employee->divisionId);
        $this->assertFalse($employee->isActive);

        try {
            $this->service->login("budi.baru@local.test", "rahasia123");
            $this->fail("Akun hasil registrasi belum aktif seharusnya tidak bisa login");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/nonaktif/i', $exception->getMessage());
        }
    }

    public function testRegisterValidation(): void
    {
        $cases = [
            "nama kosong" => ["  ", "a@local.test", "rahasia123", [], "/nama/i"],
            "email kosong" => ["Budi", " ", "rahasia123", [], "/email/i"],
            "email invalid" => ["Budi", "bukan-email", "rahasia123", [], "/email/i"],
            "password pendek" => ["Budi", "b@local.test", "12345", [], "/6 karakter/i"],
            "email sudah dipakai" => ["Budi", "admin@local.com", "rahasia123", [], "/sudah terdaftar/i"],
            "nip kosong" => ["Budi", "b@local.test", "rahasia123", ["nip" => "  "], "/NIP wajib/i"],
            "kategori invalid" => ["Budi", "b@local.test", "rahasia123", ["category" => "magang"], "/Kategori/i"],
            "divisi kosong" => ["Budi", "b@local.test", "rahasia123", ["divisionId" => " "], "/Divisi wajib/i"],
            "divisi tidak ada" => ["Budi", "b@local.test", "rahasia123", ["divisionId" => "999999"], "/Divisi tidak ditemukan/i"],
            "tanggal invalid" => ["Budi", "b@local.test", "rahasia123", ["joinDate" => "2026-02-30"], "/Tanggal bergabung/i"],
        ];

        foreach ($cases as $label => $case) {
            try {
                $this->service->register($this->registerRequest($case[0], $case[1], $case[2], $case[3]));
                $this->fail("Kasus '$label' seharusnya ditolak");
            } catch (ValidationException $exception) {
                $this->assertMatchesRegularExpression($case[4], $exception->getMessage(), "Kasus: $label");
            }
        }
    }

    public function testRegisterRollsBackUserWhenEmployeeInvalid(): void
    {
        $this->createEmployee(["name" => "Pemilik NIP", "nip" => "DUP001"]);

        try {
            $this->service->register($this->registerRequest(
                "Gagal Simpan",
                "gagal.register@local.test",
                "rahasia123",
                ["nip" => "DUP001"]
            ));
            $this->fail("NIP duplikat seharusnya menolak registrasi");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/NIP sudah digunakan/i', $exception->getMessage());
        }

        $this->assertNull((new UserRepository(self::$pdo))->findByEmail("gagal.register@local.test"));
    }

    public function testRegisterRejectsInactiveDivision(): void
    {
        $division = (new \Programmerkeren\AbsensiOnline\Service\DivisionService(self::$pdo))->create([
            "name" => "Divisi Nonaktif",
            "is_active" => false,
        ]);

        try {
            $this->service->register($this->registerRequest(
                "Divisi Nonaktif",
                "divisi.nonaktif@local.test",
                "rahasia123",
                ["divisionId" => (string) $division->id]
            ));
            $this->fail("Divisi nonaktif seharusnya tidak dapat dipakai untuk penugasan baru");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/tidak aktif/i', $exception->getMessage());
        }

        $this->assertNull((new UserRepository(self::$pdo))->findByEmail("divisi.nonaktif@local.test"));
    }

    public function testLoginSuccessAndFailure(): void
    {
        $created = $this->service->createByAdmin($this->adminRequest("Login User", "login.user@local.test", "secret123"));

        $user = $this->service->login("  login.user@local.test  ", "secret123");
        $this->assertSame($created->id, $user->id);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("Email atau password salah");
        $this->service->login("login.user@local.test", "salah");
    }

    public function testLoginUnknownEmailOrWrongPasswordGivesSameMessage(): void
    {
        try {
            $this->service->login("tidak.ada@local.test", "rahasia123");
            $this->fail("Email tidak terdaftar seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertSame("Email atau password salah", $exception->getMessage());
        }
    }

    public function testCreateByAdminCreatesActiveUserAndEmployee(): void
    {
        $admin = $this->service->createByAdmin($this->adminRequest(
            "Admin Baru",
            "admin.baru@local.test",
            "rahasia123",
            "admin",
            true,
            ["nip" => "ADM001", "position" => "Supervisor", "phone" => "0811", "joinDate" => "2026-02-01"]
        ));
        $this->assertSame("admin", $admin->role);
        $this->assertTrue($admin->isActive);
        $this->assertSame($admin->id, $this->service->login("admin.baru@local.test", "rahasia123")->id);

        $employee = (new EmployeeService(self::$pdo))->findByUserId($admin->id);
        $this->assertNotNull($employee);
        $this->assertSame("Admin Baru", $employee->name);
        $this->assertSame("ADM001", $employee->nip);
        $this->assertSame("harian", $employee->category);
        $this->assertSame("Supervisor", $employee->position);
        $this->assertSame("0811", $employee->phone);
        $this->assertSame("2026-02-01", $employee->joinDate);
        $this->assertTrue($employee->isActive);

        $inactive = $this->service->createByAdmin($this->adminRequest(
            "Belum Aktif",
            "belum.aktif@local.test",
            "rahasia123",
            "user",
            false
        ));
        $this->assertFalse($inactive->isActive);
        $this->assertFalse((new EmployeeService(self::$pdo))->findByUserId($inactive->id)?->isActive);
    }

    public function testCreateByAdminValidationAndRollback(): void
    {
        $cases = [
            "nama kosong" => [" ", "x@local.test", "rahasia123", "user", "/nama/i", []],
            "password pendek" => ["Nama", "x@local.test", "123", "user", "/6 karakter/i", []],
            "role invalid" => ["Nama", "x@local.test", "rahasia123", "raja", "/role/i", []],
            "email terdaftar" => ["Nama", "admin@local.com", "rahasia123", "user", "/sudah terdaftar/i", []],
            "nip kosong" => ["Nama", "x@local.test", "rahasia123", "user", "/NIP wajib/i", ["nip" => ""]],
            "divisi kosong" => ["Nama", "x@local.test", "rahasia123", "user", "/Divisi wajib/i", ["divisionId" => ""]],
        ];

        foreach ($cases as $label => [$name, $email, $password, $role, $pattern, $overrides]) {
            try {
                $this->service->createByAdmin($this->adminRequest($name, $email, $password, $role, true, $overrides));
                $this->fail("Kasus '$label' seharusnya ditolak");
            } catch (ValidationException $exception) {
                $this->assertMatchesRegularExpression($pattern, $exception->getMessage(), "Kasus: $label");
            }
        }

        $this->createEmployee(["name" => "Pemilik NIP Admin", "nip" => "DUPADM"]);
        try {
            $this->service->createByAdmin($this->adminRequest(
                "Gagal Admin",
                "gagal.admin@local.test",
                "rahasia123",
                "admin",
                true,
                ["nip" => "DUPADM"]
            ));
            $this->fail("NIP duplikat seharusnya menolak pembuatan pengguna");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/NIP sudah digunakan/i', $exception->getMessage());
        }
        $this->assertNull((new UserRepository(self::$pdo))->findByEmail("gagal.admin@local.test"));
    }

    public function testChangePasswordFlow(): void
    {
        $user = $this->service->createByAdmin($this->adminRequest("Ganti Sandi", "sandi@local.test", "lama123"));

        try {
            $this->service->changePassword($user->id, "salah", "baru123");
            $this->fail("Password lama salah seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/lama salah/i', $exception->getMessage());
        }

        try {
            $this->service->changePassword($user->id, "lama123", "12345");
            $this->fail("Password baru pendek seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/6 karakter/i', $exception->getMessage());
        }

        $this->service->changePassword($user->id, "lama123", "baru123");
        $this->assertSame($user->id, $this->service->login("sandi@local.test", "baru123")->id);

        $this->expectException(ValidationException::class);
        $this->service->changePassword(999999, "lama123", "baru123");
    }

    public function testChangeProfile(): void
    {
        $other = $this->service->createByAdmin($this->adminRequest("Lain", "lain@local.test"));
        $user = $this->service->createByAdmin($this->adminRequest("Profil Awal", "profil@local.test"));

        $this->service->changeProfile($user->id, "  Profil Baru  ", "profil.baru@local.test");
        $updated = (new UserRepository(self::$pdo))->findById($user->id);
        $this->assertSame("Profil Baru", $updated?->name);
        $this->assertSame("profil.baru@local.test", $updated?->email);

        try {
            $this->service->changeProfile($user->id, "Nama", "lain@local.test");
            $this->fail("Email milik user lain seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/sudah terdaftar/i', $exception->getMessage());
        }

        try {
            $this->service->changeProfile($user->id, "  ", "profil.baru@local.test");
            $this->fail("Nama kosong seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/nama/i', $exception->getMessage());
        }

        $this->service->changeProfile($other->id, $other->name, $other->email);
        $this->assertSame($other->email, (new UserRepository(self::$pdo))->findById($other->id)?->email);
    }

    public function testUpdateRoleGuardsAndChanges(): void
    {
        $actor = $this->adminUser();
        $admin = $this->createUser("target.admin@local.test", "admin");

        try {
            $this->service->updateRole($actor->id, $actor->id, "admin");
            $this->fail("Mengubah role sendiri seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/sendiri/i', $exception->getMessage());
        }

        $superadmin = $this->createUser("super.lain@local.test", "superadmin");
        try {
            $this->service->updateRole($actor->id, $superadmin->id, "admin");
            $this->fail("Menurunkan superadmin seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/superadmin/i', $exception->getMessage());
        }

        try {
            $this->service->updateRole($actor->id, $admin->id, "raja");
            $this->fail("Role tidak valid seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/role/i', $exception->getMessage());
        }

        $this->service->updateRole($actor->id, $admin->id, "superadmin");
        $this->assertSame("superadmin", (new UserRepository(self::$pdo))->findById($admin->id)?->role);
        $this->service->updateRole($actor->id, $superadmin->id, "superadmin");
        $this->assertSame("superadmin", (new UserRepository(self::$pdo))->findById($superadmin->id)?->role);

        $this->expectException(ValidationException::class);
        $this->service->updateRole($actor->id, 999999, "user");
    }

    public function testToggleActiveGuardsAndChanges(): void
    {
        $actor = $this->adminUser();
        $user = $this->createUser("toggle@local.test", "user", true);
        $employee = $this->createEmployee([
            "name" => "Toggle Karyawan",
            "nip" => "TGL001",
            "user_id" => (string) $user->id,
            "is_active" => true,
        ]);
        $employeeService = new EmployeeService(self::$pdo);

        try {
            $this->service->toggleActive($actor->id, $actor->id);
            $this->fail("Mengubah status sendiri seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/sendiri/i', $exception->getMessage());
        }

        $otherSuperadmin = $this->createUser("super.toggle@local.test", "superadmin", true);
        try {
            $this->service->toggleActive($actor->id, $otherSuperadmin->id);
            $this->fail("Menonaktifkan superadmin aktif seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/superadmin/i', $exception->getMessage());
        }

        $this->assertFalse($this->service->toggleActive($actor->id, $user->id));
        $this->assertFalse((new UserRepository(self::$pdo))->findById($user->id)?->isActive);
        $this->assertFalse($employeeService->findById($employee->id)?->isActive);
        $this->assertTrue($this->service->toggleActive($actor->id, $user->id));
        $this->assertTrue((new UserRepository(self::$pdo))->findById($user->id)?->isActive);
        $this->assertTrue($employeeService->findById($employee->id)?->isActive);

        self::$pdo->prepare("UPDATE users SET is_active = 0 WHERE id = ?")->execute([$otherSuperadmin->id]);
        $this->assertTrue($this->service->toggleActive($actor->id, $otherSuperadmin->id));

        $this->expectException(ValidationException::class);
        $this->service->toggleActive($actor->id, 999999);
    }

    public function testDeleteGuardsAndSuccess(): void
    {
        $actor = $this->adminUser();
        $user = $this->createUser("hapus@local.test", "user");
        $superadmin = $this->createUser("super.hapus@local.test", "superadmin");

        try {
            $this->service->delete($actor->id, $actor->id);
            $this->fail("Menghapus diri sendiri seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/sendiri/i', $exception->getMessage());
        }

        try {
            $this->service->delete($actor->id, $superadmin->id);
            $this->fail("Menghapus superadmin seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/superadmin/i', $exception->getMessage());
        }

        $this->service->delete($actor->id, $user->id);
        $this->assertNull((new UserRepository(self::$pdo))->findById($user->id));

        $this->expectException(ValidationException::class);
        $this->service->delete($actor->id, 999999);
    }

    public function testListAllReturnsNonDeletedUsers(): void
    {
        $this->createUser("daftar@local.test", "user", true, "Terdaftar");

        $users = $this->service->listAll(self::$pdo);
        $emails = array_map(static fn ($user) => $user->email, $users);

        $this->assertContains("admin@local.com", $emails);
        $this->assertContains("daftar@local.test", $emails);
    }
}
