<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\Domain\Employee;

require_once __DIR__ . "/../helper.php";

/** @var \Programmerkeren\AbsensiOnline\Domain\DailyPayslip[] $slipsForPdf */
/** @var string|null $periodStart */
/** @var string|null $periodEnd */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Slip Gaji Harian</title>
    <style>
        @page { margin: 24px 28px; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #1f2937; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        h1 { font-size: 16px; margin: 0 0 2px; color: #0f766e; }
        .muted { color: #6b7280; font-size: 10px; }
        .header { border-bottom: 2px solid #0f766e; padding-bottom: 8px; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #d1d5db; padding: 4px 6px; text-align: left; vertical-align: top; }
        th { background: #f0fdfa; font-size: 10px; }
        .right { text-align: right; }
        .summary td { border: none; padding: 2px 0; }
        .total { background: #ccfbf1; font-weight: bold; font-size: 12px; }
        .section-title { font-weight: bold; margin-top: 12px; font-size: 11px; }
        .badge { font-size: 9px; color: #374151; }
    </style>
</head>
<body>
<?php foreach ($slipsForPdf as $slip): ?>
    <?php $details = $slip->detailArray(); ?>
    <?php $days = is_array($details["days"] ?? null) ? $details["days"] : []; ?>
    <?php $overtimes = is_array($details["overtimes"] ?? null) ? $details["overtimes"] : []; ?>
    <div class="page">
        <div class="header">
            <h1>SLIP GAJI HARIAN</h1>
            <div class="muted"><?= e(APP_NAME) ?> · <?= e($slip->slipNumber()) ?></div>
            <div class="muted">Periode: <?= e(formatDate($slip->periodStart ?? $periodStart)) ?> s.d. <?= e(formatDate($slip->periodEnd ?? $periodEnd)) ?></div>
        </div>

        <table>
            <tr>
                <td style="width: 50%;">
                    <strong>Nama:</strong> <?= e($slip->employeeName) ?><br>
                    <strong>NIP / Kode:</strong> <?= e($slip->employeeCode ?? "-") ?><br>
                    <strong>Kategori:</strong> <?= e(Employee::categoryLabel($slip->category)) ?>
                </td>
                <td style="width: 50%;">
                    <strong>Upah Harian:</strong> <?= e(formatRupiah($slip->dailyWage)) ?><br>
                    <strong>Hari Hadir:</strong> <?= (int) $slip->daysPresent ?> hari<br>
                    <strong>Tanggal Cetak:</strong> <?= e(date("d-m-Y H:i")) ?>
                </td>
            </tr>
        </table>

        <div class="section-title">Rincian Upah</div>
        <table>
            <tr><td>Total Upah Dasar (<?= (int) $slip->daysPresent ?> hari)</td><td class="right"><?= e(formatRupiah($slip->baseTotal)) ?></td></tr>
            <tr><td>Lembur (<?= (int) $slip->overtimeMinutes ?> menit · tarif <?= e(formatRupiah($details["overtime_rate_per_hour"] ?? 0)) ?>/jam)</td><td class="right"><?= e(formatRupiah($slip->overtimeTotal)) ?></td></tr>
            <tr><td>Potongan</td><td class="right"><?= e(formatRupiah($slip->deduction)) ?></td></tr>
            <tr class="total"><td>TOTAL TAKE HOME PAY</td><td class="right"><?= e(formatRupiah($slip->takeHomePay)) ?></td></tr>
        </table>

        <?php if ($days !== []): ?>
            <div class="section-title">Detail Kehadiran Berbayar</div>
            <table>
                <tr>
                    <th>Tanggal</th>
                    <th>Clock In</th>
                    <th>Clock Out</th>
                    <th>Status</th>
                    <th class="right">Upah</th>
                </tr>
                <?php foreach ($days as $day): ?>
                    <tr>
                        <td><?= e(formatDate($day["date"] ?? null)) ?></td>
                        <td><?= e(formatTime($day["clock_in"] ?? null)) ?></td>
                        <td><?= e(formatTime($day["clock_out"] ?? null)) ?></td>
                        <td><?= e(ucfirst((string) ($day["status"] ?? ""))) ?></td>
                        <td class="right"><?= e(formatRupiah($day["wage"] ?? 0)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <?php if ($overtimes !== []): ?>
            <div class="section-title">Detail Lembur Disetujui</div>
            <table>
                <tr>
                    <th>Tanggal</th>
                    <th>Jam</th>
                    <th>Durasi</th>
                    <th>Uraian</th>
                </tr>
                <?php foreach ($overtimes as $ot): ?>
                    <tr>
                        <td><?= e(formatDate($ot["date"] ?? null)) ?></td>
                        <td><?= e($ot["start_time"] ?? "") ?> – <?= e($ot["end_time"] ?? "") ?></td>
                        <td><?= (int) ($ot["duration_minutes"] ?? 0) ?> menit</td>
                        <td><?= e($ot["description"] ?? "") ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <p class="muted" style="margin-top: 16px;">Slip ini dibuat otomatis oleh sistem <?= e(APP_NAME) ?>. Angka merupakan snapshot saat periode penggajian dibuat.</p>
    </div>
<?php endforeach; ?>
</body>
</html>
