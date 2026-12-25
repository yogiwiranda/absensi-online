<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\OvertimeService;

final class OvertimeServiceTest extends TestCase
{
    private OvertimeService $service;
    private Employee $employee;
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new OvertimeService(self::$pdo);
        $this->employee = $this->createEmployee(["name" => "Pekerja Lembur"]);
        $this->adminId = $this->adminId();
    }

    public function testCreateComputesDurationAndNormalizesTime(): void
    {
        $date = $this->futureDate(2);
        $request = $this->service->create($this->employee->id, $date, "17:00", "19:30", "Rapikan laporan");

        $this->assertSame("pending", $request->status);
        $this->assertSame($date, $request->overtimeDate);
        $this->assertSame("17:00", $request->startTime);
        $this->assertSame("19:30", $request->endTime);
        $this->assertSame(150, $request->durationMinutes);
        $this->assertSame("Rapikan laporan", $request->description);
        $this->assertNull($request->reviewedBy);

        $withSeconds = $this->service->create(
            $this->employee->id,
            $this->futureDate(3),
            "08:05:45",
            "09:10:00",
            "Dengan detik"
        );
        $this->assertSame("08:05", $withSeconds->startTime);
        $this->assertSame("09:10", $withSeconds->endTime);
        $this->assertSame(65, $withSeconds->durationMinutes);
    }

    public function testCreateAllowsSameDayNonOverlappingSlotsAndOtherEmployees(): void
    {
        $date = $this->futureDate(2);
        $first = $this->service->create($this->employee->id, $date, "17:00", "19:00", "Sesi 1");
        $adjacent = $this->service->create($this->employee->id, $date, "19:00", "21:00", "Sesi 2");
        $morning = $this->service->create($this->employee->id, $date, "07:00", "08:00", "Pagi");

        $other = $this->createEmployee(["name" => "Kolega", "nip" => "KOL001"]);
        $sameSlot = $this->service->create($other->id, $date, "17:00", "19:00", "Kolega lembur");

        $this->assertNotSame($first->id, $adjacent->id);
        $this->assertNotSame($first->id, $morning->id);
        $this->assertSame(120, $adjacent->durationMinutes);
        $this->assertSame($date, $sameSlot->overtimeDate);
    }

    public function testOverlapWithPendingAndApprovedIsRejected(): void
    {
        $date = $this->futureDate(2);
        $existing = $this->service->create($this->employee->id, $date, "17:00", "19:00", "Awal");

        foreach ([["18:00", "20:00"], ["17:30", "18:30"], ["16:30", "17:30"], ["17:00", "19:00"]] as [$start, $end]) {
            try {
                $this->service->create($this->employee->id, $date, $start, $end, "Bentrok");
                $this->fail("Slot $start-$end seharusnya ditolak karena overlap");
            } catch (ValidationException $exception) {
                $this->assertMatchesRegularExpression('/overlap/i', $exception->getMessage());
            }
        }

        $this->service->approve($existing->id, $this->adminId);
        try {
            $this->service->create($this->employee->id, $date, "18:00", "20:00", "Bentrok approved");
            $this->fail("Overlap dengan lembur approved seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/overlap/i', $exception->getMessage());
        }

        $rejected = $this->service->create($this->employee->id, $this->futureDate(3), "17:00", "19:00", "Ditolak");
        $this->service->reject($rejected->id, $this->adminId);
        $replacement = $this->service->create($this->employee->id, $this->futureDate(3), "17:00", "19:00", "Pengganti");
        $this->assertSame("pending", $replacement->status);
    }

    public function testApproveAndRejectUpdateReviewFields(): void
    {
        $approvedRequest = $this->service->create($this->employee->id, $this->futureDate(2), "17:00", "18:00", "Disetujui");
        $this->service->approve($approvedRequest->id, $this->adminId, "Silakan");

        $approved = $this->service->findById($approvedRequest->id);
        $this->assertSame("approved", $approved?->status);
        $this->assertSame($this->adminId, $approved?->reviewedBy);
        $this->assertNotNull($approved?->reviewedAt);
        $this->assertSame("Silakan", $approved?->reviewNote);

        $rejectedRequest = $this->service->create($this->employee->id, $this->futureDate(3), "17:00", "18:00", "Ditolak");
        $this->service->reject($rejectedRequest->id, $this->adminId);
        $rejected = $this->service->findById($rejectedRequest->id);
        $this->assertSame("rejected", $rejected?->status);
        $this->assertNull($rejected?->reviewNote);
        $this->assertNotNull($rejected?->reviewedAt);
    }

    public function testProcessedOrMissingRequestCannotBeReviewed(): void
    {
        $request = $this->service->create($this->employee->id, $this->futureDate(2), "17:00", "18:00", "Sekali");
        $this->service->approve($request->id, $this->adminId);

        try {
            $this->service->approve($request->id, $this->adminId);
            $this->fail("Approve ulang seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/sudah diproses/i', $exception->getMessage());
        }

        try {
            $this->service->reject($request->id, $this->adminId);
            $this->fail("Reject setelah approved seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/sudah diproses/i', $exception->getMessage());
        }

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/tidak ditemukan/i');
        $this->service->approve(999999, $this->adminId);
    }

    public function testReviewerCannotReviewOwnOvertime(): void
    {
        $reviewer = $this->createUser("reviewer.lembur@local.test", "admin");
        $linked = $this->createEmployee([
            "name" => "Pemilik Lembur",
            "nip" => "OL001",
            "user_id" => (string) $reviewer->id,
        ]);
        $request = $this->service->create($linked->id, $this->futureDate(2), "17:00", "18:00", "Lembur sendiri");

        try {
            $this->service->approve($request->id, $reviewer->id);
            $this->fail("Approve lembur sendiri seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/sendiri/i', $exception->getMessage());
        }

        try {
            $this->service->reject($request->id, $reviewer->id);
            $this->fail("Reject lembur sendiri seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/sendiri/i', $exception->getMessage());
        }

        $this->assertSame("pending", $this->service->findById($request->id)?->status);

        $this->service->approve($request->id, $this->adminId, "Admin lain");
        $this->assertSame("approved", $this->service->findById($request->id)?->status);
    }

    public function testCreateValidationCases(): void
    {
        $future = $this->futureDate(2);
        $cases = [
            "tanggal lampau" => ["2020-01-01", "17:00", "18:00", "uraian", "/mundur/i"],
            "tanggal invalid" => ["2026-02-30", "17:00", "18:00", "uraian", "/tidak valid/i"],
            "jam mulai invalid" => [$future, "25:00", "26:00", "uraian", "/jam mulai/i"],
            "jam mulai format salah" => [$future, "7:00", "08:00", "uraian", "/jam mulai/i"],
            "jam selesai invalid" => [$future, "17:00", "17:99", "uraian", "/jam selesai/i"],
            "selesai sama dengan mulai" => [$future, "17:00", "17:00", "uraian", "/lebih besar/i"],
            "selesai sebelum mulai" => [$future, "18:00", "17:00", "uraian", "/lebih besar/i"],
            "lintas tengah malam" => [$future, "23:00", "01:00", "uraian", "/lebih besar/i"],
            "uraian kosong" => [$future, "17:00", "18:00", "   ", "/uraian/i"],
            "uraian terlalu panjang" => [$future, "17:00", "18:00", str_repeat("x", 501), "/500/i"],
        ];

        foreach ($cases as $label => $case) {
            try {
                $this->service->create($this->employee->id, $case[0], $case[1], $case[2], $case[3]);
                $this->fail("Kasus '$label' seharusnya ditolak");
            } catch (ValidationException $exception) {
                $this->assertMatchesRegularExpression($case[4], $exception->getMessage(), "Kasus: $label");
            }
        }
    }

    public function testCreateRejectsMissingOrInactiveEmployee(): void
    {
        $inactive = $this->createEmployee(["name" => "Nonaktif Lembur", "nip" => "ON001", "is_active" => false]);
        $future = $this->futureDate(2);

        try {
            $this->service->create(999999, $future, "17:00", "18:00", "uraian");
            $this->fail("Karyawan tidak ditemukan seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/tidak ditemukan|nonaktif/i', $exception->getMessage());
        }

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/tidak ditemukan|nonaktif/i');
        $this->service->create($inactive->id, $future, "17:00", "18:00", "uraian");
    }

    public function testFindAllFiltersByStatusAndEmployee(): void
    {
        $other = $this->createEmployee(["name" => "Kolega Lain", "nip" => "OKL001"]);

        $pending = $this->service->create($this->employee->id, $this->futureDate(2), "17:00", "18:00", "Pending");
        $approved = $this->service->create($this->employee->id, $this->futureDate(3), "17:00", "18:00", "Approved");
        $rejected = $this->service->create($other->id, $this->futureDate(2), "17:00", "18:00", "Rejected");
        $this->service->approve($approved->id, $this->adminId);
        $this->service->reject($rejected->id, $this->adminId);

        $this->assertCount(3, $this->service->findAll());
        $this->assertCount(1, $this->service->findAll("pending"));
        $this->assertSame($pending->id, $this->service->findAll("pending")[0]->id);
        $this->assertSame($approved->id, $this->service->findAll("approved")[0]->id);
        $this->assertSame($rejected->id, $this->service->findAll("rejected")[0]->id);
        $this->assertCount(2, $this->service->findAll(null, $this->employee->id));
        $this->assertCount(1, $this->service->findAll(null, $other->id));
        $this->assertCount(1, $this->service->findAll("rejected", $other->id));
        $this->assertNull($this->service->findById(999999));
        $this->assertSame($this->employee->name, $this->service->findById($pending->id)?->employeeName);
    }
}
