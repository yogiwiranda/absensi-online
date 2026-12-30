<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Repository;

use InvalidArgumentException;
use PDO;
use Programmerkeren\AbsensiOnline\Domain\Attendance;

class AttendanceRepository
{
    private const SELECT = "SELECT a.*, e.name AS employee_name, e.nip AS employee_nip, e.category AS employee_category
        FROM attendances a JOIN employees e ON e.id = a.employee_id";

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findById(int $id): ?Attendance
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE a.id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row === false ? null : Attendance::fromRow($row);
    }

    public function findByEmployeeDate(int $employeeId, string $date): ?Attendance
    {
        $stmt = $this->pdo->prepare(self::SELECT . " WHERE a.employee_id = ? AND a.attendance_date = ?");
        $stmt->execute([$employeeId, $date]);
        $row = $stmt->fetch();

        return $row === false ? null : Attendance::fromRow($row);
    }

    public function findOpenForEmployee(int $employeeId, string $sinceDateTime): ?Attendance
    {
        $stmt = $this->pdo->prepare(
            self::SELECT . " WHERE a.employee_id = ? AND a.clock_in_at IS NOT NULL AND a.clock_out_at IS NULL
                AND a.clock_in_at >= ? ORDER BY a.clock_in_at DESC, a.id DESC LIMIT 1"
        );
        $stmt->execute([$employeeId, $sinceDateTime]);
        $row = $stmt->fetch();

        return $row === false ? null : Attendance::fromRow($row);
    }

    public function findLatestSince(int $employeeId, string $sinceDateTime): ?Attendance
    {
        $stmt = $this->pdo->prepare(
            self::SELECT . " WHERE a.employee_id = ? AND a.clock_in_at IS NOT NULL AND a.clock_in_at >= ?
                ORDER BY a.clock_in_at DESC, a.id DESC LIMIT 1"
        );
        $stmt->execute([$employeeId, $sinceDateTime]);
        $row = $stmt->fetch();

        return $row === false ? null : Attendance::fromRow($row);
    }

    /** @return Attendance[] */
    public function findByEmployeeRange(int $employeeId, string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            self::SELECT . " WHERE a.employee_id = ? AND a.attendance_date BETWEEN ? AND ? ORDER BY a.attendance_date DESC"
        );
        $stmt->execute([$employeeId, $from, $to]);

        return array_map(static fn (array $row) => Attendance::fromRow($row), $stmt->fetchAll());
    }

    /** @return Attendance[] */
    public function findByPeriod(int $employeeId, string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            self::SELECT . " WHERE a.employee_id = ? AND a.attendance_date BETWEEN ? AND ? ORDER BY a.attendance_date ASC"
        );
        $stmt->execute([$employeeId, $from, $to]);

        return array_map(static fn (array $row) => Attendance::fromRow($row), $stmt->fetchAll());
    }

    /**
     * @param int[] $employeeIds
     * @return Attendance[]
     */
    public function findIncompletePaidForEmployeesInRange(array $employeeIds, string $from, string $to): array
    {
        $employeeIds = array_values(array_unique(array_map("intval", $employeeIds)));
        if ($employeeIds === []) {
            return [];
        }

        $placeholders = implode(",", array_fill(0, count($employeeIds), "?"));
        $stmt = $this->pdo->prepare(
            self::SELECT . " WHERE a.employee_id IN (" . $placeholders . ")
                AND a.attendance_date BETWEEN ? AND ?
                AND a.status IN ('hadir', 'terlambat')
                AND (a.clock_in_at IS NULL OR a.clock_out_at IS NULL)
                ORDER BY a.attendance_date ASC, e.name ASC"
        );
        $stmt->execute([...$employeeIds, $from, $to]);

        return array_map(static fn (array $row) => Attendance::fromRow($row), $stmt->fetchAll());
    }

    /**
     * @param int[] $employeeIds
     * @return Attendance[]
     */
    public function findPaidForEmployeesInRange(array $employeeIds, string $from, string $to): array
    {
        $employeeIds = array_values(array_unique(array_map("intval", $employeeIds)));
        if ($employeeIds === []) {
            return [];
        }

        $placeholders = implode(",", array_fill(0, count($employeeIds), "?"));
        $stmt = $this->pdo->prepare(
            self::SELECT . " WHERE a.employee_id IN (" . $placeholders . ")
                AND a.attendance_date BETWEEN ? AND ?
                AND a.status IN ('hadir', 'terlambat')
                ORDER BY a.employee_id ASC, a.attendance_date ASC"
        );
        $stmt->execute([...$employeeIds, $from, $to]);

        return array_map(static fn (array $row) => Attendance::fromRow($row), $stmt->fetchAll());
    }

    /** @return Attendance[] */
    public function findAll(?int $employeeId = null, ?string $from = null, ?string $to = null, ?string $status = null, ?int $limit = null, ?string $shift = null): array
    {
        $sql = self::SELECT . " WHERE 1=1";
        $params = [];

        if ($employeeId !== null) {
            $sql .= " AND a.employee_id = ?";
            $params[] = $employeeId;
        }
        if ($from !== null && $from !== "") {
            $sql .= " AND a.attendance_date >= ?";
            $params[] = $from;
        }
        if ($to !== null && $to !== "") {
            $sql .= " AND a.attendance_date <= ?";
            $params[] = $to;
        }
        if ($status !== null && $status !== "") {
            $sql .= " AND a.status = ?";
            $params[] = $status;
        }
        if ($shift !== null && $shift !== "") {
            $sql .= " AND a.shift = ?";
            $params[] = $shift;
        }
        $sql .= " ORDER BY a.attendance_date DESC, a.clock_in_at DESC, a.id DESC";
        if ($limit !== null) {
            $sql .= " LIMIT " . (int) $limit;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(static fn (array $row) => Attendance::fromRow($row), $stmt->fetchAll());
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): Attendance
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO attendances (employee_id, attendance_date, shift, clock_in_at, clock_in_lat, clock_in_lng,
                clock_in_distance_m, clock_in_photo, status, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $data["employee_id"],
            $data["attendance_date"],
            $data["shift"] ?? "non_shift",
            $data["clock_in_at"] ?? null,
            $data["clock_in_lat"] ?? null,
            $data["clock_in_lng"] ?? null,
            $data["clock_in_distance_m"] ?? null,
            $data["clock_in_photo"] ?? null,
            $data["status"] ?? "hadir",
            $data["notes"] ?? null,
        ]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /** @param array<string,mixed> $data */
    public function updateClockOut(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE attendances SET clock_out_at = ?, clock_out_lat = ?, clock_out_lng = ?,
                clock_out_distance_m = ?, clock_out_photo = ?, notes = ?
             WHERE id = ?"
        );
        $stmt->execute([
            $data["clock_out_at"],
            $data["clock_out_lat"] ?? null,
            $data["clock_out_lng"] ?? null,
            $data["clock_out_distance_m"] ?? null,
            $data["clock_out_photo"] ?? null,
            $data["notes"] ?? null,
            $id,
        ]);
    }

    public function createRevised(
        int $employeeId,
        string $attendanceDate,
        string $shift,
        string $clockInAt,
        string $clockOutAt,
        string $status,
        string $notes
    ): int {
        $stmt = $this->pdo->prepare(
            "INSERT INTO attendances (employee_id, attendance_date, shift, clock_in_at, clock_out_at, status, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$employeeId, $attendanceDate, $shift, $clockInAt, $clockOutAt, $status, $notes]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateRevised(
        int $id,
        int $employeeId,
        string $shift,
        string $clockInAt,
        string $clockOutAt,
        string $status,
        string $notes
    ): void {
        $stmt = $this->pdo->prepare(
            "UPDATE attendances
             SET shift = ?, clock_in_at = ?, clock_out_at = ?, status = ?, notes = ?
             WHERE id = ? AND employee_id = ?"
        );
        $stmt->execute([$shift, $clockInAt, $clockOutAt, $status, $notes, $id, $employeeId]);
    }

    public function markLeave(int $employeeId, string $date, string $status, string $note): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO attendances (employee_id, attendance_date, status, notes) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), notes = VALUES(notes)"
        );
        $stmt->execute([$employeeId, $date, $status, $note]);
    }

    /**
     * @return array{employee_id:int,clock_in_photo:?string,clock_out_photo:?string,clock_in_cloud_at:?string,clock_out_cloud_at:?string}|null
     */
    public function findPhotoState(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT employee_id, clock_in_photo, clock_out_photo, clock_in_cloud_at, clock_out_cloud_at
             FROM attendances WHERE id = ?"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function findArchiveCandidates(string $cutoffDate, int $limit = 50): array
    {
        $limit = max(1, $limit);
        $stmt = $this->pdo->prepare(
            "SELECT id, attendance_date, clock_in_photo, clock_out_photo, clock_in_cloud_at, clock_out_cloud_at
             FROM attendances
             WHERE attendance_date < ?
               AND ((clock_in_photo IS NOT NULL AND clock_in_cloud_at IS NULL)
                 OR (clock_out_photo IS NOT NULL AND clock_out_cloud_at IS NULL))
             ORDER BY attendance_date ASC, id ASC
             LIMIT " . $limit
        );
        $stmt->execute([$cutoffDate]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function markPhotoCloudArchived(int $attendanceId, string $side, string $photoPath, string $archivedAt): bool
    {
        $column = match ($side) {
            "in" => "clock_in_cloud_at",
            "out" => "clock_out_cloud_at",
            default => throw new InvalidArgumentException("Sisi foto tidak valid: " . $side),
        };
        $photoColumn = $side === "in" ? "clock_in_photo" : "clock_out_photo";

        $stmt = $this->pdo->prepare(
            "UPDATE attendances SET " . $column . " = ?
             WHERE id = ? AND " . $photoColumn . " = ? AND " . $column . " IS NULL"
        );
        $stmt->execute([$archivedAt, $attendanceId, $photoPath]);

        return $stmt->rowCount() === 1;
    }

    public function countPendingArchivePhotos(string $cutoffDate): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(CASE WHEN clock_in_photo IS NOT NULL AND clock_in_cloud_at IS NULL THEN 1 ELSE 0 END), 0)
                  + COALESCE(SUM(CASE WHEN clock_out_photo IS NOT NULL AND clock_out_cloud_at IS NULL THEN 1 ELSE 0 END), 0)
             FROM attendances WHERE attendance_date < ?"
        );
        $stmt->execute([$cutoffDate]);

        return (int) $stmt->fetchColumn();
    }

    public function countArchivedPhotos(): int
    {
        return (int) $this->pdo->query(
            "SELECT COALESCE(SUM(CASE WHEN clock_in_cloud_at IS NOT NULL THEN 1 ELSE 0 END), 0)
                  + COALESCE(SUM(CASE WHEN clock_out_cloud_at IS NOT NULL THEN 1 ELSE 0 END), 0)
             FROM attendances"
        )->fetchColumn();
    }

    public function deleteAll(): void
    {
        $this->pdo->exec("DELETE FROM attendances");
    }
}
