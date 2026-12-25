<?php

declare(strict_types=1);
?>
<a class="btn btn-primary btn-block" href="/wages/create"><?= absIcon("plus", "h-4 w-4") ?> Tambah Setting Upah</a>

<p class="rounded-xl bg-slate-100 px-3 py-2 text-xs leading-relaxed text-slate-600">
    Upah global berlaku untuk semua karyawan harian. Upah perorangan (karyawan tertentu) diprioritaskan di atas upah global pada tanggal berlaku.
</p>

<?php if ($wages === []): ?>
    <div class="empty">Belum ada setting upah.</div>
<?php else: ?>
    <div class="space-y-2">
        <?php foreach ($wages as $wage): ?>
            <article class="card">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold text-slate-900"><?= $wage->employeeId === null ? "Global (Semua Karyawan Harian)" : e($wage->employeeName ?? "Karyawan #" . $wage->employeeId) ?></p>
                        <p class="text-xs text-slate-500"><?= e(formatDate($wage->effectiveFrom)) ?> s.d. <?= $wage->effectiveTo !== null ? e(formatDate($wage->effectiveTo)) : "seterusnya" ?></p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1">
                        <span class="badge <?= $wage->isActive ? "badge-green" : "badge-gray" ?>"><?= $wage->isActive ? "Aktif" : "Nonaktif" ?></span>
                        <span class="text-sm font-extrabold text-slate-900"><?= e(formatRupiah($wage->amount)) ?></span>
                        <span class="text-[10px] text-slate-400">/ hari</span>
                    </div>
                </div>
                <?php if ($wage->employeeNip): ?>
                    <p class="mt-1 text-xs text-slate-500">NIP: <?= e($wage->employeeNip) ?></p>
                <?php endif; ?>
                <div class="mt-3 flex flex-wrap gap-2">
                    <a class="btn btn-secondary btn-sm" href="/wages/<?= (int) $wage->id ?>/edit"><?= absIcon("edit", "h-3.5 w-3.5") ?> Edit</a>
                    <form method="post" action="/wages/<?= (int) $wage->id ?>/toggle" class="inline">
                        <button type="submit" class="btn btn-secondary btn-sm"><?= $wage->isActive ? "Nonaktifkan" : "Aktifkan" ?></button>
                    </form>
                    <form method="post" action="/wages/<?= (int) $wage->id ?>/delete" class="inline">
                        <button type="submit" class="btn btn-danger btn-sm" data-confirm="Hapus setting upah ini?"><?= absIcon("trash", "h-3.5 w-3.5") ?> Hapus</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
