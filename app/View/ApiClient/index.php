<?php

declare(strict_types=1);
?>
<section class="card">
    <h3 class="card-title mb-1">Buat API Client</h3>
    <p class="card-sub">API key hanya ditampilkan satu kali setelah dibuat. Simpan di tempat aman.</p>
    <form method="post" action="/api-clients" class="mt-3 space-y-3">
        <div>
            <label class="label" for="name">Nama Client</label>
            <input class="input" id="name" name="name" type="text" placeholder="Contoh: Aplikasi Mobile HR" required>
        </div>
        <div>
            <label class="label" for="description">Deskripsi</label>
            <input class="input" id="description" name="description" type="text" placeholder="Opsional">
        </div>
        <div>
            <label class="label" for="expires_at">Kedaluwarsa (opsional)</label>
            <input class="input" id="expires_at" name="expires_at" type="date">
            <p class="mt-1 text-xs text-slate-500">Kosongkan bila tidak kedaluwarsa. Hak efektif = irisan scope client dengan hak pemilik Anda.</p>
        </div>
        <fieldset>
            <legend class="label">Scope Hak Akses</legend>
            <div class="space-y-1">
                <?php foreach ($permissions as $module => $keys): ?>
                    <p class="pt-2 text-[11px] font-bold uppercase tracking-wide text-slate-400"><?= e($module) ?></p>
                    <?php foreach ($keys as $key => $label): ?>
                        <label class="flex items-center gap-2 rounded-xl border border-slate-100 px-3 py-2 text-sm text-slate-700">
                            <input type="checkbox" name="scopes[]" value="<?= e($key) ?>" class="h-4 w-4 accent-teal-600">
                            <span class="flex-1"><?= e($label) ?></span>
                            <code class="text-[10px] text-slate-400"><?= e($key) ?></code>
                        </label>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <label class="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="is_active" value="1" class="h-4 w-4 accent-teal-600" checked> Client aktif
        </label>
        <button type="submit" class="btn btn-primary btn-block"><?= absIcon("key", "h-4 w-4") ?> Buat API Client</button>
    </form>
</section>

<section>
    <p class="section-title">Daftar API Client</p>
    <?php if ($clients === []): ?>
        <div class="empty">Belum ada API client.</div>
    <?php else: ?>
        <div class="space-y-2">
            <?php foreach ($clients as $client): ?>
                <article class="card">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-slate-900"><?= e($client->name) ?></p>
                            <?php if ($client->description !== ""): ?>
                                <p class="truncate text-xs text-slate-500"><?= e($client->description) ?></p>
                            <?php endif; ?>
                            <p class="mt-0.5 text-[11px] text-slate-400">Pemilik: <?= e($client->ownerName ?? "-") ?> · Exp: <?= $client->expiresAt !== null ? e(formatDate(date("Y-m-d", $client->expiresAt))) : "tidak kedaluwarsa" ?></p>
                        </div>
                        <span class="badge shrink-0 <?= $client->canAuthenticate() ? "badge-green" : "badge-gray" ?>"><?= $client->canAuthenticate() ? "Aktif" : ($client->isActive ? "Kedaluwarsa" : "Nonaktif") ?></span>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-1">
                        <?php foreach ($client->scopeList() as $scope): ?>
                            <span class="chip"><?= e($scope) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <form method="post" action="/api-clients/<?= (int) $client->id ?>/regenerate" class="inline">
                            <button type="submit" class="btn btn-secondary btn-sm" data-confirm="Generate ulang API key? Key lama langsung tidak berlaku."><?= absIcon("refresh", "h-3.5 w-3.5") ?> Regenerate</button>
                        </form>
                        <form method="post" action="/api-clients/<?= (int) $client->id ?>/toggle" class="inline">
                            <button type="submit" class="btn btn-secondary btn-sm"><?= $client->isActive ? "Nonaktifkan" : "Aktifkan" ?></button>
                        </form>
                        <form method="post" action="/api-clients/<?= (int) $client->id ?>/delete" class="inline">
                            <button type="submit" class="btn btn-danger btn-sm" data-confirm="Cabut & hapus API client <?= e($client->name) ?>?"><?= absIcon("trash", "h-3.5 w-3.5") ?> Hapus</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
