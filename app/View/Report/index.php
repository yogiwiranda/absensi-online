<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\Service\PermissionService;

$canExport = (new PermissionService())->userHas($user, "report.export");
?>
<form method="get" action="/reports" class="card space-y-3">
    <div class="grid grid-cols-2 gap-2">
        <div>
            <label class="label" for="from">Dari Tanggal</label>
            <input class="input" id="from" name="from" type="date" value="<?= e($from) ?>">
        </div>
        <div>
            <label class="label" for="to">Sampai Tanggal</label>
            <input class="input" id="to" name="to" type="date" value="<?= e($to) ?>">
        </div>
    </div>
    <div class="flex gap-2">
        <button type="submit" class="btn btn-primary flex-1">Tampilkan</button>
        <?php if ($canExport): ?>
            <a class="btn btn-secondary flex-1" href="/reports/export?from=<?= e($from) ?>&to=<?= e($to) ?>"><?= absIcon("download", "h-4 w-4") ?> Export Excel</a>
        <?php endif; ?>
    </div>
</form>

<section class="card">
    <h3 class="card-title mb-2">Rekap <?= e(formatDate($from)) ?> — <?= e(formatDate($to)) ?></h3>
    <div class="grid grid-cols-3 gap-2">
        <?php foreach ($statuses as $status): ?>
            <div class="rounded-xl bg-slate-50 px-2 py-2 text-center">
                <p class="text-base font-extrabold text-slate-800"><?= (int) ($totals[$status] ?? 0) ?></p>
                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500"><?= e(ucfirst($status)) ?></p>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($rows === []): ?>
    <div class="empty">Belum ada data karyawan.</div>
<?php else: ?>
    <div class="space-y-2">
        <?php foreach ($rows as $row): ?>
            <article class="card">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold text-slate-900"><?= e($row["name"]) ?></p>
                        <p class="text-xs text-slate-500"><?= e($row["nip"] ?? "Tanpa NIP") ?> · <?= e($row["category_label"]) ?></p>
                    </div>
                    <span class="badge badge-blue shrink-0"><?= (int) $row["total"] ?> hari</span>
                </div>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    <?php foreach ($statuses as $status): ?>
                        <?php if ((int) ($row["counts"][$status] ?? 0) > 0): ?>
                            <span class="chip"><?= e(ucfirst($status)) ?>: <?= (int) $row["counts"][$status] ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
