<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\Domain\Employee;

$finalizeIssues = $finalizeIssues ?? [];
?>
<section class="card">
    <div class="flex items-start justify-between gap-2">
        <div>
            <h3 class="card-title"><?= e(formatDate($period->startDate)) ?> — <?= e(formatDate($period->endDate)) ?></h3>
            <p class="card-sub">Dibuat <?= e(formatDate($period->generatedAt)) ?><?= $period->generatorName ? " oleh " . e($period->generatorName) : "" ?></p>
        </div>
        <div class="flex shrink-0 items-center gap-1.5">
            <?= statusBadge($period->status) ?>
            <?php if ($period->status === "draft"): ?>
                <form method="post" action="/payroll/<?= (int) $period->id ?>/delete" class="inline">
                    <button type="submit" class="btn btn-danger btn-sm" data-confirm="Hapus periode draft ini beserta seluruh slip di dalamnya? Tindakan ini tidak dapat dibatalkan."><?= absIcon("trash", "h-3.5 w-3.5") ?> Hapus</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <div class="mt-3 flex flex-wrap gap-2">
        <?php if ($slips !== []): ?>
            <a class="btn btn-secondary btn-sm" href="/payroll/<?= (int) $period->id ?>/pdf"><?= absIcon("print", "h-3.5 w-3.5") ?> Cetak Semua (PDF)</a>
        <?php endif; ?>
        <?php if ($period->status === "draft"): ?>
            <form method="post" action="/payroll/generate" class="inline">
                <input type="hidden" name="start_date" value="<?= e($period->startDate) ?>">
                <input type="hidden" name="end_date" value="<?= e($period->endDate) ?>">
                <button type="submit" class="btn btn-secondary btn-sm" data-confirm="Generate ulang periode draft ini? Seluruh slip draft akan dihitung ulang."><?= absIcon("refresh", "h-3.5 w-3.5") ?> Generate Ulang Draft</button>
            </form>
            <form method="post" action="/payroll/<?= (int) $period->id ?>/finalize" class="inline">
                <button type="submit" class="btn btn-primary btn-sm"<?= $finalizeIssues !== [] ? " disabled" : "" ?> data-confirm="Tandai periode ini FINAL? Setelah final, periode tidak dapat di-generate ulang."><?= absIcon("check", "h-3.5 w-3.5") ?> Finalkan</button>
            </form>
        <?php endif; ?>
        <a class="btn btn-secondary btn-sm" href="/payroll">Kembali</a>
    </div>
</section>

<?php if ($period->status === "draft" && $finalizeIssues !== []): ?>
    <section class="rounded-2xl border border-amber-200 bg-amber-50 p-3 text-xs leading-relaxed text-amber-800">
        <p class="font-bold">Finalisasi belum dapat dilakukan</p>
        <ul class="mt-1 list-disc space-y-1 pl-4">
            <?php foreach ($finalizeIssues as $issue): ?>
                <li><?= e($issue) ?></li>
            <?php endforeach; ?>
        </ul>
        <p class="mt-2">Lengkapi clock in/clock out seluruh absensi berbayar<?php if (!empty($canViewRevisions)): ?> (atau minta karyawan mengajukan <a class="font-semibold underline" href="/attendance-revisions">Revisi Absensi</a>)<?php endif; ?>, lalu generate ulang periode draft sebelum finalisasi.</p>
    </section>
<?php endif; ?>

<?php if ($slips === []): ?>
    <div class="empty">Belum ada slip pada periode ini. Pastikan ada karyawan harian aktif, upah, dan absensi pada rentang tanggal.</div>
<?php else: ?>
    <div class="space-y-2">
        <?php foreach ($slips as $slip): ?>
            <a class="card block hover:border-teal-300" href="/payslips/<?= (int) $slip->id ?>">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold text-slate-900"><?= e($slip->employeeName) ?></p>
                        <p class="text-xs text-slate-500"><?= e($slip->employeeCode ?? "Tanpa NIP") ?> · <?= e(Employee::categoryLabel($slip->category)) ?></p>
                        <p class="mt-1 text-xs text-slate-500"><?= (int) $slip->daysPresent ?> hari hadir · lembur <?= (int) $slip->overtimeMinutes ?> menit</p>
                    </div>
                    <div class="shrink-0 text-right">
                        <p class="text-sm font-extrabold text-teal-700"><?= e(formatRupiah($slip->takeHomePay)) ?></p>
                        <p class="text-[10px] text-slate-400">Take home pay</p>
                    </div>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
