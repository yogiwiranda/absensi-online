<?php

declare(strict_types=1);
?>
<section class="card border-2 border-teal-300">
    <div class="flex items-start justify-between gap-2">
        <div class="min-w-0">
            <h3 class="card-title"><?= e($client->name) ?></h3>
            <p class="card-sub">ID: <?= (int) $client->id ?> · Scope: <?= e(implode(", ", $client->scopeList())) ?: "-" ?></p>
        </div>
        <span class="badge badge-green shrink-0">Baru</span>
    </div>

    <p class="mt-3 rounded-xl bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-800">
        Salin &amp; simpan API key ini sekarang. Demi keamanan, key <strong>tidak akan ditampilkan lagi</strong> setelah halaman ini ditutup (server hanya menyimpan hash SHA-256).
    </p>

    <div class="mt-3">
        <label class="label" for="apiKeyValue">X-API-Key</label>
        <textarea id="apiKeyValue" class="input font-mono text-xs" rows="3" readonly><?= e($key) ?></textarea>
        <button type="button" class="btn btn-primary btn-block mt-2" data-copy-target="#apiKeyValue"><?= absIcon("download", "h-4 w-4") ?> Salin API Key</button>
    </div>

    <div class="mt-3 rounded-xl bg-slate-50 p-3 text-xs leading-relaxed text-slate-600">
        <p class="font-semibold text-slate-700">Cara pakai</p>
        <p class="mt-1">Kirim header <code>X-API-Key: &lt;key&gt;</code> ke endpoint <code>/api/v1/*</code>. Dokumentasi interaktif tersedia di <a class="font-semibold text-teal-600 underline" href="/docs/" target="_blank" rel="noopener">/docs/</a>.</p>
    </div>
</section>

<a class="btn btn-secondary btn-block" href="/api-clients">Kembali ke Daftar API Client</a>
