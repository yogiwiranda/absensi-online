<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\WageService;

final class WageServiceTest extends TestCase
{
    private WageService $service;
    private Employee $employee;
    private Employee $otherEmployee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new WageService(self::$pdo);
        $this->employee = $this->createEmployee(["name" => "Andi"]);
        $this->otherEmployee = $this->createEmployee(["name" => "Budi"]);
    }

    /** @param array<string,mixed> $overrides */
    private function wage(array $overrides = []): \Programmerkeren\AbsensiOnline\Domain\DailyWage
    {
        return $this->service->create(array_merge([
            "employee_id" => "",
            "amount" => "100000",
            "effective_from" => "2026-01-01",
            "effective_to" => "",
            "is_active" => true,
        ], $overrides), $this->adminId());
    }

    public function testPersonalWageOverridesGlobalForSameEmployeeOnly(): void
    {
        $global = $this->wage(["amount" => "100000"]);
        $personal = $this->wage([
            "employee_id" => (string) $this->employee->id,
            "amount" => "150000",
            "effective_from" => "2026-01-01",
            "effective_to" => "2026-06-30",
        ]);

        $this->assertTrue($global->isGlobal());
        $this->assertNull($global->employeeId);
        $this->assertFalse($personal->isGlobal());
        $this->assertSame(150000.0, $personal->amount);

        $effective = $this->service->effectiveWage($this->employee->id, "2026-03-10");
        $this->assertNotNull($effective);
        $this->assertSame($personal->id, $effective->id);

        $otherEffective = $this->service->effectiveWage($this->otherEmployee->id, "2026-03-10");
        $this->assertNotNull($otherEffective);
        $this->assertSame($global->id, $otherEffective->id);

        $afterRange = $this->service->effectiveWage($this->employee->id, "2026-07-01");
        $this->assertNotNull($afterRange);
        $this->assertSame($global->id, $afterRange->id);
    }

    public function testInactivePersonalWageIsIgnored(): void
    {
        $global = $this->wage(["amount" => "100000"]);
        $personal = $this->wage([
            "employee_id" => (string) $this->employee->id,
            "amount" => "200000",
            "effective_from" => "2026-01-01",
            "effective_to" => "2026-12-31",
        ]);

        $before = $this->service->effectiveWage($this->employee->id, "2026-03-10");
        $this->assertNotNull($before);
        $this->assertSame($personal->id, $before->id);

        $newState = $this->service->toggle($personal->id);
        $this->assertFalse($newState);

        $after = $this->service->effectiveWage($this->employee->id, "2026-03-10");
        $this->assertNotNull($after);
        $this->assertSame($global->id, $after->id);
    }

    public function testInactiveGlobalWageIsIgnored(): void
    {
        $global = $this->wage(["amount" => "100000", "is_active" => false]);

        $this->assertNull($this->service->effectiveWage($this->employee->id, "2026-03-10"));
        $this->assertFalse($global->isActive);
    }

    public function testEffectiveWageRespectsDateRange(): void
    {
        $old = $this->wage([
            "amount" => "90000",
            "effective_from" => "2026-01-01",
            "effective_to" => "2026-03-31",
        ]);
        $new = $this->wage([
            "amount" => "110000",
            "effective_from" => "2026-04-01",
            "effective_to" => "",
        ]);

        $this->assertNull($this->service->effectiveWage($this->employee->id, "2025-12-31"));
        $this->assertSame($old->id, $this->service->effectiveWage($this->employee->id, "2026-03-31")?->id);
        $this->assertSame($new->id, $this->service->effectiveWage($this->employee->id, "2026-04-01")?->id);
        $this->assertSame($new->id, $this->service->effectiveWage($this->employee->id, "2030-01-01")?->id);
    }

    public function testGlobalOverlapIsRejected(): void
    {
        $this->wage([
            "amount" => "100000",
            "effective_from" => "2026-01-01",
            "effective_to" => "2026-06-30",
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/overlap/i');
        $this->wage([
            "amount" => "120000",
            "effective_from" => "2026-06-30",
            "effective_to" => "2026-12-31",
        ]);
    }

    public function testOpenEndedGlobalBlocksLaterWage(): void
    {
        $this->wage(["amount" => "100000", "effective_from" => "2026-01-01", "effective_to" => ""]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/overlap/i');
        $this->wage(["amount" => "120000", "effective_from" => "2027-01-01", "effective_to" => ""]);
    }

    public function testAdjacentNonOverlappingGlobalWagesAllowed(): void
    {
        $first = $this->wage([
            "amount" => "100000",
            "effective_from" => "2026-01-01",
            "effective_to" => "2026-06-30",
        ]);
        $second = $this->wage([
            "amount" => "120000",
            "effective_from" => "2026-07-01",
            "effective_to" => "",
        ]);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(120000.0, $second->amount);
    }

    public function testPersonalOverlapRejectedForSameEmployeeButAllowedForOthers(): void
    {
        $this->wage([
            "employee_id" => (string) $this->employee->id,
            "amount" => "150000",
            "effective_from" => "2026-01-01",
            "effective_to" => "2026-06-30",
        ]);

        $this->wage([
            "employee_id" => (string) $this->otherEmployee->id,
            "amount" => "160000",
            "effective_from" => "2026-01-01",
            "effective_to" => "2026-06-30",
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/overlap/i');
        $this->wage([
            "employee_id" => (string) $this->employee->id,
            "amount" => "170000",
            "effective_from" => "2026-03-01",
            "effective_to" => "2026-09-30",
        ]);
    }

    public function testInactivePersonalWageDoesNotBlockNewActiveWage(): void
    {
        $inactive = $this->wage([
            "employee_id" => (string) $this->employee->id,
            "amount" => "150000",
            "effective_from" => "2026-01-01",
            "effective_to" => "2026-12-31",
            "is_active" => false,
        ]);
        $active = $this->wage([
            "employee_id" => (string) $this->employee->id,
            "amount" => "175000",
            "effective_from" => "2026-01-01",
            "effective_to" => "2026-12-31",
            "is_active" => true,
        ]);

        $this->assertFalse($inactive->isActive);
        $this->assertSame($active->id, $this->service->effectiveWage($this->employee->id, "2026-05-01")?->id);
    }

    public function testUpdateAllowsSameRowRangeAndRejectsOverlapWithOther(): void
    {
        $first = $this->wage([
            "amount" => "100000",
            "effective_from" => "2026-01-01",
            "effective_to" => "2026-06-30",
        ]);
        $second = $this->wage([
            "amount" => "120000",
            "effective_from" => "2026-07-01",
            "effective_to" => "2026-12-31",
        ]);

        $this->service->update($first->id, [
            "employee_id" => "",
            "amount" => "105000",
            "effective_from" => "2026-01-01",
            "effective_to" => "2026-06-30",
            "is_active" => true,
        ]);
        $updated = $this->service->findById($first->id);
        $this->assertNotNull($updated);
        $this->assertSame(105000.0, $updated->amount);

        try {
            $this->service->update($first->id, [
                "employee_id" => "",
                "amount" => "105000",
                "effective_from" => "2026-01-01",
                "effective_to" => "2026-07-15",
                "is_active" => true,
            ]);
            $this->fail("Update yang overlap seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/overlap/i', $exception->getMessage());
        }

        $this->assertSame(120000.0, $this->service->findById($second->id)?->amount);
    }

    public function testValidationErrors(): void
    {
        $cases = [
            "nominal kosong" => ["amount" => "", "expected" => "/nominal/i"],
            "nominal bukan angka" => ["amount" => "abc", "expected" => "/nominal/i"],
            "nominal nol" => ["amount" => "0", "expected" => "/lebih dari 0/i"],
            "nominal negatif" => ["amount" => "-5000", "expected" => "/lebih dari 0/i"],
            "tanggal mulai salah" => ["effective_from" => "2026-02-30", "expected" => "/tanggal mulai/i"],
            "tanggal akhir salah" => ["effective_to" => "31-12-2026", "expected" => "/tanggal akhir/i"],
            "akhir sebelum mulai" => ["effective_from" => "2026-06-01", "effective_to" => "2026-05-31", "expected" => "/harus sama atau setelah/i"],
            "karyawan bukan angka" => ["employee_id" => "abc", "expected" => "/karyawan tidak valid/i"],
            "karyawan tidak ada" => ["employee_id" => "999999", "expected" => "/karyawan tidak ditemukan/i"],
        ];

        foreach ($cases as $label => $case) {
            $expected = $case["expected"];
            unset($case["expected"]);
            try {
                $this->wage($case);
                $this->fail("Kasus '$label' seharusnya ditolak");
            } catch (ValidationException $exception) {
                $this->assertMatchesRegularExpression($expected, $exception->getMessage(), "Kasus: $label");
            }
        }
    }

    public function testCreateNormalizesEmployeeIdZeroAsGlobalAndRoundsAmount(): void
    {
        $wage = $this->wage(["employee_id" => "0", "amount" => "123456.789"]);

        $this->assertNull($wage->employeeId);
        $this->assertSame(123456.79, $wage->amount);
        $this->assertSame($this->adminId(), $wage->createdBy);
    }

    public function testFindAllActiveOnlyFilters(): void
    {
        $active = $this->wage(["amount" => "100000", "is_active" => true]);
        $inactive = $this->wage([
            "employee_id" => (string) $this->employee->id,
            "amount" => "150000",
            "is_active" => false,
        ]);

        $this->assertCount(2, $this->service->findAll());
        $activeOnly = $this->service->findAll(true);
        $this->assertCount(1, $activeOnly);
        $this->assertSame($active->id, $activeOnly[0]->id);
        $this->assertNotSame($inactive->id, $activeOnly[0]->id);
    }

    public function testDeleteAndMissingIdOperations(): void
    {
        $wage = $this->wage(["amount" => "100000"]);

        $this->service->delete($wage->id);
        $this->assertNull($this->service->findById($wage->id));
        $this->assertNull($this->service->effectiveWage($this->employee->id, "2026-03-10"));

        try {
            $this->service->update(999999, [
                "employee_id" => "",
                "amount" => "100000",
                "effective_from" => "2026-01-01",
                "effective_to" => "",
                "is_active" => true,
            ]);
            $this->fail("Update id tidak ada seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("tidak ditemukan", $exception->getMessage());
        }

        try {
            $this->service->toggle(999999);
            $this->fail("Toggle id tidak ada seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("tidak ditemukan", $exception->getMessage());
        }

        $this->expectException(ValidationException::class);
        $this->service->delete(999999);
    }
}
