<?php

declare(strict_types=1);

$activeDivisions = $divisions ?? [];
$hasDivision = $activeDivisions !== [];
$selectedDivision = $hasDivision ? (string) $activeDivisions[0]->id : "";
?>
<form method="post" action="/register" class="space-y-4">
    <div>
        <label class="label" for="name">Nama Lengkap</label>
        <input class="input" id="name" name="name" type="text" autocomplete="name" placeholder="Nama Anda" required>
    </div>
    <div>
        <label class="label" for="email">Email</label>
        <input class="input" id="email" name="email" type="email" inputmode="email" autocomplete="email" placeholder="nama@email.com" required>
    </div>
    <div>
        <label class="label" for="password">Password</label>
        <div class="relative">
            <input class="input pr-12" id="password" name="password" type="password" autocomplete="new-password" placeholder="Minimal 6 karakter" minlength="6" required>
            <button type="button" class="icon-btn absolute right-1 top-1/2 h-9 w-9 -translate-y-1/2" data-pw-toggle="#password" aria-label="Tampilkan password"><?= absIcon("eye", "h-4 w-4") ?></button>
        </div>
    </div>

    <div class="border-t border-slate-200 pt-4">
        <p class="mb-3 text-xs font-bold uppercase tracking-wide text-slate-400">Data Karyawan</p>
        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="label" for="nip">NIP / Kode</label>
                <input class="input" id="nip" name="nip" type="text" maxlength="30" placeholder="Contoh: EMP001" required>
            </div>
            <div>
                <label class="label" for="category">Kategori</label>
                <select class="input" id="category" name="category" required>
                    <?php foreach (["harian" => "Harian", "kontrak" => "Kontrak", "tetap" => "Tetap"] as $key => $label): ?>
                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="mt-3">
            <label class="label" for="division_id">Divisi</label>
            <select class="input" id="division_id" name="division_id" required<?= $hasDivision ? "" : " disabled" ?>>
                <?php if (!$hasDivision): ?>
                    <option value="">Belum ada divisi aktif</option>
                <?php endif; ?>
                <?php foreach ($activeDivisions as $division): ?>
                    <option value="<?= (int) $division->id ?>"<?= $selectedDivision === (string) $division->id ? " selected" : "" ?>><?= e($division->name) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (!$hasDivision): ?>
                <p class="mt-1 text-xs text-rose-600">Registrasi belum dapat dilakukan karena belum ada divisi aktif. Hubungi admin.</p>
            <?php endif; ?>
        </div>
        <div class="mt-3">
            <label class="label" for="position">Jabatan (opsional)</label>
            <input class="input" id="position" name="position" type="text" placeholder="Contoh: Operator Produksi">
        </div>
        <div class="mt-3 grid grid-cols-2 gap-2">
            <div>
                <label class="label" for="phone">No. HP (opsional)</label>
                <input class="input" id="phone" name="phone" type="tel" inputmode="tel">
            </div>
            <div>
                <label class="label" for="join_date">Tgl Bergabung</label>
                <input class="input" id="join_date" name="join_date" type="date">
            </div>
        </div>
    </div>

    <p class="rounded-xl bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-700">Akun dan data karyawan baru berstatus nonaktif sampai diaktifkan oleh admin. Kategori Harian dihitung dalam penggajian harian setelah aktif.</p>
    <button type="submit" class="btn btn-primary btn-block"<?= $hasDivision ? "" : " disabled" ?>>Daftar</button>
</form>
<p class="mt-6 text-center text-sm text-slate-500">Sudah punya akun? <a class="font-semibold text-teal-600 hover:underline" href="/login">Masuk</a></p>
