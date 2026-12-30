<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\App\Router;
use Programmerkeren\AbsensiOnline\Controller\ApiClientController;
use Programmerkeren\AbsensiOnline\Controller\Api\AttendanceController as ApiAttendanceController;
use Programmerkeren\AbsensiOnline\Controller\Api\AttendanceRevisionController as ApiAttendanceRevisionController;
use Programmerkeren\AbsensiOnline\Controller\Api\DashboardController as ApiDashboardController;
use Programmerkeren\AbsensiOnline\Controller\Api\EmployeeController as ApiEmployeeController;
use Programmerkeren\AbsensiOnline\Controller\Api\LeaveController as ApiLeaveController;
use Programmerkeren\AbsensiOnline\Controller\Api\MeController as ApiMeController;
use Programmerkeren\AbsensiOnline\Controller\Api\OvertimeController as ApiOvertimeController;
use Programmerkeren\AbsensiOnline\Controller\Api\PayrollController as ApiPayrollController;
use Programmerkeren\AbsensiOnline\Controller\Api\WageController as ApiWageController;
use Programmerkeren\AbsensiOnline\Controller\AttendanceController;
use Programmerkeren\AbsensiOnline\Controller\AttendanceRevisionController;
use Programmerkeren\AbsensiOnline\Controller\BackupController;
use Programmerkeren\AbsensiOnline\Controller\DocsController;
use Programmerkeren\AbsensiOnline\Controller\DivisionController;
use Programmerkeren\AbsensiOnline\Controller\EmployeeController;
use Programmerkeren\AbsensiOnline\Controller\FaviconController;
use Programmerkeren\AbsensiOnline\Controller\HomeController;
use Programmerkeren\AbsensiOnline\Controller\LeaveController;
use Programmerkeren\AbsensiOnline\Controller\OvertimeController;
use Programmerkeren\AbsensiOnline\Controller\PayrollController;
use Programmerkeren\AbsensiOnline\Controller\PermissionController;
use Programmerkeren\AbsensiOnline\Controller\ReportController;
use Programmerkeren\AbsensiOnline\Controller\UserController;
use Programmerkeren\AbsensiOnline\Controller\WageController;
use Programmerkeren\AbsensiOnline\Middleware\ApiAuth;
use Programmerkeren\AbsensiOnline\Middleware\MustLogin;
use Programmerkeren\AbsensiOnline\Middleware\MustNotLogin;
use Programmerkeren\AbsensiOnline\Middleware\MustPermission;

// ---------- Branding & favicon ----------
Router::get("/favicon", [FaviconController::class, "show"]);

// ---------- Auth & halaman utama ----------
Router::get("/login", [HomeController::class, "login"], [MustNotLogin::class]);
Router::post("/login", [HomeController::class, "postLogin"], [MustNotLogin::class]);
Router::get("/register", [HomeController::class, "register"], [MustNotLogin::class]);
Router::post("/register", [HomeController::class, "postRegister"], [MustNotLogin::class]);
Router::get("/logout", [HomeController::class, "logout"], [MustLogin::class]);

Router::get("/", [HomeController::class, "index"], [MustLogin::class, [MustPermission::class, "dashboard.view"]]);
Router::get("/profile", [HomeController::class, "profile"], [MustLogin::class]);
Router::post("/profile", [HomeController::class, "postProfile"], [MustLogin::class]);
Router::get("/password", [HomeController::class, "password"], [MustLogin::class]);
Router::post("/password", [HomeController::class, "postPassword"], [MustLogin::class]);

// ---------- Absensi ----------
Router::get("/attendance", [AttendanceController::class, "index"], [MustLogin::class, [MustPermission::class, "attendance.clock"]]);
Router::post("/attendance/clock-in", [AttendanceController::class, "clockIn"], [MustLogin::class, [MustPermission::class, "attendance.clock"]]);
Router::post("/attendance/clock-out", [AttendanceController::class, "clockOut"], [MustLogin::class, [MustPermission::class, "attendance.clock"]]);
Router::get("/attendances", [AttendanceController::class, "history"], [MustLogin::class, [MustPermission::class, "attendance.view"]]);
Router::get("/attendances/(\d+)/photo/(in|out)", [AttendanceController::class, "photo"], [MustLogin::class, [MustPermission::class, "attendance.view"]]);

// ---------- Divisi ----------
Router::get("/divisions", [DivisionController::class, "index"], [MustLogin::class, [MustPermission::class, "employee.manage"]]);
Router::get("/divisions/create", [DivisionController::class, "create"], [MustLogin::class, [MustPermission::class, "employee.manage"]]);
Router::post("/divisions", [DivisionController::class, "store"], [MustLogin::class, [MustPermission::class, "employee.manage"]]);
Router::get("/divisions/(\d+)/edit", [DivisionController::class, "edit"], [MustLogin::class, [MustPermission::class, "employee.manage"]]);
Router::post("/divisions/(\d+)", [DivisionController::class, "update"], [MustLogin::class, [MustPermission::class, "employee.manage"]]);
Router::post("/divisions/(\d+)/toggle", [DivisionController::class, "toggle"], [MustLogin::class, [MustPermission::class, "employee.manage"]]);
Router::post("/divisions/(\d+)/delete", [DivisionController::class, "delete"], [MustLogin::class, [MustPermission::class, "employee.manage"]]);

// ---------- Karyawan ----------
Router::get("/employees", [EmployeeController::class, "index"], [MustLogin::class, [MustPermission::class, "employee.view"]]);
Router::get("/employees/create", [EmployeeController::class, "create"], [MustLogin::class, [MustPermission::class, "employee.manage"]]);
Router::post("/employees", [EmployeeController::class, "store"], [MustLogin::class, [MustPermission::class, "employee.manage"]]);
Router::get("/employees/(\d+)/edit", [EmployeeController::class, "edit"], [MustLogin::class, [MustPermission::class, "employee.manage"]]);
Router::post("/employees/(\d+)", [EmployeeController::class, "update"], [MustLogin::class, [MustPermission::class, "employee.manage"]]);
Router::post("/employees/(\d+)/toggle", [EmployeeController::class, "toggle"], [MustLogin::class, [MustPermission::class, "employee.manage"]]);
Router::post("/employees/(\d+)/delete", [EmployeeController::class, "delete"], [MustLogin::class, [MustPermission::class, "employee.manage"]]);

// ---------- Upah harian ----------
Router::get("/wages", [WageController::class, "index"], [MustLogin::class, [MustPermission::class, "wage.manage"]]);
Router::get("/wages/create", [WageController::class, "create"], [MustLogin::class, [MustPermission::class, "wage.manage"]]);
Router::post("/wages", [WageController::class, "store"], [MustLogin::class, [MustPermission::class, "wage.manage"]]);
Router::get("/wages/(\d+)/edit", [WageController::class, "edit"], [MustLogin::class, [MustPermission::class, "wage.manage"]]);
Router::post("/wages/(\d+)", [WageController::class, "update"], [MustLogin::class, [MustPermission::class, "wage.manage"]]);
Router::post("/wages/(\d+)/toggle", [WageController::class, "toggle"], [MustLogin::class, [MustPermission::class, "wage.manage"]]);
Router::post("/wages/(\d+)/delete", [WageController::class, "delete"], [MustLogin::class, [MustPermission::class, "wage.manage"]]);

// ---------- Penggajian & slip ----------
Router::get("/payroll", [PayrollController::class, "index"], [MustLogin::class, [MustPermission::class, "payroll.generate"]]);
Router::post("/payroll/generate", [PayrollController::class, "generate"], [MustLogin::class, [MustPermission::class, "payroll.generate"]]);
Router::get("/payroll/(\d+)", [PayrollController::class, "show"], [MustLogin::class, [MustPermission::class, "payroll.generate"]]);
Router::post("/payroll/(\d+)/finalize", [PayrollController::class, "finalize"], [MustLogin::class, [MustPermission::class, "payroll.generate"]]);
Router::post("/payroll/(\d+)/delete", [PayrollController::class, "delete"], [MustLogin::class, [MustPermission::class, "payroll.generate"]]);
Router::get("/payroll/(\d+)/pdf", [PayrollController::class, "periodPdf"], [MustLogin::class, [MustPermission::class, "payroll.print"]]);
Router::get("/payslips", [PayrollController::class, "slips"], [MustLogin::class, [MustPermission::class, "payroll.view"]]);
Router::get("/payslips/(\d+)", [PayrollController::class, "slipShow"], [MustLogin::class, [MustPermission::class, "payroll.view"]]);
Router::get("/payslips/(\d+)/pdf", [PayrollController::class, "slipPdf"], [MustLogin::class, [MustPermission::class, "payroll.view"]]);

// ---------- Cuti / Izin / Sakit ----------
Router::get("/leaves", [LeaveController::class, "index"], [MustLogin::class, [MustPermission::class, "leave.view"]]);
Router::get("/leaves/create", [LeaveController::class, "create"], [MustLogin::class, [MustPermission::class, "leave.create"]]);
Router::post("/leaves", [LeaveController::class, "store"], [MustLogin::class, [MustPermission::class, "leave.create"]]);
Router::post("/leaves/(\d+)/approve", [LeaveController::class, "approve"], [MustLogin::class, [MustPermission::class, "leave.approve"]]);
Router::post("/leaves/(\d+)/reject", [LeaveController::class, "reject"], [MustLogin::class, [MustPermission::class, "leave.approve"]]);

// ---------- Lembur ----------
Router::get("/overtimes", [OvertimeController::class, "index"], [MustLogin::class, [MustPermission::class, "overtime.view"]]);
Router::get("/overtimes/create", [OvertimeController::class, "create"], [MustLogin::class, [MustPermission::class, "overtime.create"]]);
Router::post("/overtimes", [OvertimeController::class, "store"], [MustLogin::class, [MustPermission::class, "overtime.create"]]);
Router::post("/overtimes/(\d+)/approve", [OvertimeController::class, "approve"], [MustLogin::class, [MustPermission::class, "overtime.approve"]]);
Router::post("/overtimes/(\d+)/reject", [OvertimeController::class, "reject"], [MustLogin::class, [MustPermission::class, "overtime.approve"]]);

// ---------- Revisi Absensi ----------
Router::get("/attendance-revisions", [AttendanceRevisionController::class, "index"], [MustLogin::class, [MustPermission::class, "revision.view"]]);
Router::get("/attendance-revisions/create", [AttendanceRevisionController::class, "create"], [MustLogin::class, [MustPermission::class, "revision.create"]]);
Router::post("/attendance-revisions", [AttendanceRevisionController::class, "store"], [MustLogin::class, [MustPermission::class, "revision.create"]]);
Router::post("/attendance-revisions/(\d+)/approve", [AttendanceRevisionController::class, "approve"], [MustLogin::class, [MustPermission::class, "revision.approve"]]);
Router::post("/attendance-revisions/(\d+)/reject", [AttendanceRevisionController::class, "reject"], [MustLogin::class, [MustPermission::class, "revision.approve"]]);

// ---------- Laporan ----------
Router::get("/reports", [ReportController::class, "index"], [MustLogin::class, [MustPermission::class, "report.view"]]);
Router::get("/reports/export", [ReportController::class, "export"], [MustLogin::class, [MustPermission::class, "report.export"]]);

// ---------- Pengguna ----------
Router::get("/users", [UserController::class, "index"], [MustLogin::class, [MustPermission::class, "user.manage"]]);
Router::get("/users/create", [UserController::class, "create"], [MustLogin::class, [MustPermission::class, "user.manage"]]);
Router::post("/users", [UserController::class, "store"], [MustLogin::class, [MustPermission::class, "user.manage"]]);
Router::post("/users/(\d+)/role", [UserController::class, "updateRole"], [MustLogin::class, [MustPermission::class, "user.manage"]]);
Router::post("/users/(\d+)/toggle", [UserController::class, "toggle"], [MustLogin::class, [MustPermission::class, "user.manage"]]);
Router::post("/users/(\d+)/delete", [UserController::class, "delete"], [MustLogin::class, [MustPermission::class, "user.manage"]]);

// ---------- Hak akses & pengaturan ----------
Router::get("/permissions", [PermissionController::class, "index"], [MustLogin::class, [MustPermission::class, "permissions.manage"]]);
Router::post("/permissions/roles", [PermissionController::class, "saveRole"], [MustLogin::class, [MustPermission::class, "permissions.manage"]]);
Router::post("/permissions/settings", [PermissionController::class, "saveSettings"], [MustLogin::class, [MustPermission::class, "permissions.manage"]]);
Router::post("/permissions/logo", [PermissionController::class, "uploadLogo"], [MustLogin::class, [MustPermission::class, "permissions.manage"]]);
Router::post("/permissions/logo/delete", [PermissionController::class, "deleteLogo"], [MustLogin::class, [MustPermission::class, "permissions.manage"]]);

// ---------- API Client ----------
Router::get("/api-clients", [ApiClientController::class, "index"], [MustLogin::class, [MustPermission::class, "api_client.manage"]]);
Router::post("/api-clients", [ApiClientController::class, "store"], [MustLogin::class, [MustPermission::class, "api_client.manage"]]);
Router::post("/api-clients/(\d+)/regenerate", [ApiClientController::class, "regenerate"], [MustLogin::class, [MustPermission::class, "api_client.manage"]]);
Router::post("/api-clients/(\d+)/toggle", [ApiClientController::class, "toggle"], [MustLogin::class, [MustPermission::class, "api_client.manage"]]);
Router::post("/api-clients/(\d+)/delete", [ApiClientController::class, "delete"], [MustLogin::class, [MustPermission::class, "api_client.manage"]]);

// ---------- Backup & Restore ----------
Router::get("/settings/backup", [BackupController::class, "index"], [MustLogin::class, [MustPermission::class, "backup.manage"]]);
Router::post("/settings/backup/run", [BackupController::class, "run"], [MustLogin::class, [MustPermission::class, "backup.manage"]]);
Router::post("/settings/backup/restore", [BackupController::class, "restore"], [MustLogin::class, [MustPermission::class, "backup.manage"]]);
Router::post("/settings/backup/delete", [BackupController::class, "delete"], [MustLogin::class, [MustPermission::class, "backup.manage"]]);
Router::post("/settings/backup/toggle-auto", [BackupController::class, "toggleAuto"], [MustLogin::class, [MustPermission::class, "backup.manage"]]);
Router::post("/settings/backup/archive/settings", [BackupController::class, "saveArchiveSettings"], [MustLogin::class, [MustPermission::class, "backup.manage"]]);
Router::post("/settings/backup/archive/test", [BackupController::class, "testArchiveConnection"], [MustLogin::class, [MustPermission::class, "backup.manage"]]);
Router::post("/settings/backup/archive/run", [BackupController::class, "runArchive"], [MustLogin::class, [MustPermission::class, "backup.manage"]]);

// ---------- Dokumentasi API ----------
Router::get("/openapi", [DocsController::class, "spec"]);

// ---------- REST API v1 ----------
Router::get("/api/v1/me", [ApiMeController::class, "show"], [[ApiAuth::class]]);
Router::get("/api/v1/dashboard", [ApiDashboardController::class, "index"], [[ApiAuth::class, "dashboard.view"]]);

Router::get("/api/v1/employees", [ApiEmployeeController::class, "index"], [[ApiAuth::class, "employee.view"]]);
Router::get("/api/v1/employees/(\d+)", [ApiEmployeeController::class, "show"], [[ApiAuth::class, "employee.view"]]);
Router::post("/api/v1/employees", [ApiEmployeeController::class, "store"], [[ApiAuth::class, "employee.manage"]]);
Router::post("/api/v1/employees/(\d+)/update", [ApiEmployeeController::class, "update"], [[ApiAuth::class, "employee.manage"]]);

Router::get("/api/v1/wages", [ApiWageController::class, "index"], [[ApiAuth::class, "wage.manage"]]);
Router::post("/api/v1/wages", [ApiWageController::class, "store"], [[ApiAuth::class, "wage.manage"]]);

Router::get("/api/v1/attendances", [ApiAttendanceController::class, "index"], [[ApiAuth::class, "attendance.view"]]);
Router::post("/api/v1/attendances/clock-in", [ApiAttendanceController::class, "clockIn"], [[ApiAuth::class, "attendance.clock"]]);
Router::post("/api/v1/attendances/clock-out", [ApiAttendanceController::class, "clockOut"], [[ApiAuth::class, "attendance.clock"]]);

Router::get("/api/v1/leaves", [ApiLeaveController::class, "index"], [[ApiAuth::class, "leave.view"]]);
Router::post("/api/v1/leaves", [ApiLeaveController::class, "store"], [[ApiAuth::class, "leave.create"]]);
Router::post("/api/v1/leaves/(\d+)/approve", [ApiLeaveController::class, "approve"], [[ApiAuth::class, "leave.approve"]]);
Router::post("/api/v1/leaves/(\d+)/reject", [ApiLeaveController::class, "reject"], [[ApiAuth::class, "leave.approve"]]);

Router::get("/api/v1/overtimes", [ApiOvertimeController::class, "index"], [[ApiAuth::class, "overtime.view"]]);
Router::post("/api/v1/overtimes", [ApiOvertimeController::class, "store"], [[ApiAuth::class, "overtime.create"]]);
Router::post("/api/v1/overtimes/(\d+)/approve", [ApiOvertimeController::class, "approve"], [[ApiAuth::class, "overtime.approve"]]);
Router::post("/api/v1/overtimes/(\d+)/reject", [ApiOvertimeController::class, "reject"], [[ApiAuth::class, "overtime.approve"]]);

Router::get("/api/v1/attendance-revisions", [ApiAttendanceRevisionController::class, "index"], [[ApiAuth::class, "revision.view"]]);
Router::post("/api/v1/attendance-revisions", [ApiAttendanceRevisionController::class, "store"], [[ApiAuth::class, "revision.create"]]);
Router::post("/api/v1/attendance-revisions/(\d+)/approve", [ApiAttendanceRevisionController::class, "approve"], [[ApiAuth::class, "revision.approve"]]);
Router::post("/api/v1/attendance-revisions/(\d+)/reject", [ApiAttendanceRevisionController::class, "reject"], [[ApiAuth::class, "revision.approve"]]);

Router::get("/api/v1/payroll/periods", [ApiPayrollController::class, "periods"], [[ApiAuth::class, "payroll.view"]]);
Router::post("/api/v1/payroll/generate", [ApiPayrollController::class, "generate"], [[ApiAuth::class, "payroll.generate"]]);
Router::get("/api/v1/payroll/periods/(\d+)/slips", [ApiPayrollController::class, "periodSlips"], [[ApiAuth::class, "payroll.view"]]);
Router::get("/api/v1/payslips", [ApiPayrollController::class, "slips"], [[ApiAuth::class, "payroll.view"]]);
Router::get("/api/v1/payslips/(\d+)", [ApiPayrollController::class, "slipShow"], [[ApiAuth::class, "payroll.view"]]);

Router::run();
