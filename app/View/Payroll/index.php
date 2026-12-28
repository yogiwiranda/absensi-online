<?php

declare(strict_types=1);
?>
<section class="card">
    <h3 class="card-title mb-3">Generate Periode Penggajian</h3>
    <form method="post" action="/payroll/generate" class="space-y-3">
        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="label" for="start_date">Tanggal Mulai</label>
                <input class="input" id="start_date" name="start_date" type="date" value="<?= e(date("Y-m-01")) ?>" required>
            </div>
            <div>
                <label class="label" for="end_date">Tanggal Selesai</label>
                <input class="input" id="end_date" name="end_date" type="date" value="<?= e(date("Y-m-d")) ?>" required>
            </div>
        </div>
        <p class="text-xs leading-relaxed text-slate-500">Hanya karyawan aktif berkategori <strong>Harian</strong> yang dihitung. Kehadiran berstatus hadir/terlambat dihitung berbayar; lembur hanya yang disetujui. Periode draft dapat di-generate ulang; periode final terkunci.</p>
        <button type="submit" class="btn btn-primary btn-block"><?= absIcon("refresh", "h-4 w-4") ?> Generate Slip Gaji</button>
    </form>
</section>

<section>
    <p class="section-title">Periode Tersimpan</p>
    <?php if ($periods === []): ?>
        <div class="empty">Belum ada periode penggajian.</div>
    <?php else: ?>
        <div class="space-y-2">
            <?php foreach ($periods as $period): ?>
                <article class="card flex items-start justify-between gap-2">
                    <a class="min-w-0 flex-1" href="/payroll/<?= (int) $period->id ?>">
                        <p class="text-sm font-bold text-slate-900"><?= e(formatDate($period->startDate)) ?> — <?= e(formatDate($period->endDate)) ?></p>
                        <p class="mt-0.5 text-xs text-slate-500"><?= (int) $period->slipCount ?> slip · dibuat <?= e(formatDate($period->generatedAt)) ?><?= $period->generatorName ? " oleh " . e($period->generatorName) : "" ?></p>
                    </a>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <?= statusBadge($period->status) ?>
                        <?php if ($period->status === "draft"): ?>
                            <form method="post" action="/payroll/<?= (int) $period->id ?>/delete" class="inline">
                                <button type="submit" class="btn btn-danger btn-sm" data-confirm="Hapus periode draft ini beserta seluruh slip di dalamnya? Tindakan ini tidak dapat dibatalkan."><?= absIcon("trash", "h-3.5 w-3.5") ?> Hapus</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
