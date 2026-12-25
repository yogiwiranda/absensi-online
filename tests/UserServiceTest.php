<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Model\UserCreateRequest;
use Programmerkeren\AbsensiOnline\Model\UserRegisterRequest;
use Programmerkeren\AbsensiOnline\Repository\UserRepository;
use Programmerkeren\AbsensiOnline\Service\UserService;

final class UserServiceTest extends TestCase
{
    private UserService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new UserService(self::$pdo);
    }

    public function testRegisterCreatesInactiveUserWithHashedPassword(): void
    {
        $user = $this->service->register(new UserRegisterRequest("Budi Baru", "budi.baru@local.test", "rahasia123"));

        $this->assertSame("Budi Baru", $user->name);
        $this->assertSame("budi.baru@local.test", $user->email);
        $this->assertSame("user", $user->role);
        $this->assertFalse($user->isActive);
        $this->assertNotSame("rahasia123", $user->password);
        $this->assertTrue(password_verify("rahasia123", $user->password));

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
            "nama kosong" => [["  ", "a@local.test", "rahasia123"], "/nama/i"],
            "email kosong" => [["Budi", " ", "rahasia123"], "/email/i"],
            "email invalid" => [["Budi", "bukan-email", "rahasia123"], "/email/i"],
            "password pendek" => [["Budi", "b@local.test", "12345"], "/6 karakter/i"],
            "email sudah dipakai" => [["Budi", "admin@local.com", "rahasia123"], "/sudah terdaftar/i"],
        ];

        foreach ($cases as $label => $case) {
            try {
                $this->service->register(new UserRegisterRequest($case[0][0], $case[0][1], $case[0][2]));
                $this->fail("Kasus '$label' seharusnya ditolak");
            } catch (ValidationException $exception) {
                $this->assertMatchesRegularExpression($case[1], $exception->getMessage(), "Kasus: $label");
            }
        }
    }

    public function testLoginSuccessAndFailure(): void
    {
        $created = $this->service->createByAdmin(new UserCreateRequest("Login User", "login.user@local.test", "secret123", "user", true));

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

    public function testCreateByAdminValidationAndActiveLogin(): void
    {
        $admin = $this->service->createByAdmin(new UserCreateRequest("Admin Baru", "admin.baru@local.test", "rahasia123", "admin", true));
        $this->assertSame("admin", $admin->role);
        $this->assertTrue($admin->isActive);
        $this->assertSame($admin->id, $this->service->login("admin.baru@local.test", "rahasia123")->id);

        $inactive = $this->service->createByAdmin(new UserCreateRequest("Belum Aktif", "belum.aktif@local.test", "rahasia123"));
        $this->assertFalse($inactive->isActive);

        $cases = [
            [[" ", "x@local.test", "rahasia123", "user"], "/nama/i"],
            [["Nama", "x@local.test", "123", "user"], "/6 karakter/i"],
            [["Nama", "x@local.test", "rahasia123", "raja"], "/role/i"],
            [["Nama", "admin@local.com", "rahasia123", "user"], "/sudah terdaftar/i"],
        ];

        foreach ($cases as $case) {
            try {
                $this->service->createByAdmin(new UserCreateRequest($case[0][0], $case[0][1], $case[0][2], $case[0][3]));
                $this->fail("Create user invalid seharusnya ditolak");
            } catch (ValidationException $exception) {
                $this->assertMatchesRegularExpression($case[1], $exception->getMessage());
            }
        }
    }

    public function testChangePasswordFlow(): void
    {
        $user = $this->service->createByAdmin(new UserCreateRequest("Ganti Sandi", "sandi@local.test", "lama123", "user", true));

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
        $other = $this->service->createByAdmin(new UserCreateRequest("Lain", "lain@local.test", "rahasia123", "user", true));
        $user = $this->service->createByAdmin(new UserCreateRequest("Profil Awal", "profil@local.test", "rahasia123", "user", true));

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
        $this->assertTrue($this->service->toggleActive($actor->id, $user->id));
        $this->assertTrue((new UserRepository(self::$pdo))->findById($user->id)?->isActive);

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
