<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\AttendanceRepository;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\SettingService;

final class AttendanceServiceTest extends TestCase
{
    private const LAT = -6.2088;
    private const LNG = 106.8456;

    private AttendanceService $service;
    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AttendanceService(self::$pdo);
        $this->employee = $this->createEmployee(["name" => "Karyawan Absen"]);
    }

    private function attendanceCount(): int
    {
        return (int) self::$pdo->query("SELECT COUNT(*) FROM attendances")->fetchColumn();
    }

    private function photoFullPath(?string $relative): string
    {
        return rtrim(UPLOAD_PATH, "/") . "/" . ltrim((string) $relative, "/");
    }

    public function testHaversineDistance(): void
    {
        $this->assertEqualsWithDelta(0.0, AttendanceService::haversineMeters(self::LAT, self::LNG, self::LAT, self::LNG), 0.0001);
        $this->assertEqualsWithDelta(111195.0, AttendanceService::haversineMeters(0.0, 0.0, 1.0, 0.0), 50.0);
    }

    public function testClockInOnTimeWithinRadiusStoresCameraPhoto(): void
    {
        $attendance = $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 07:50:00"
        );

        $this->assertSame("2026-12-01", $attendance->attendanceDate);
        $this->assertSame("2026-12-01 07:50:00", $attendance->clockInAt);
        $this->assertSame("hadir", $attendance->status);
        $this->assertSame(0, $attendance->clockInDistanceM);
        $this->assertStringStartsWith("attendance/", (string) $attendance->clockInPhoto);
        $this->assertFileExists($this->photoFullPath($attendance->clockInPhoto));
        $this->assertSame(1, $this->attendanceCount());
    }

    public function testClockInSlightOffsetWithinRadiusIsHadir(): void
    {
        $lat = self::LAT + 0.0005;
        $attendance = $this->service->clockIn(
            $this->employee->id,
            $lat,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 07:55:00"
        );

        $this->assertSame("hadir", $attendance->status);
        $this->assertGreaterThan(40, $attendance->clockInDistanceM);
        $this->assertLessThan(70, $attendance->clockInDistanceM);
    }

    public function testClockInAtExactToleranceBoundaryIsNotLate(): void
    {
        $attendance = $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 08:15:00"
        );

        $this->assertSame("hadir", $attendance->status);
    }

    public function testClockInAfterToleranceIsTerlambat(): void
    {
        $attendance = $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 08:16:00"
        );

        $this->assertSame("terlambat", $attendance->status);
    }

    public function testClockInUsesConfiguredWorkStartTime(): void
    {
        (new SettingService(self::$pdo))->set("work_start_time", "09:00");
        (new SettingService(self::$pdo))->set("late_tolerance_min", "0");

        $onTime = $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 09:00:00"
        );
        $this->assertSame("hadir", $onTime->status);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/sudah/i');
        $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 09:01:00"
        );
    }

    public function testClockInRequiresCameraPhoto(): void
    {
        try {
            $this->service->clockIn(
                $this->employee->id,
                self::LAT,
                self::LNG,
                null,
                "2026-12-01 07:50:00"
            );
            $this->fail("Clock in tanpa foto seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/foto/i', $exception->getMessage());
        }

        $this->assertSame(0, $this->attendanceCount());
    }

    public function testClockInRejectsInvalidPhotoDataUrl(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/format foto/i');

        $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            "bukan-data-url",
            "2026-12-01 07:50:00"
        );
    }

    public function testClockInRejectsNonImagePhotoPayload(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/format foto/i');

        $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            "data:image/jpeg;base64," . base64_encode("bukan gambar sungguhan"),
            "2026-12-01 07:50:00"
        );
    }

    public function testClockInAllowsMissingPhotoWhenPhotoOptional(): void
    {
        $attendance = $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 07:50:00",
            false
        );

        $this->assertSame("hadir", $attendance->status);
        $this->assertNull($attendance->clockInPhoto);
        $this->assertSame(1, $this->attendanceCount());
    }

    public function testClockInRejectsOutsideRadius(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/radius/i');

        $this->service->clockIn(
            $this->employee->id,
            self::LAT + 0.01,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 07:50:00"
        );
    }

    public function testClockInRejectsInvalidCoordinates(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/koordinat/i');

        $this->service->clockIn(
            $this->employee->id,
            "bukan-angka",
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 07:50:00"
        );
    }

    public function testClockInRejectsOutOfRangeCoordinates(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/jangkauan/i');

        $this->service->clockIn(
            $this->employee->id,
            -95,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 07:50:00"
        );
    }

    public function testClockInRejectsDuplicateSameDay(): void
    {
        $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 07:50:00"
        );

        try {
            $this->service->clockIn(
                $this->employee->id,
                self::LAT,
                self::LNG,
                $this->photoDataUrl(),
                "2026-12-01 09:00:00"
            );
            $this->fail("Clock in kedua pada hari yang sama seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/sudah/i', $exception->getMessage());
        }

        $this->assertSame(1, $this->attendanceCount());

        $nextDay = $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-02 07:50:00"
        );
        $this->assertSame("2026-12-02", $nextDay->attendanceDate);
        $this->assertSame(2, $this->attendanceCount());
    }

    public function testClockInRejectsMissingOrInactiveEmployee(): void
    {
        $inactive = $this->createEmployee(["name" => "Nonaktif", "is_active" => false]);

        try {
            $this->service->clockIn(999999, self::LAT, self::LNG, $this->photoDataUrl(), "2026-12-01 07:50:00");
            $this->fail("Karyawan tidak ditemukan seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("tidak ditemukan", $exception->getMessage());
        }

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/nonaktif/i');
        $this->service->clockIn($inactive->id, self::LAT, self::LNG, $this->photoDataUrl(), "2026-12-01 07:50:00");
    }

    public function testClockOutRequiresClockIn(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/belum melakukan clock in/i');

        $this->service->clockOut(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 17:00:00"
        );
    }

    public function testClockOutRecordsTimeAndRejectsSecondClockOut(): void
    {
        $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 07:50:00"
        );

        $attendance = $this->service->clockOut(
            $this->employee->id,
            self::LAT + 0.0003,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 17:05:00"
        );

        $this->assertSame("2026-12-01 17:05:00", $attendance->clockOutAt);
        $this->assertSame("hadir", $attendance->status);
        $this->assertGreaterThan(20, $attendance->clockOutDistanceM);
        $this->assertLessThan(50, $attendance->clockOutDistanceM);
        $this->assertStringStartsWith("attendance/", (string) $attendance->clockInPhoto);
        $this->assertStringStartsWith("attendance/", (string) $attendance->clockOutPhoto);
        $this->assertFileExists($this->photoFullPath($attendance->clockOutPhoto));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/sudah melakukan clock out/i');
        $this->service->clockOut(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 18:00:00"
        );
    }

    public function testClockOutRequiresPhotoAndRejectsOutsideRadius(): void
    {
        $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "2026-12-01 07:50:00"
        );

        try {
            $this->service->clockOut(
                $this->employee->id,
                self::LAT,
                self::LNG,
                null,
                "2026-12-01 17:00:00"
            );
            $this->fail("Clock out tanpa foto seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/foto/i', $exception->getMessage());
        }

        try {
            $this->service->clockOut(
                $this->employee->id,
                self::LAT + 0.02,
                self::LNG,
                $this->photoDataUrl(),
                "2026-12-01 17:00:00"
            );
            $this->fail("Clock out di luar radius seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/radius/i', $exception->getMessage());
        }

        $row = (new AttendanceRepository(self::$pdo))->findByEmployeeDate($this->employee->id, "2026-12-01");
        $this->assertNotNull($row);
        $this->assertNull($row->clockOutAt);
        $this->assertNull($row->clockOutLat);
        $this->assertNull($row->clockOutPhoto);
    }

    public function testClockOutAllowsMissingPhotoWhenPhotoOptional(): void
    {
        $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 07:50:00",
            false
        );

        $attendance = $this->service->clockOut(
            $this->employee->id,
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 17:00:00",
            false
        );

        $this->assertSame("2026-12-01 17:00:00", $attendance->clockOutAt);
        $this->assertNull($attendance->clockInPhoto);
        $this->assertNull($attendance->clockOutPhoto);
    }

    public function testInvalidTimeFormatIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/format waktu/i');

        $this->service->clockIn(
            $this->employee->id,
            self::LAT,
            self::LNG,
            $this->photoDataUrl(),
            "bukan-tanggal"
        );
    }
}
