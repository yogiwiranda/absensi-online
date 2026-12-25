<?php

declare(strict_types=1);
?>
<section class="card">
    <div class="flex items-start justify-between gap-2">
        <div>
            <h3 class="card-title">Backup Otomatis Harian</h3>
            <p class="card-sub">Berjalan lazy saat aplikasi pertama kali diakses tiap hari (00:00 WIB), retensi 14 hari.</p>
        </div>
        <span class="badge shrink-0 <?= $autoEnabled ? "badge-green" : "badge-gray" ?>"><?= $autoEnabled ? "Aktif" : "Nonaktif" ?></span>
    </div>
    <p class="mt-2 text-xs text-slate-500">Backup terakhir: <?= $lastRun > 0 ? e(date("d-m-Y H:i", $lastRun)) : "Belum pernah" ?></p>
    <div class="mt-3 flex flex-wrap gap-2">
        <form method="post" action="/settings/backup/run" class="inline">
            <button type="submit" class="btn btn-primary btn-sm" data-confirm="Buat backup sekarang? Proses dapat memakan waktu beberapa saat."><?= absIcon("database", "h-3.5 w-3.5") ?> Backup Sekarang</button>
        </form>
        <form method="post" action="/settings/backup/toggle-auto" class="inline">
            <button type="submit" class="btn btn-secondary btn-sm"><?= $autoEnabled ? "Nonaktifkan Otomatis" : "Aktifkan Otomatis" ?></button>
        </form>
    </div>
</section>

<section>
    <p class="section-title">File Backup</p>
    <?php if ($backups === []): ?>
        <div class="empty">Belum ada file backup.</div>
    <?php else: ?>
        <div class="space-y-2">
            <?php foreach ($backups as $backup): ?>
                <article class="card">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-slate-900"><?= e($backup["name"]) ?></p>
                            <p class="text-xs text-slate-500"><?= e(number_format(($backup["size"] ?? 0) / 1024, 1, ",", ".")) ?> KB · <?= e($backup["created_at"] ?? "-") ?></p>
                        </div>
                        <span class="badge badge-blue shrink-0"><?= str_ends_with((string) $backup["name"], ".zip") ? "ZIP" : "SQL" ?></span>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <form method="post" action="/settings/backup/restore" class="inline">
                            <input type="hidden" name="filename" value="<?= e($backup["name"]) ?>">
                            <button type="submit" class="btn btn-secondary btn-sm" data-confirm="Restore database & uploads dari <?= e($backup["name"]) ?>? Data saat ini akan ditimpa (backup pre-restore dibuat otomatis)."><?= absIcon("refresh", "h-3.5 w-3.5") ?> Restore</button>
                        </form>
                        <form method="post" action="/settings/backup/delete" class="inline">
                            <input type="hidden" name="filename" value="<?= e($backup["name"]) ?>">
                            <button type="submit" class="btn btn-danger btn-sm" data-confirm="Hapus file backup <?= e($backup["name"]) ?>?"><?= absIcon("trash", "h-3.5 w-3.5") ?> Hapus</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
