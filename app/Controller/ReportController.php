<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Controller;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Service\AttendanceService;
use Programmerkeren\AbsensiOnline\Service\EmployeeService;
use Programmerkeren\AbsensiOnline\Service\SessionService;

class ReportController
{
    private const STATUSES = ["hadir", "terlambat", "cuti", "izin", "sakit", "alpha"];

    public function index(): void
    {
        $user = (new SessionService())->current();
        [$from, $to] = $this->range();
        [$rows, $totals] = $this->aggregate($from, $to);

        View::render("Report/index", [
            "pageTitle" => "Laporan Absensi",
            "user" => $user,
            "from" => $from,
            "to" => $to,
            "rows" => $rows,
            "totals" => $totals,
            "statuses" => self::STATUSES,
        ]);
    }

    public function export(): void
    {
        [$from, $to] = $this->range();
        [$rows, $totals] = $this->aggregate($from, $to);

        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle("Rekap Absensi");

        $headers = array_merge(["No", "NIP", "Nama", "Kategori"], array_map("ucfirst", self::STATUSES), ["Total Hari"]);
        foreach ($headers as $index => $label) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1) . "1", $label);
        }

        $rowNumber = 2;
        foreach ($rows as $i => $row) {
            $values = array_merge(
                [$i + 1, $row["nip"] ?? "-", $row["name"], $row["category_label"]],
                array_map(static fn (string $s) => $row["counts"][$s] ?? 0, self::STATUSES),
                [$row["total"]]
            );
            foreach ($values as $col => $value) {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($col + 1) . $rowNumber, $value);
            }
            $rowNumber++;
        }

        $totalValues = array_merge(
            ["", "", "TOTAL", ""],
            array_map(static fn (string $s) => $totals[$s] ?? 0, self::STATUSES),
            [array_sum($totals)]
        );
        foreach ($totalValues as $col => $value) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($col + 1) . $rowNumber, $value);
        }

        foreach (range(1, count($headers)) as $col) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->setAutoSize(true);
        }

        $writer = new Xlsx($book);
        ob_start();
        $writer->save("php://output");
        $content = (string) ob_get_clean();

        View::download("rekap-absensi-" . $from . "-" . $to . ".xlsx", $content, "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
    }

    /** @return array{0: string, 1: string} */
    private function range(): array
    {
        $from = trim((string) ($_GET["from"] ?? ($_POST["from"] ?? "")));
        $to = trim((string) ($_GET["to"] ?? ($_POST["to"] ?? "")));
        $today = date("Y-m-d");

        if (!EmployeeService::isValidDate($from)) {
            $from = date("Y-m-01");
        }
        if (!EmployeeService::isValidDate($to)) {
            $to = $today;
        }
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    /**
     * @return array{0: array<int,array<string,mixed>>, 1: array<string,int>}
     */
    private function aggregate(string $from, string $to): array
    {
        $pdo = Database::getConnection(Database::defaultEnv());
        $employees = (new EmployeeService($pdo))->findAll();
        $attendances = (new AttendanceService($pdo))->adminList(null, $from, $to);

        $rows = [];
        foreach ($employees as $employee) {
            $counts = array_fill_keys(self::STATUSES, 0);
            $rows[$employee->id] = [
                "employee_id" => $employee->id,
                "nip" => $employee->nip,
                "name" => $employee->name,
                "category_label" => \Programmerkeren\AbsensiOnline\Domain\Employee::categoryLabel($employee->category),
                "counts" => $counts,
                "total" => 0,
            ];
        }

        $totals = array_fill_keys(self::STATUSES, 0);
        foreach ($attendances as $attendance) {
            if (!isset($rows[$attendance->employeeId])) {
                continue;
            }
            if (!in_array($attendance->status, self::STATUSES, true)) {
                continue;
            }
            $rows[$attendance->employeeId]["counts"][$attendance->status]++;
            $rows[$attendance->employeeId]["total"]++;
            $totals[$attendance->status]++;
        }

        return [array_values($rows), $totals];
    }
}
