<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\AttendanceRepository;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\LeaveService;

final class LeaveServiceTest extends TestCase
{
    private LeaveService $service;
    private Employee $employee;
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LeaveService(self::$pdo);
        $this->employee = $this->createEmployee(["name" => "Pengaju Cuti"]);
        $this->adminId = $this->adminId();
    }

    private function attendanceRow(string $date): ?\Programmerkeren\AbsensiOnline\Domain\Attendance
    {
        return (new AttendanceRepository(self::$pdo))->findByEmployeeDate($this->employee->id, $date);
    }

    public function testCreatePendingAndApproveMarksAttendanceDates(): void
    {
        $start = $this->futureDate(2);
        $end = $this->futureDate(4);

        $request = $this->service->create($this->employee->id, "cuti", $start, $end, "Cuti keluarga");

        $this->assertSame("pending", $request->status);
        $this->assertSame("cuti", $request->type);
        $this->assertSame($start, $request->startDate);
        $this->assertSame($end, $request->endDate);
        $this->assertSame("Cuti keluarga", $request->reason);
        $this->assertNull($request->attachment);
        $this->assertNull($request->reviewedBy);

        $this->service->approve($request->id, $this->adminId, "Disetujui");

        $approved = $this->service->findById($request->id);
        $this->assertNotNull($approved);
        $this->assertSame("approved", $approved->status);
        $this->assertSame($this->adminId, $approved->reviewedBy);
        $this->assertNotNull($approved->reviewedAt);
        $this->assertSame("Disetujui", $approved->reviewNote);

        foreach ([$start, $this->futureDate(3), $end] as $date) {
            $attendance = $this->attendanceRow($date);
            $this->assertNotNull($attendance, "Absensi tanggal $date seharusnya dibuat");
            $this->assertSame("cuti", $attendance->status);
            $this->assertNull($attendance->clockInAt);
            $this->assertStringContainsString("Pengajuan #" . $request->id, (string) $attendance->notes);
        }

        $this->assertNull($this->attendanceRow($this->futureDate(1)));
        $this->assertNull($this->attendanceRow($this->futureDate(5)));
    }

    public function testApproveForSakitAndIzinMarksRespectiveStatus(): void
    {
        $sakit = $this->service->create($this->employee->id, "sakit", $this->futureDate(2), $this->futureDate(2), "Demam");
        $izin = $this->service->create($this->employee->id, "izin", $this->futureDate(3), $this->futureDate(3), "Urusan keluarga");

        $this->service->approve($sakit->id, $this->adminId);
        $this->service->approve($izin->id, $this->adminId);

        $this->assertSame("sakit", $this->attendanceRow($this->futureDate(2))?->status);
        $this->assertSame("izin", $this->attendanceRow($this->futureDate(3))?->status);
        $this->assertNull($this->service->findById($sakit->id)?->reviewNote);
    }

    public function testApproveSkipsDateWithExistingClockInAndKeepsNote(): void
    {
        $today = $this->futureDate(2);
        $next = $this->futureDate(3);
        $this->enrollFace($this->employee->id, 0.5);
        (new AttendanceService(self::$pdo))->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            -6.2088,
            106.8456,
            null,
            $today . " 07:50:00"
        );

        $request = $this->service->create($this->employee->id, "cuti", $today, $next, "Libur");
        $this->service->approve($request->id, $this->adminId, "Catatan admin");

        $kept = $this->attendanceRow($today);
        $this->assertNotNull($kept);
        $this->assertSame("hadir", $kept->status);
        $this->assertNotNull($kept->clockInAt);

        $marked = $this->attendanceRow($next);
        $this->assertNotNull($marked);
        $this->assertSame("cuti", $marked->status);

        $approved = $this->service->findById($request->id);
        $this->assertSame("approved", $approved?->status);
        $this->assertStringContainsString("Catatan admin", (string) $approved?->reviewNote);
        $this->assertStringContainsString("dilewati", (string) $approved?->reviewNote);
        $this->assertStringContainsString($today, (string) $approved?->reviewNote);
        $this->assertStringNotContainsString($next, (string) $approved?->reviewNote);
    }

    public function testApproveAllDatesAlreadyClockedInLeavesAttendanceUntouched(): void
    {
        $date = $this->futureDate(2);
        $this->enrollFace($this->employee->id, 0.5);
        (new AttendanceService(self::$pdo))->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            -6.2088,
            106.8456,
            null,
            $date . " 07:50:00"
        );

        $request = $this->service->create($this->employee->id, "izin", $date, $date, "Keperluan");
        $this->service->approve($request->id, $this->adminId);

        $row = $this->attendanceRow($date);
        $this->assertSame("hadir", $row?->status);
        $note = (string) $this->service->findById($request->id)?->reviewNote;
        $this->assertStringContainsString("dilewati", $note);
        $this->assertStringContainsString($date, $note);
    }

    public function testRejectDoesNotMarkAttendance(): void
    {
        $date = $this->futureDate(2);
        $request = $this->service->create($this->employee->id, "cuti", $date, $date, "Cuti");

        $this->service->reject($request->id, $this->adminId, "Kuota habis");

        $rejected = $this->service->findById($request->id);
        $this->assertSame("rejected", $rejected?->status);
        $this->assertSame($this->adminId, $rejected?->reviewedBy);
        $this->assertSame("Kuota habis", $rejected?->reviewNote);
        $this->assertNull($this->attendanceRow($date));
    }

    public function testReviewerCannotApproveOrRejectOwnRequest(): void
    {
        $reviewer = $this->createUser("reviewer@local.test", "admin");
        $linked = $this->createEmployee([
            "name" => "Pemilik Akun",
            "nip" => "OWN001",
            "user_id" => (string) $reviewer->id,
        ]);
        $request = $this->service->create($linked->id, "cuti", $this->futureDate(2), $this->futureDate(2), "Cuti pribadi");

        try {
            $this->service->approve($request->id, $reviewer->id);
            $this->fail("Approve pengajuan sendiri seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/sendiri/i', $exception->getMessage());
        }

        try {
            $this->service->reject($request->id, $reviewer->id);
            $this->fail("Reject pengajuan sendiri seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/sendiri/i', $exception->getMessage());
        }

        $this->assertSame("pending", $this->service->findById($request->id)?->status);

        $this->service->approve($request->id, $this->adminId);
        $this->assertSame("approved", $this->service->findById($request->id)?->status);
    }

    public function testProcessedRequestCannotBeReviewedAgain(): void
    {
        $request = $this->service->create($this->employee->id, "cuti", $this->futureDate(2), $this->futureDate(2), "Cuti");
        $this->service->reject($request->id, $this->adminId);

        try {
            $this->service->approve($request->id, $this->adminId);
            $this->fail("Approve pengajuan yang sudah diproses seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/sudah diproses/i', $exception->getMessage());
        }

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/sudah diproses/i');
        $this->service->reject($request->id, $this->adminId);
    }

    public function testReviewMissingRequestIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/tidak ditemukan/i');
        $this->service->approve(999999, $this->adminId);
    }

    public function testOverlapValidationWithPendingAndApprovedOnly(): void
    {
        $start = $this->futureDate(2);
        $end = $this->futureDate(4);
        $first = $this->service->create($this->employee->id, "cuti", $start, $end, "Cuti pertama");

        try {
            $this->service->create($this->employee->id, "izin", $this->futureDate(4), $this->futureDate(5), "Overlap");
            $this->fail("Pengajuan overlap seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/overlap/i', $exception->getMessage());
        }

        $this->service->reject($first->id, $this->adminId, "Tolak");

        $replacement = $this->service->create($this->employee->id, "izin", $start, $end, "Pengganti");
        $this->assertSame("pending", $replacement->status);

        $this->service->approve($replacement->id, $this->adminId);
        $adjacent = $this->service->create($this->employee->id, "sakit", $this->futureDate(5), $this->futureDate(5), "Setelah cuti");
        $this->assertSame("pending", $adjacent->status);
    }

    public function testCreateValidationCases(): void
    {
        $future = $this->futureDate(2);
        $cases = [
            "tipe salah" => ["cuti_biasa", $future, $future, "alasan", "/jenis/i"],
            "tanggal mulai lampau" => ["cuti", "2020-01-01", "2020-01-02", "alasan", "/mundur/i"],
            "tanggal mulai invalid" => ["cuti", "2026-02-30", $future, "alasan", "/tidak valid/i"],
            "tanggal akhir invalid" => ["cuti", $future, "bukan-tanggal", "alasan", "/tidak valid/i"],
            "akhir sebelum mulai" => ["cuti", $this->futureDate(4), $this->futureDate(2), "alasan", "/setelah/i"],
            "alasan kosong" => ["cuti", $future, $future, "   ", "/alasan/i"],
            "alasan terlalu panjang" => ["cuti", $future, $future, str_repeat("a", 501), "/500/i"],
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
        $inactive = $this->createEmployee(["name" => "Nonaktif", "nip" => "NON001", "is_active" => false]);

        try {
            $this->service->create(999999, "cuti", $this->futureDate(2), $this->futureDate(2), "alasan");
            $this->fail("Karyawan tidak ditemukan seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/tidak ditemukan|nonaktif/i', $exception->getMessage());
        }

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/tidak ditemukan|nonaktif/i');
        $this->service->create($inactive->id, "cuti", $this->futureDate(2), $this->futureDate(2), "alasan");
    }

    public function testFindAllFiltersByStatusAndEmployee(): void
    {
        $other = $this->createEmployee(["name" => "Karyawan Lain", "nip" => "OTH001"]);

        $pending = $this->service->create($this->employee->id, "cuti", $this->futureDate(2), $this->futureDate(2), "P");
        $approved = $this->service->create($this->employee->id, "izin", $this->futureDate(3), $this->futureDate(3), "A");
        $rejected = $this->service->create($other->id, "sakit", $this->futureDate(2), $this->futureDate(2), "R");
        $this->service->approve($approved->id, $this->adminId);
        $this->service->reject($rejected->id, $this->adminId);

        $this->assertCount(3, $this->service->findAll());
        $this->assertSame($pending->id, $this->service->findAll("pending")[0]->id);
        $this->assertCount(1, $this->service->findAll("pending"));
        $this->assertCount(1, $this->service->findAll("approved"));
        $this->assertCount(1, $this->service->findAll("rejected"));
        $this->assertSame($approved->id, $this->service->findAll("approved")[0]->id);
        $this->assertCount(2, $this->service->findAll(null, $this->employee->id));
        $this->assertCount(1, $this->service->findAll(null, $other->id));
        $this->assertCount(1, $this->service->findAll("rejected", $other->id));
        $this->assertNull($this->service->findById(999999));
        $this->assertSame($this->employee->name, $this->service->findById($pending->id)?->employeeName);
    }
}
