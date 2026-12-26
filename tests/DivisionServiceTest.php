<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\DivisionService;
use Programmerkeren\AbsensiOnline\Service\EmployeeService;

final class DivisionServiceTest extends TestCase
{
    private DivisionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new DivisionService(self::$pdo);
    }

    public function testDefaultDivisionsSeeded(): void
    {
        $names = array_map(static fn ($division) => $division->name, $this->service->findAll());

        $this->assertSame(["Keuangan", "Logistik", "Produksi", "Umum"], $names);
        $this->assertCount(4, $this->service->findAll(true));
    }

    public function testCreateUpdateToggleDeleteAndValidation(): void
    {
        $created = $this->service->create(["name" => "  Gudang  ", "is_active" => true]);
        $this->assertSame("Gudang", $created->name);
        $this->assertTrue($created->isActive);
        $this->assertSame(0, $created->employeeCount);

        $this->service->update($created->id, ["name" => "Gudang Baru", "is_active" => true]);
        $updated = $this->service->findById($created->id);
        $this->assertSame("Gudang Baru", $updated?->name);

        foreach ([
            [["name" => "  ", "is_active" => true], "/wajib diisi/i"],
            [["name" => str_repeat("A", 81), "is_active" => true], "/maksimal 80/i"],
            [["name" => "UMUM", "is_active" => true], "/sudah digunakan/i"],
            [["name" => "gudang baru", "is_active" => true], "/sudah digunakan/i"],
        ] as [$input, $pattern]) {
            try {
                $this->service->create($input);
                $this->fail("Input divisi invalid seharusnya ditolak");
            } catch (ValidationException $exception) {
                $this->assertMatchesRegularExpression($pattern, $exception->getMessage());
            }
        }

        $this->assertFalse($this->service->toggle($created->id));
        $this->assertFalse($this->service->findById($created->id)?->isActive);
        $this->assertCount(4, $this->service->findAll(true));
        $this->assertTrue($this->service->toggle($created->id));
        $this->assertCount(5, $this->service->findAll(true));

        $this->service->delete($created->id);
        $this->assertNull($this->service->findById($created->id));

        foreach (["update", "toggle", "delete"] as $action) {
            try {
                if ($action === "update") {
                    $this->service->update(999999, ["name" => "X", "is_active" => true]);
                } elseif ($action === "toggle") {
                    $this->service->toggle(999999);
                } else {
                    $this->service->delete(999999);
                }
                $this->fail("Aksi $action pada divisi tidak ada seharusnya ditolak");
            } catch (ValidationException $exception) {
                $this->assertMatchesRegularExpression('/tidak ditemukan/i', $exception->getMessage());
            }
        }
    }

    public function testDeleteUsedDivisionIsRejected(): void
    {
        $divisionId = $this->defaultDivisionId();
        $this->createEmployee(["name" => "Pemakai Divisi", "nip" => "DIV001"]);

        try {
            $this->service->delete($divisionId);
            $this->fail("Divisi yang masih dipakai seharusnya tidak dapat dihapus");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/masih digunakan/i', $exception->getMessage());
        }

        $division = $this->service->findById($divisionId);
        $this->assertNotNull($division);
        $this->assertSame(1, $division->employeeCount);
    }

    public function testInactiveDivisionCannotBeAssignedButExistingEmployeeCanKeepIt(): void
    {
        $inactive = $this->service->create(["name" => "Lama", "is_active" => false]);

        try {
            $this->createEmployee(["name" => "Baru", "nip" => "NONAKTIF001", "division_id" => (string) $inactive->id]);
            $this->fail("Karyawan baru seharusnya tidak dapat memakai divisi nonaktif");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/tidak aktif/i', $exception->getMessage());
        }

        $defaultId = $this->defaultDivisionId();
        $employee = $this->createEmployee(["name" => "Karyawan Lama", "nip" => "LAMA001", "division_id" => (string) $defaultId]);
        $this->assertFalse($this->service->toggle($defaultId));

        $employeeService = new EmployeeService(self::$pdo);
        $employeeService->update($employee->id, [
            "name" => "Karyawan Lama Diubah",
            "nip" => "LAMA001",
            "category" => "tetap",
            "division_id" => (string) $defaultId,
            "position" => "",
            "phone" => "",
            "join_date" => "",
            "user_id" => "",
            "is_active" => true,
        ]);
        $kept = $employeeService->findById($employee->id);
        $this->assertSame("Karyawan Lama Diubah", $kept?->name);
        $this->assertSame($defaultId, $kept?->divisionId);

        $active = $this->service->create(["name" => "Aktif Baru", "is_active" => true]);
        $other = $this->createEmployee([
            "name" => "Karyawan Lain",
            "nip" => "LAIN001",
            "division_id" => (string) $active->id,
        ]);
        try {
            $employeeService->update($other->id, [
                "name" => "Karyawan Lain",
                "nip" => "LAIN001",
                "category" => "harian",
                "division_id" => (string) $defaultId,
                "position" => "",
                "phone" => "",
                "join_date" => "",
                "user_id" => "",
                "is_active" => true,
            ]);
            $this->fail("Memindahkan karyawan ke divisi nonaktif seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/tidak aktif/i', $exception->getMessage());
        }

        $employeeService->update($other->id, [
            "name" => "Karyawan Lain",
            "nip" => "LAIN001",
            "category" => "harian",
            "division_id" => (string) $active->id,
            "position" => "",
            "phone" => "",
            "join_date" => "",
            "user_id" => "",
            "is_active" => true,
        ]);
        $this->assertSame($active->id, $employeeService->findById($other->id)?->divisionId);
    }

    public function testEmployeeRequiresNipAndActiveDivision(): void
    {
        $service = new EmployeeService(self::$pdo);
        $base = [
            "name" => "Validasi Karyawan",
            "nip" => "VAL001",
            "category" => "harian",
            "division_id" => (string) $this->defaultDivisionId(),
            "position" => "",
            "phone" => "",
            "join_date" => "",
            "user_id" => "",
            "is_active" => true,
        ];

        foreach ([
            [["nip" => "  "], "/NIP wajib/i"],
            [["nip" => str_repeat("9", 31)], "/maksimal 30/i"],
            [["division_id" => ""], "/Divisi wajib/i"],
            [["division_id" => "abc"], "/Divisi tidak valid/i"],
            [["division_id" => "999999"], "/tidak ditemukan/i"],
        ] as [$override, $pattern]) {
            try {
                $service->create(array_merge($base, $override));
                $this->fail("Input karyawan invalid seharusnya ditolak");
            } catch (ValidationException $exception) {
                $this->assertMatchesRegularExpression($pattern, $exception->getMessage());
            }
        }

        $service->create($base);
        try {
            $service->create(array_merge($base, ["name" => "NIP Duplikat"]));
            $this->fail("NIP duplikat seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/NIP sudah digunakan/i', $exception->getMessage());
        }
    }
}
