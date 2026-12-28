<?php

declare(strict_types=1);
?>
<?php if ($slips === []): ?>
    <div class="empty"><?= $canManage ? "Belum ada slip gaji untuk ditampilkan." : "Belum ada slip gaji final untuk ditampilkan." ?></div>
<?php else: ?>
    <div class="space-y-2">
        <?php foreach ($slips as $slip): ?>
            <article class="card">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold text-slate-900"><?= e($slip->employeeName) ?></p>
                        <p class="text-xs text-slate-500"><?= e($slip->slipNumber()) ?></p>
                        <p class="mt-0.5 text-xs text-slate-500">Periode <?= e(formatDate($slip->periodStart)) ?> — <?= e(formatDate($slip->periodEnd)) ?></p>
                    </div>
                    <div class="shrink-0 text-right">
                        <p class="text-sm font-extrabold text-teal-700"><?= e(formatRupiah($slip->takeHomePay)) ?></p>
                        <p class="text-[10px] text-slate-400">Take home pay</p>
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <a class="btn btn-secondary btn-sm" href="/payslips/<?= (int) $slip->id ?>"><?= absIcon("receipt", "h-3.5 w-3.5") ?> Detail</a>
                    <a class="btn btn-primary btn-sm" href="/payslips/<?= (int) $slip->id ?>/pdf"><?= absIcon("download", "h-3.5 w-3.5") ?> Cetak PDF</a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
