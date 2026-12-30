<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\Logging;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Model\UserLoginRequest;
use Programmerkeren\AbsensiOnline\Model\UserRegisterRequest;
use Programmerkeren\AbsensiOnline\Service\AttendanceRevisionService;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\DivisionService;
use Programmerkeren\AbsensiOnline\Service\EmployeeService;
use Programmerkeren\AbsensiOnline\Service\LeaveService;
use Programmerkeren\AbsensiOnline\Service\LoginThrottleService;
use Programmerkeren\AbsensiOnline\Service\OvertimeService;
use Programmerkeren\AbsensiOnline\Service\PayrollService;
use Programmerkeren\AbsensiOnline\Service\PermissionService;
use Programmerkeren\AbsensiOnline\Service\SessionService;
use Programmerkeren\AbsensiOnline\Service\SettingService;
use Programmerkeren\AbsensiOnline\Service\UserService;

class HomeController
{
    public function index(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $employee = (new EmployeeService($pdo))->findByUserId($user->id);
        $attendanceService = new AttendanceService($pdo);
        $today = null;
        $recent = [];
        if ($employee !== null) {
            $today = $attendanceService->current($employee->id);
            $recent = array_slice($attendanceService->history($employee->id), 0, 5);
        }

        $permissions = new PermissionService($pdo);
        $canViewLeaves = $permissions->userHas($user, "leave.view");
        $canViewOvertimes = $permissions->userHas($user, "overtime.view");
        $canViewRevisions = $permissions->userHas($user, "revision.view");
        $canViewPayslips = $permissions->userHas($user, "payroll.view");
        $canManagePayroll = $permissions->userHas($user, "payroll.generate")
            || $permissions->userHas($user, "payroll.print");

        $tileBadges = ["leaves" => 0, "overtimes" => 0, "revisions" => 0, "payslips" => 0];
        if ($canViewLeaves) {
            $leaveService = new LeaveService($pdo);
            if ($permissions->userHas($user, "leave.approve")) {
                $tileBadges["leaves"] = $leaveService->countPending();
            } elseif ($employee !== null) {
                $tileBadges["leaves"] = $leaveService->countUnreadResultsForEmployee($employee->id);
            }
        }
        if ($canViewOvertimes) {
            $overtimeService = new OvertimeService($pdo);
            if ($permissions->userHas($user, "overtime.approve")) {
                $tileBadges["overtimes"] = $overtimeService->countPending();
            } elseif ($employee !== null) {
                $tileBadges["overtimes"] = $overtimeService->countUnreadResultsForEmployee($employee->id);
            }
        }
        if ($canViewRevisions) {
            $revisionService = new AttendanceRevisionService($pdo);
            if ($permissions->userHas($user, "revision.approve")) {
                $tileBadges["revisions"] = $revisionService->countPending();
            } elseif ($employee !== null) {
                $tileBadges["revisions"] = $revisionService->countUnreadResultsForEmployee($employee->id);
            }
        }
        if ($canViewPayslips && !$canManagePayroll && $employee !== null && $permissions->userHas($user, "payslip.view.own")) {
            $tileBadges["payslips"] = (new PayrollService($pdo))->countUnreadFinalSlipsForEmployee($employee->id);
        }

        View::render("Home/dashboard", [
            "pageTitle" => "Beranda",
            "user" => $user,
            "employee" => $employee,
            "today" => $today,
            "recent" => $recent,
            "todayDate" => $attendanceService->todayWib(),
            "canClock" => $permissions->userHas($user, "attendance.clock"),
            "canManageEmployees" => $permissions->userHas($user, "employee.manage"),
            "canManageWages" => $permissions->userHas($user, "wage.manage"),
            "canGeneratePayroll" => $permissions->userHas($user, "payroll.generate"),
            "canViewReports" => $permissions->userHas($user, "report.view"),
            "canViewLeaves" => $canViewLeaves,
            "canViewOvertimes" => $canViewOvertimes,
            "canViewRevisions" => $canViewRevisions,
            "canViewPayslips" => $canViewPayslips,
            "tileBadges" => $tileBadges,
        ]);
    }

    public function login(): void
    {
        $allowRegistration = (new SettingService())->allowRegistration();
        View::renderAuth("Home/login", [
            "pageTitle" => "Masuk",
            "allowRegistration" => $allowRegistration,
            "authHint" => "Masuk ke akun Anda",
        ]);
    }

    public function postLogin(): void
    {
        $request = UserLoginRequest::fromPost($_POST, $_SERVER["REMOTE_ADDR"] ?? "");
        $throttle = new LoginThrottleService();
        $userService = new UserService();

        $remaining = $throttle->check($request->email, $request->ip ?? "");
        if ($remaining !== null) {
            Flasher::flash("Terlalu banyak percobaan login. Coba lagi dalam " . $remaining . " menit.", "warning");
            View::redirect("/login");
            return;
        }

        try {
            $user = $userService->login($request->email, $request->password);
        } catch (ValidationException $exception) {
            Logging::get("auth")->warning("Login gagal", ["email" => $request->email, "reason" => $exception->getMessage()]);
            if ($exception->getMessage() === "Email atau password salah") {
                $throttle->recordFailure($request->email, $request->ip ?? "");
            }
            Flasher::flash($exception->getMessage(), "danger");
            View::redirect("/login");
            return;
        }

        (new SessionService())->create($user->id);
        $throttle->reset($request->email);
        Logging::get("auth")->info("Login sukses", ["user_id" => $user->id]);
        Flasher::flash("Selamat datang, " . $user->name . "!", "success");
        View::redirect("/");
    }

    public function logout(): void
    {
        (new SessionService())->destroy();
        Flasher::flash("Anda telah keluar.", "success");
        View::redirect("/login");
    }

    public function register(): void
    {
        if (!(new SettingService())->allowRegistration()) {
            View::renderError(403, "Registrasi publik sedang dinonaktifkan. Hubungi admin.");
            return;
        }
        $pdo = Database::getConnection(Database::defaultEnv());
        View::renderAuth("Home/register", [
            "pageTitle" => "Daftar",
            "authHint" => "Buat akun & data karyawan baru (menunggu aktivasi admin)",
            "divisions" => (new DivisionService($pdo))->findAll(true),
        ]);
    }

    public function postRegister(): void
    {
        if (!(new SettingService())->allowRegistration()) {
            View::renderError(403, "Registrasi publik sedang dinonaktifkan. Hubungi admin.");
            return;
        }

        try {
            $user = (new UserService())->register(UserRegisterRequest::fromPost($_POST));
            Logging::get("auth")->info("Registrasi baru menunggu aktivasi", ["user_id" => $user->id]);
            Flasher::flash("Pendaftaran berhasil. Akun dan data karyawan menunggu aktivasi admin.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/login");
    }

    public function profile(): void
    {
        $user = (new SessionService())->current();
        $employee = (new EmployeeService())->findByUserId($user->id);

        View::render("Home/profile", [
            "pageTitle" => "Profil Saya",
            "user" => $user,
            "employee" => $employee,
        ]);
    }

    public function postProfile(): void
    {
        $user = (new SessionService())->current();

        try {
            (new UserService())->changeProfile($user->id, $_POST["name"] ?? "", $_POST["email"] ?? "");
            Flasher::flash("Profil berhasil diperbarui.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/profile");
    }

    public function password(): void
    {
        $user = (new SessionService())->current();
        View::render("Home/password", [
            "pageTitle" => "Ubah Password",
            "user" => $user,
        ]);
    }

    public function postPassword(): void
    {
        $user = (new SessionService())->current();

        try {
            (new UserService())->changePassword(
                $user->id,
                $_POST["old_password"] ?? "",
                $_POST["new_password"] ?? ""
            );
            Logging::get("auth")->info("Password diubah", ["user_id" => $user->id]);
            Flasher::flash("Password berhasil diubah.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/password");
    }
}
