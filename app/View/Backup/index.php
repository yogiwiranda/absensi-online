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

<section class="card">
    <div class="flex items-start justify-between gap-2">
        <div>
            <h3 class="card-title">Arsip Foto Absensi ke Backblaze B2</h3>
            <p class="card-sub">Foto yang lebih tua dari masa arsip diunggah ke Backblaze B2 lalu dihapus dari server lokal. Berjalan lazy saat aplikasi diakses tiap hari.</p>
        </div>
        <span class="badge shrink-0 <?= $archive["enabled"] ? "badge-green" : "badge-gray" ?>"><?= $archive["enabled"] ? "Aktif" : "Nonaktif" ?></span>
    </div>
    <?php if (!$archive["configured"]): ?>
        <p class="mt-2 rounded-xl bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-800">Kredensial B2 belum lengkap di .env: <?= e(implode(", ", $archive["missing"])) ?>.</p>
    <?php endif; ?>
    <p class="mt-2 text-xs text-slate-500">Foto dengan tanggal sebelum <?= e($archive["cutoff"]) ?> (lebih tua dari <?= (int) $archive["days"] ?> hari) memenuhi syarat arsip.</p>
    <p class="mt-1 text-xs text-slate-500">Menunggu arsip: <?= (int) $archive["pending"] ?> foto · Sudah diarsipkan: <?= (int) $archive["archived"] ?> foto</p>
    <p class="mt-1 text-xs text-slate-500">Arsip terakhir: <?= $archive["last_run"] > 0 ? e(date("d-m-Y H:i", (int) $archive["last_run"])) : "Belum pernah" ?></p>
    <form method="post" action="/settings/backup/archive/settings" class="mt-3 space-y-3">
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="photo_archive_enabled" value="1" class="h-4 w-4 accent-teal-600"<?= $archive["enabled"] ? " checked" : "" ?>> Aktifkan arsip otomatis foto ke B2
        </label>
        <div>
            <label class="label" for="photo_archive_days">Arsipkan foto lebih tua dari (hari)</label>
            <input class="input" id="photo_archive_days" name="photo_archive_days" type="number" min="7" max="3650" required value="<?= (int) $archive["days"] ?>">
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Simpan Pengaturan Arsip</button>
    </form>
    <div class="mt-3 flex flex-wrap gap-2">
        <form method="post" action="/settings/backup/archive/test" class="inline">
            <button type="submit" class="btn btn-secondary btn-sm"<?= $archive["configured"] ? "" : " disabled" ?>>Tes Koneksi B2</button>
        </form>
        <form method="post" action="/settings/backup/archive/run" class="inline">
            <button type="submit" class="btn btn-secondary btn-sm" data-confirm="Jalankan arsip foto ke B2 sekarang? Maksimal 50 file dan 15 detik per proses."<?= $archive["enabled"] && $archive["configured"] ? "" : " disabled" ?>>Jalankan Sekarang</button>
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
