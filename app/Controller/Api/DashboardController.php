<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller\Api;

use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\EmployeeService;

class DashboardController extends ApiController
{
    public function index(): void
    {
        $user = $this->currentUser();
        $employee = $this->employeeForUser($user);
        $today = date("Y-m-d");
        $todayAttendance = null;
        $recent = [];

        if ($employee !== null) {
            $attendanceService = new AttendanceService($this->pdo);
            $today = $attendanceService->todayWib();
            $record = $attendanceService->today($employee->id, $today);
            $todayAttendance = $record === null ? null : $this->attendance($record);
            $recent = array_map(
                fn ($item) => $this->attendance($item),
                array_slice($attendanceService->history($employee->id), 0, 5)
            );
        }

        $employees = (new EmployeeService($this->pdo))->findAll();

        $this->success([
            "today_date" => $today,
            "employee" => $employee === null ? null : [
                "id" => $employee->id,
                "division_id" => $employee->divisionId,
                "division_name" => $employee->divisionName,
                "nip" => $employee->nip,
                "name" => $employee->name,
                "category" => $employee->category,
                "has_face_template" => $employee->hasFaceTemplate(),
            ],
            "today_attendance" => $todayAttendance,
            "recent_attendances" => $recent,
            "total_active_employees" => count(array_filter($employees, static fn ($e) => $e->isActive)),
        ]);
    }
}
