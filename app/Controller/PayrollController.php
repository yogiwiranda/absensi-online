<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Domain\DailyPayslip;
use Programmerkeren\AbsensiOnline\Domain\PayrollPeriod;
use Programmerkeren\AbsensiOnline\Domain\User;
use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Repository\EmployeeRepository;
use Programmerkeren\AbsensiOnline\Service\PayrollService;
use Programmerkeren\AbsensiOnline\Service\PermissionService;
use Programmerkeren\AbsensiOnline\Service\SessionService;

class PayrollController
{
    public function index(): void
    {
        $user = (new SessionService())->current();
        $service = new PayrollService();

        View::render("Payroll/index", [
            "pageTitle" => "Penggajian",
            "user" => $user,
            "periods" => $service->periods(),
        ]);
    }

    public function generate(): void
    {
        $user = (new SessionService())->current();

        try {
            $period = (new PayrollService())->generate(
                (string) ($_POST["start_date"] ?? ""),
                (string) ($_POST["end_date"] ?? ""),
                $user->id
            );
            Flasher::flash("Periode penggajian berhasil di-generate.", "success");
            View::redirect("/payroll/" . $period->id);
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
            View::redirect("/payroll");
        }
    }

    public function show(int|string $id): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $service = new PayrollService($pdo);
        $period = $service->findPeriod((int) $id);

        if ($period === null) {
            View::renderError(404);
            return;
        }

        View::render("Payroll/show", [
            "pageTitle" => "Periode Penggajian",
            "user" => $user,
            "period" => $period,
            "slips" => $service->slipsForPeriod($period->id),
            "finalizeIssues" => $period->status === "draft" ? $service->finalizeIssues($period) : [],
            "canViewRevisions" => (new PermissionService($pdo))->userHas($user, "revision.view"),
        ]);
    }

    public function finalize(int|string $id): void
    {
        try {
            $service = new PayrollService();
            $period = $service->findPeriod((int) $id);
            if ($period === null) {
                throw new ValidationException("Periode penggajian tidak ditemukan");
            }
            $service->setStatus($period->id, "final");
            Flasher::flash("Periode penggajian ditandai final.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/payroll/" . (int) $id);
    }

    public function delete(int|string $id): void
    {
        try {
            (new PayrollService())->deletePeriod((int) $id);
            Flasher::flash("Periode penggajian draft beserta seluruh slipnya berhasil dihapus.", "success");
        } catch (ValidationException $exception) {
            Flasher::flash($exception->getMessage(), "danger");
        }

        View::redirect("/payroll");
    }

    public function slips(): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $permissions = new PermissionService($pdo);
        $service = new PayrollService($pdo);
        $canManage = $permissions->userHas($user, "payroll.generate") || $permissions->userHas($user, "payroll.print");

        if ($canManage) {
            $slips = $service->allSlips();
        } else {
            $employee = (new EmployeeRepository($pdo))->findByUserId($user->id);
            if ($employee !== null) {
                $service->markFinalSlipsSeenForEmployee($employee->id);
            }
            $slips = $employee !== null ? $service->slipsForEmployee($employee->id, "final") : [];
        }

        View::render("Payroll/slips", [
            "pageTitle" => "Slip Gaji",
            "user" => $user,
            "slips" => $slips,
            "canManage" => $canManage,
        ]);
    }

    public function slipShow(int|string $id): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $slip = (new PayrollService($pdo))->findSlip((int) $id);

        if ($slip === null) {
            View::renderError(404);
            return;
        }
        if (!$this->canAccessSlip($pdo, $user, $slip)) {
            View::renderError(403, "Anda tidak berhak melihat slip gaji milik karyawan lain.");
            return;
        }
        if (!$this->canManagePayroll($pdo, $user) && $slip->periodStatus !== "final") {
            View::renderError(403, "Slip gaji periode ini masih draft dan belum dapat diakses.");
            return;
        }

        View::render("Payroll/slip_show", [
            "pageTitle" => "Detail Slip Gaji",
            "user" => $user,
            "slip" => $slip,
            "details" => $slip->detailArray(),
        ]);
    }

    public function slipPdf(int|string $id): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $user = (new SessionService())->current();
        $slip = (new PayrollService($pdo))->findSlip((int) $id);

        if ($slip === null) {
            View::renderError(404);
            return;
        }
        if (!$this->canAccessSlip($pdo, $user, $slip)) {
            View::renderError(403, "Anda tidak berhak mencetak slip gaji milik karyawan lain.");
            return;
        }
        if (!$this->canManagePayroll($pdo, $user) && $slip->periodStatus !== "final") {
            View::renderError(403, "Slip gaji periode ini masih draft dan belum dapat diakses.");
            return;
        }

        $this->outputPdf([$slip], "SLIP-" . $slip->slipNumber() . ".pdf", $slip->periodStart, $slip->periodEnd);
    }

    public function periodPdf(int|string $id): void
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $service = new PayrollService($pdo);
        $period = $service->findPeriod((int) $id);

        if ($period === null) {
            View::renderError(404);
            return;
        }

        $slips = $service->slipsForPeriod($period->id);
        if ($slips === []) {
            View::renderError(404, "Belum ada slip pada periode ini.");
            return;
        }

        $this->outputPdf($slips, "slip-gaji-" . $period->startDate . "-" . $period->endDate . ".pdf", $period->startDate, $period->endDate);
    }

    /** @param DailyPayslip[] $slips */
    private function outputPdf(array $slips, string $filename, ?string $startDate, ?string $endDate): void
    {
        $periodStart = $startDate;
        $periodEnd = $endDate;
        $slipsForPdf = $slips;

        ob_start();
        require __DIR__ . "/../View/Payroll/payslip_pdf.php";
        $html = (string) ob_get_clean();

        $dompdf = new \Dompdf\Dompdf(["isRemoteEnabled" => false]);
        $dompdf->loadHtml($html, "UTF-8");
        $dompdf->setPaper("A4", "portrait");
        $dompdf->render();

        View::download($filename, (string) $dompdf->output(), "application/pdf");
    }

    private function canManagePayroll(\PDO $pdo, User $user): bool
    {
        $permissions = new PermissionService($pdo);

        return $permissions->userHas($user, "payroll.generate") || $permissions->userHas($user, "payroll.print");
    }

    private function canAccessSlip(\PDO $pdo, User $user, DailyPayslip $slip): bool
    {
        $permissions = new PermissionService($pdo);
        if ($this->canManagePayroll($pdo, $user)) {
            return true;
        }

        $employee = (new EmployeeRepository($pdo))->findByUserId($user->id);

        return $employee !== null
            && $employee->id === $slip->employeeId
            && $permissions->userHas($user, "payslip.view.own");
    }
}
