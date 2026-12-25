<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\Domain\Employee;

$days = is_array($details["days"] ?? null) ? $details["days"] : [];
$overtimes = is_array($details["overtimes"] ?? null) ? $details["overtimes"] : [];
?>
<section class="card">
    <div class="flex items-start justify-between gap-2">
        <div class="min-w-0">
            <h3 class="card-title"><?= e($slip->slipNumber()) ?></h3>
            <p class="card-sub"><?= e($slip->employeeName) ?><?= $slip->employeeCode ? " · " . e($slip->employeeCode) : "" ?></p>
            <p class="mt-0.5 text-xs text-slate-500">Periode <?= e(formatDate($slip->periodStart)) ?> — <?= e(formatDate($slip->periodEnd)) ?></p>
        </div>
        <span class="badge badge-blue shrink-0"><?= e(Employee::categoryLabel($slip->category)) ?></span>
    </div>

    <dl class="mt-3 divide-y divide-slate-100">
        <div class="kv"><dt>Upah Harian</dt><dd><?= e(formatRupiah($slip->dailyWage)) ?></dd></div>
        <div class="kv"><dt>Hari Hadir</dt><dd><?= (int) $slip->daysPresent ?> hari</dd></div>
        <div class="kv"><dt>Total Upah Dasar</dt><dd><?= e(formatRupiah($slip->baseTotal)) ?></dd></div>
        <div class="kv"><dt>Lembur</dt><dd><?= (int) $slip->overtimeMinutes ?> menit · <?= e(formatRupiah($slip->overtimeTotal)) ?></dd></div>
        <div class="kv"><dt>Potongan</dt><dd><?= e(formatRupiah($slip->deduction)) ?></dd></div>
    </dl>

    <div class="mt-3 flex items-center justify-between rounded-2xl bg-teal-50 px-4 py-3">
        <span class="text-sm font-semibold text-teal-800">Take Home Pay</span>
        <span class="text-lg font-extrabold text-teal-700"><?= e(formatRupiah($slip->takeHomePay)) ?></span>
    </div>

    <div class="mt-3 flex flex-wrap gap-2">
        <a class="btn btn-primary btn-sm" href="/payslips/<?= (int) $slip->id ?>/pdf"><?= absIcon("download", "h-3.5 w-3.5") ?> Cetak PDF</a>
        <a class="btn btn-secondary btn-sm" href="/payslips">Kembali</a>
    </div>
</section>

<?php if ($days !== []): ?>
<section class="card">
    <h3 class="card-title mb-2">Rincian Hari Berbayar</h3>
    <div class="divide-y divide-slate-100">
        <?php foreach ($days as $day): ?>
            <div class="list-row">
                <div>
                    <p class="text-sm font-semibold text-slate-800"><?= e(formatDate($day["date"] ?? null)) ?></p>
                    <p class="text-xs text-slate-500">In <?= e(formatTime($day["clock_in"] ?? null)) ?> · Out <?= e(formatTime($day["clock_out"] ?? null)) ?></p>
                </div>
                <div class="text-right">
                    <p class="text-sm font-semibold text-slate-800"><?= e(formatRupiah($day["wage"] ?? 0)) ?></p>
                    <p class="text-xs text-slate-500"><?= e(ucfirst((string) ($day["status"] ?? ""))) ?></p>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($overtimes !== []): ?>
<section class="card">
    <h3 class="card-title mb-2">Rincian Lembur (Disetujui)</h3>
    <div class="divide-y divide-slate-100">
        <?php foreach ($overtimes as $ot): ?>
            <div class="list-row">
                <div>
                    <p class="text-sm font-semibold text-slate-800"><?= e(formatDate($ot["date"] ?? null)) ?></p>
                    <p class="text-xs text-slate-500"><?= e($ot["start_time"] ?? "") ?> – <?= e($ot["end_time"] ?? "") ?> · <?= e($ot["description"] ?? "") ?></p>
                </div>
                <span class="badge badge-gray"><?= (int) ($ot["duration_minutes"] ?? 0) ?> mnt</span>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
