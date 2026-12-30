<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller\Api;

use PDO;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\ApiClient;
use Programmerkeren\AbsensiOnline\Domain\Attendance;
use Programmerkeren\AbsensiOnline\Domain\AttendanceRevision;
use Programmerkeren\AbsensiOnline\Domain\DailyPayslip;
use Programmerkeren\AbsensiOnline\Domain\DailyWage;
use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Domain\LeaveRequest;
use Programmerkeren\AbsensiOnline\Domain\OvertimeRequest;
use Programmerkeren\AbsensiOnline\Domain\PayrollPeriod;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Middleware\ApiAuth;
use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;
use Programmerkeren\AbsensiOnline\Service\PermissionService;

abstract class ApiController
{
    /** Hook test: isi untuk mengganti php://input tanpa HTTP nyata. */
    public static ?string $rawBody = null;

    protected PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getConnection(Database::defaultEnv());
    }

    protected function input(): ?array
    {
        $raw = self::$rawBody ?? file_get_contents("php://input");
        if ($raw === false || trim($raw) === "") {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $this->fail("Body JSON tidak valid", 400);
            return null;
        }

        return $decoded;
    }

    protected function success(mixed $data = null, int $status = 200, ?string $message = null): void
    {
        $payload = ["success" => true];
        if ($message !== null) {
            $payload["message"] = $message;
        }
        if ($data !== null) {
            $payload["data"] = $data;
        }

        View::json($payload, $status);
    }

    protected function fail(string $message, int $status = 400): void
    {
        View::json(["success" => false, "message" => $message], $status);
    }

    protected function notFound(string $resource): void
    {
        $this->fail($resource . " tidak ditemukan", 404);
    }

    protected function validation(ValidationException $exception): void
    {
        $this->fail($exception->getMessage(), 400);
    }

    protected function currentUser(): User
    {
        return ApiAuth::user();
    }

    protected function employeeForUser(?User $user = null): ?Employee
    {
        $user ??= $this->currentUser();

        return (new EmployeeRepository($this->pdo))->findByUserId($user->id);
    }

    protected function canManage(string $permission): bool
    {
        return (new PermissionService($this->pdo))->userHas($this->currentUser(), $permission);
    }

    protected function user(User $user): array
    {
        return [
            "id" => $user->id,
            "name" => $user->name,
            "email" => $user->email,
            "role" => $user->role,
            "is_active" => $user->isActive,
        ];
    }

    protected function client(ApiClient $client): array
    {
        return [
            "id" => $client->id,
            "name" => $client->name,
            "description" => $client->description,
            "scopes" => $client->scopeList(),
            "expires_at" => $client->expiresAt === null ? null : date("Y-m-d", $client->expiresAt),
            "is_active" => $client->isActive,
            "owner" => [
                "id" => $client->userId,
                "name" => $client->ownerName,
                "email" => $client->ownerEmail,
            ],
        ];
    }

    protected function employee(Employee $employee): array
    {
        return [
            "id" => $employee->id,
            "user_id" => $employee->userId,
            "division_id" => $employee->divisionId,
            "division_name" => $employee->divisionName,
            "nip" => $employee->nip,
            "name" => $employee->name,
            "category" => $employee->category,
            "position" => $employee->position,
            "phone" => $employee->phone,
            "join_date" => $employee->joinDate,
            "is_active" => $employee->isActive,
            "created_at" => $employee->createdAt,
            "updated_at" => $employee->updatedAt,
        ];
    }

    protected function wage(DailyWage $wage): array
    {
        return [
            "id" => $wage->id,
            "employee_id" => $wage->employeeId,
            "employee_name" => $wage->employeeName,
            "scope" => $wage->isGlobal() ? "global" : "employee",
            "amount" => $wage->amount,
            "effective_from" => $wage->effectiveFrom,
            "effective_to" => $wage->effectiveTo,
            "is_active" => $wage->isActive,
        ];
    }

    protected function attendance(Attendance $attendance): array
    {
        return [
            "id" => $attendance->id,
            "employee_id" => $attendance->employeeId,
            "employee_name" => $attendance->employeeName,
            "attendance_date" => $attendance->attendanceDate,
            "shift" => $attendance->shift,
            "clock_in_at" => $attendance->clockInAt,
            "clock_out_at" => $attendance->clockOutAt,
            "clock_in_lat" => $attendance->clockInLat,
            "clock_in_lng" => $attendance->clockInLng,
            "clock_out_lat" => $attendance->clockOutLat,
            "clock_out_lng" => $attendance->clockOutLng,
            "clock_in_distance_m" => $attendance->clockInDistanceM,
            "clock_out_distance_m" => $attendance->clockOutDistanceM,
            "status" => $attendance->status,
            "notes" => $attendance->notes,
        ];
    }

    protected function attendanceRevision(AttendanceRevision $revision): array
    {
        return [
            "id" => $revision->id,
            "employee_id" => $revision->employeeId,
            "employee_name" => $revision->employeeName,
            "employee_nip" => $revision->employeeNip,
            "attendance_id" => $revision->attendanceId,
            "attendance_date" => $revision->attendanceDate,
            "shift" => $revision->shift,
            "clock_in_at" => $revision->clockInAt,
            "clock_out_at" => $revision->clockOutAt,
            "previous_clock_in_at" => $revision->previousClockInAt,
            "previous_clock_out_at" => $revision->previousClockOutAt,
            "previous_shift" => $revision->previousShift,
            "previous_status" => $revision->previousStatus,
            "reason" => $revision->reason,
            "status" => $revision->status,
            "reviewed_by" => $revision->reviewedBy,
            "reviewer_name" => $revision->reviewerName,
            "reviewed_at" => $revision->reviewedAt,
            "review_note" => $revision->reviewNote,
            "created_at" => $revision->createdAt,
        ];
    }

    protected function leave(LeaveRequest $leave): array
    {
        return [
            "id" => $leave->id,
            "employee_id" => $leave->employeeId,
            "employee_name" => $leave->employeeName,
            "type" => $leave->type,
            "start_date" => $leave->startDate,
            "end_date" => $leave->endDate,
            "reason" => $leave->reason,
            "attachment" => $leave->attachment,
            "status" => $leave->status,
            "reviewed_by" => $leave->reviewedBy,
            "reviewed_at" => $leave->reviewedAt,
            "review_note" => $leave->reviewNote,
            "created_at" => $leave->createdAt,
        ];
    }

    protected function overtime(OvertimeRequest $overtime): array
    {
        return [
            "id" => $overtime->id,
            "employee_id" => $overtime->employeeId,
            "employee_name" => $overtime->employeeName,
            "overtime_date" => $overtime->overtimeDate,
            "start_time" => substr($overtime->startTime, 0, 5),
            "end_time" => substr($overtime->endTime, 0, 5),
            "duration_minutes" => $overtime->durationMinutes,
            "description" => $overtime->description,
            "status" => $overtime->status,
            "reviewed_by" => $overtime->reviewedBy,
            "reviewed_at" => $overtime->reviewedAt,
            "review_note" => $overtime->reviewNote,
            "created_at" => $overtime->createdAt,
        ];
    }

    protected function period(PayrollPeriod $period): array
    {
        return [
            "id" => $period->id,
            "start_date" => $period->startDate,
            "end_date" => $period->endDate,
            "status" => $period->status,
            "generated_at" => $period->generatedAt,
            "generated_by" => $period->generatedBy,
            "generator_name" => $period->generatorName,
            "slip_count" => $period->slipCount,
        ];
    }

    protected function slip(DailyPayslip $slip): array
    {
        return [
            "id" => $slip->id,
            "slip_number" => $slip->slipNumber(),
            "period_id" => $slip->periodId,
            "period_start" => $slip->periodStart,
            "period_end" => $slip->periodEnd,
            "period_status" => $slip->periodStatus,
            "employee_id" => $slip->employeeId,
            "employee_name" => $slip->employeeName,
            "employee_code" => $slip->employeeCode,
            "category" => $slip->category,
            "daily_wage" => $slip->dailyWage,
            "days_present" => $slip->daysPresent,
            "base_total" => $slip->baseTotal,
            "overtime_minutes" => $slip->overtimeMinutes,
            "overtime_total" => $slip->overtimeTotal,
            "deduction" => $slip->deduction,
            "take_home_pay" => $slip->takeHomePay,
            "details" => $slip->detailArray(),
        ];
    }
}
