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
        $this->enrollFace($this->employee->id, 0.5);
    }

    private function attendanceCount(): int
    {
        return (int) self::$pdo->query("SELECT COUNT(*) FROM attendances")->fetchColumn();
    }

    public function testHaversineAndEuclideanDistance(): void
    {
        $this->assertSame(0.0, AttendanceService::euclideanDistance([0, 0], [0, 0]));
        $this->assertEqualsWithDelta(5.0, AttendanceService::euclideanDistance([0, 0], [3, 4]), 0.0001);
        $this->assertEqualsWithDelta(0.0, AttendanceService::haversineMeters(self::LAT, self::LNG, self::LAT, self::LNG), 0.0001);
        $this->assertEqualsWithDelta(111195.0, AttendanceService::haversineMeters(0.0, 0.0, 1.0, 0.0), 50.0);
    }

    public function testClockInOnTimeWithinRadius(): void
    {
        $attendance = $this->service->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 07:50:00"
        );

        $this->assertSame("2026-12-01", $attendance->attendanceDate);
        $this->assertSame("2026-12-01 07:50:00", $attendance->clockInAt);
        $this->assertSame("hadir", $attendance->status);
        $this->assertSame(0, $attendance->clockInDistanceM);
        $this->assertEqualsWithDelta(0.0, (float) $attendance->clockInFaceScore, 0.0001);
        $this->assertSame(1, $this->attendanceCount());
    }

    public function testClockInSlightOffsetWithinRadiusIsHadir(): void
    {
        $lat = self::LAT + 0.0005;
        $attendance = $this->service->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            $lat,
            self::LNG,
            null,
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
            $this->descriptor(0.5),
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 08:15:00"
        );

        $this->assertSame("hadir", $attendance->status);
    }

    public function testClockInAfterToleranceIsTerlambat(): void
    {
        $attendance = $this->service->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            self::LAT,
            self::LNG,
            null,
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
            $this->descriptor(0.5),
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 09:00:00"
        );
        $this->assertSame("hadir", $onTime->status);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/sudah/i');
        $this->service->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 09:01:00"
        );
    }

    public function testClockInRejectsWrongFace(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/wajah/i');

        try {
            $this->service->clockIn(
                $this->employee->id,
                $this->descriptor(0.8),
                self::LAT,
                self::LNG,
                null,
                "2026-12-01 07:50:00"
            );
        } finally {
            $this->assertSame(0, $this->attendanceCount());
        }
    }

    public function testClockInAtExactThresholdPassesAndAboveFails(): void
    {
        $this->enrollFace($this->employee->id, 0.5);

        $base = $this->descriptor(0.5);
        $belowThreshold = $base;
        $belowThreshold[0] = 0.5 + 0.59;
        $attendance = $this->service->clockIn(
            $this->employee->id,
            $belowThreshold,
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 07:50:00"
        );
        $this->assertEqualsWithDelta(0.59, (float) $attendance->clockInFaceScore, 0.0001);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/wajah/i');
        $above = $base;
        $above[0] = 0.5 + 0.61;
        $this->service->clockIn(
            $this->employee->id,
            $above,
            self::LAT,
            self::LNG,
            null,
            "2026-12-02 07:50:00"
        );
    }

    public function testClockInRespectsConfiguredFaceThreshold(): void
    {
        (new SettingService(self::$pdo))->set("face_match_threshold", "3.5");

        $attendance = $this->service->clockIn(
            $this->employee->id,
            $this->descriptor(0.8),
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 07:50:00"
        );

        $this->assertSame("hadir", $attendance->status);
        $this->assertGreaterThan(3.0, (float) $attendance->clockInFaceScore);
    }

    public function testClockInRejectsEmployeeWithoutFaceEnrollment(): void
    {
        $plain = $this->createEmployee(["name" => "Belum Enroll"]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/wajah|enrollment|daftar/i');

        $this->service->clockIn(
            $plain->id,
            $this->descriptor(0.5),
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 07:50:00"
        );
    }

    public function testClockInRejectsInvalidDescriptorLength(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/descriptor|wajah/i');

        $this->service->clockIn(
            $this->employee->id,
            array_fill(0, 10, 0.5),
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 07:50:00"
        );
    }

    public function testClockInRejectsOutsideRadius(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/radius/i');

        $this->service->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            self::LAT + 0.01,
            self::LNG,
            null,
            "2026-12-01 07:50:00"
        );
    }

    public function testClockInRejectsInvalidCoordinates(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/koordinat/i');

        $this->service->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            "bukan-angka",
            self::LNG,
            null,
            "2026-12-01 07:50:00"
        );
    }

    public function testClockInRejectsOutOfRangeCoordinates(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/jangkauan/i');

        $this->service->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            -95,
            self::LNG,
            null,
            "2026-12-01 07:50:00"
        );
    }

    public function testClockInRejectsDuplicateSameDay(): void
    {
        $this->service->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 07:50:00"
        );

        try {
            $this->service->clockIn(
                $this->employee->id,
                $this->descriptor(0.5),
                self::LAT,
                self::LNG,
                null,
                "2026-12-01 09:00:00"
            );
            $this->fail("Clock in kedua pada hari yang sama seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/sudah/i', $exception->getMessage());
        }

        $this->assertSame(1, $this->attendanceCount());

        $nextDay = $this->service->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            self::LAT,
            self::LNG,
            null,
            "2026-12-02 07:50:00"
        );
        $this->assertSame("2026-12-02", $nextDay->attendanceDate);
        $this->assertSame(2, $this->attendanceCount());
    }

    public function testClockInRejectsMissingOrInactiveEmployee(): void
    {
        $inactive = $this->createEmployee(["name" => "Nonaktif", "is_active" => false]);
        $this->enrollFace($inactive->id, 0.5);

        try {
            $this->service->clockIn(999999, $this->descriptor(0.5), self::LAT, self::LNG, null, "2026-12-01 07:50:00");
            $this->fail("Karyawan tidak ditemukan seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertStringContainsString("tidak ditemukan", $exception->getMessage());
        }

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/nonaktif/i');
        $this->service->clockIn($inactive->id, $this->descriptor(0.5), self::LAT, self::LNG, null, "2026-12-01 07:50:00");
    }

    public function testClockOutRequiresClockIn(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/belum melakukan clock in/i');

        $this->service->clockOut(
            $this->employee->id,
            $this->descriptor(0.5),
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 17:00:00"
        );
    }

    public function testClockOutRecordsTimeAndRejectsSecondClockOut(): void
    {
        $this->service->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 07:50:00"
        );

        $attendance = $this->service->clockOut(
            $this->employee->id,
            $this->descriptor(0.5),
            self::LAT + 0.0003,
            self::LNG,
            null,
            "2026-12-01 17:05:00"
        );

        $this->assertSame("2026-12-01 17:05:00", $attendance->clockOutAt);
        $this->assertSame("hadir", $attendance->status);
        $this->assertGreaterThan(20, $attendance->clockOutDistanceM);
        $this->assertLessThan(50, $attendance->clockOutDistanceM);
        $this->assertEqualsWithDelta(0.0, (float) $attendance->clockOutFaceScore, 0.0001);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/sudah melakukan clock out/i');
        $this->service->clockOut(
            $this->employee->id,
            $this->descriptor(0.5),
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 18:00:00"
        );
    }

    public function testClockOutRejectsWrongFaceAndOutsideRadius(): void
    {
        $this->service->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            self::LAT,
            self::LNG,
            null,
            "2026-12-01 07:50:00"
        );

        try {
            $this->service->clockOut(
                $this->employee->id,
                $this->descriptor(0.9),
                self::LAT,
                self::LNG,
                null,
                "2026-12-01 17:00:00"
            );
            $this->fail("Clock out dengan wajah salah seharusnya ditolak");
        } catch (ValidationException $exception) {
            $this->assertMatchesRegularExpression('/wajah/i', $exception->getMessage());
        }

        try {
            $this->service->clockOut(
                $this->employee->id,
                $this->descriptor(0.5),
                self::LAT + 0.02,
                self::LNG,
                null,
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
    }

    public function testInvalidTimeFormatIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessageMatches('/format waktu/i');

        $this->service->clockIn(
            $this->employee->id,
            $this->descriptor(0.5),
            self::LAT,
            self::LNG,
            null,
            "bukan-tanggal"
        );
    }
}
