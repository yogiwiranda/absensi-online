<?php

declare(strict_types=1);

$isEdit = $division !== null;
?>
<section class="card">
    <h3 class="card-title mb-3"><?= $isEdit ? "Edit Divisi" : "Tambah Divisi" ?></h3>
    <form method="post" action="<?= e($formAction) ?>" class="space-y-3">
        <div>
            <label class="label" for="name">Nama Divisi</label>
            <input class="input" id="name" name="name" type="text" maxlength="80" value="<?= e($division?->name ?? "") ?>" placeholder="Contoh: Produksi" required>
        </div>
        <label class="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="is_active" value="1" class="h-4 w-4 accent-teal-600"<?= !$isEdit || $division->isActive ? " checked" : "" ?>> Divisi aktif
        </label>
        <button type="submit" class="btn btn-primary btn-block"><?= absIcon("check", "h-4 w-4") ?> Simpan</button>
    </form>
</section>
<a class="btn btn-secondary btn-block" href="/divisions">Kembali</a>
