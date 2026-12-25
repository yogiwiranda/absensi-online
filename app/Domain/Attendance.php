<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Domain;

class Attendance
{
    public function __construct(
        public int $id,
        public int $employeeId,
        public string $attendanceDate,
        public ?string $clockInAt,
        public ?string $clockOutAt,
        public ?float $clockInLat,
        public ?float $clockInLng,
        public ?float $clockOutLat,
        public ?float $clockOutLng,
        public ?int $clockInDistanceM,
        public ?int $clockOutDistanceM,
        public ?string $clockInPhoto,
        public ?string $clockOutPhoto,
        public ?float $clockInFaceScore,
        public ?float $clockOutFaceScore,
        public string $status,
        public ?string $notes = null,
        public ?string $employeeName = null,
        public ?string $employeeNip = null,
        public ?string $employeeCategory = null,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row["id"],
            employeeId: (int) $row["employee_id"],
            attendanceDate: $row["attendance_date"],
            clockInAt: $row["clock_in_at"] ?? null,
            clockOutAt: $row["clock_out_at"] ?? null,
            clockInLat: $row["clock_in_lat"] === null ? null : (float) $row["clock_in_lat"],
            clockInLng: $row["clock_in_lng"] === null ? null : (float) $row["clock_in_lng"],
            clockOutLat: $row["clock_out_lat"] === null ? null : (float) $row["clock_out_lat"],
            clockOutLng: $row["clock_out_lng"] === null ? null : (float) $row["clock_out_lng"],
            clockInDistanceM: $row["clock_in_distance_m"] === null ? null : (int) $row["clock_in_distance_m"],
            clockOutDistanceM: $row["clock_out_distance_m"] === null ? null : (int) $row["clock_out_distance_m"],
            clockInPhoto: $row["clock_in_photo"] ?? null,
            clockOutPhoto: $row["clock_out_photo"] ?? null,
            clockInFaceScore: $row["clock_in_face_score"] === null ? null : (float) $row["clock_in_face_score"],
            clockOutFaceScore: $row["clock_out_face_score"] === null ? null : (float) $row["clock_out_face_score"],
            status: $row["status"],
            notes: $row["notes"] ?? null,
            employeeName: $row["employee_name"] ?? null,
            employeeNip: $row["employee_nip"] ?? null,
            employeeCategory: $row["employee_category"] ?? null,
        );
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            "hadir" => "Hadir",
            "terlambat" => "Terlambat",
            "cuti" => "Cuti",
            "izin" => "Izin",
            "sakit" => "Sakit",
            "alpha" => "Alpha",
            default => ucfirst($status),
        };
    }
}
