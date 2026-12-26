<a class="btn btn-primary btn-block" href="/divisions/create"><?= absIcon("plus", "h-4 w-4") ?> Tambah Divisi</a>

<p class="rounded-xl bg-slate-100 px-3 py-2 text-xs leading-relaxed text-slate-600">
    Divisi yang dinonaktifkan tetap tercatat pada karyawan lama, tetapi tidak dapat dipilih untuk penugasan baru.
    Divisi yang masih dipakai karyawan tidak dapat dihapus.
</p>

<?php if ($divisions === []): ?>
    <div class="empty">Belum ada data divisi.</div>
<?php else: ?>
    <div class="space-y-2">
        <?php foreach ($divisions as $division): ?>
            <article class="card">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold text-slate-900"><?= e($division->name) ?></p>
                        <p class="mt-1 text-xs text-slate-500"><?= (int) $division->employeeCount ?> karyawan</p>
                    </div>
                    <span class="badge <?= $division->isActive ? "badge-green" : "badge-gray" ?>"><?= $division->isActive ? "Aktif" : "Nonaktif" ?></span>
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <a class="btn btn-secondary btn-sm" href="/divisions/<?= (int) $division->id ?>/edit"><?= absIcon("edit", "h-3.5 w-3.5") ?> Edit</a>
                    <form method="post" action="/divisions/<?= (int) $division->id ?>/toggle" class="inline">
                        <button type="submit" class="btn btn-secondary btn-sm"><?= $division->isActive ? "Nonaktifkan" : "Aktifkan" ?></button>
                    </form>
                    <form method="post" action="/divisions/<?= (int) $division->id ?>/delete" class="inline">
                        <button type="submit" class="btn btn-danger btn-sm" data-confirm="Hapus divisi <?= e($division->name) ?>?"><?= absIcon("trash", "h-3.5 w-3.5") ?> Hapus</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
