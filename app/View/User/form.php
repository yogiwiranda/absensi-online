<?php

declare(strict_types=1);

$activeDivisions = $divisions ?? [];
$hasDivision = $activeDivisions !== [];
$selectedDivision = $hasDivision ? (string) $activeDivisions[0]->id : "";
?>
<section class="card">
    <h3 class="card-title mb-3">Tambah Pengguna &amp; Karyawan</h3>
    <form method="post" action="/users" class="space-y-3">
        <div>
            <label class="label" for="name">Nama</label>
            <input class="input" id="name" name="name" type="text" autocomplete="name" required>
        </div>
        <div>
            <label class="label" for="email">Email</label>
            <input class="input" id="email" name="email" type="email" inputmode="email" autocomplete="off" required>
        </div>
        <div>
            <label class="label" for="password">Password</label>
            <div class="relative">
                <input class="input pr-12" id="password" name="password" type="password" autocomplete="new-password" minlength="6" placeholder="Minimal 6 karakter" required>
                <button type="button" class="icon-btn absolute right-1 top-1/2 h-9 w-9 -translate-y-1/2" data-pw-toggle="#password" aria-label="Tampilkan password"><?= absIcon("eye", "h-4 w-4") ?></button>
            </div>
        </div>
        <div>
            <label class="label" for="role">Role</label>
            <select class="input" id="role" name="role">
                <?php foreach ($user->isSuperadmin() ? ["user", "admin", "superadmin"] : ["user", "admin"] as $role): ?>
                    <option value="<?= e($role) ?>"><?= e($role) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="border-t border-slate-200 pt-3">
            <p class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-400">Data Karyawan</p>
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
                    <p class="mt-1 text-xs text-amber-700">Tambahkan divisi aktif terlebih dahulu di menu <a class="font-semibold underline" href="/divisions/create">Divisi</a>.</p>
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

        <label class="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="is_active" value="1" class="h-4 w-4 accent-teal-600" checked> Akun &amp; karyawan langsung aktif
        </label>
        <button type="submit" class="btn btn-primary btn-block"<?= $hasDivision ? "" : " disabled" ?>><?= absIcon("check", "h-4 w-4") ?> Simpan Pengguna</button>
    </form>
</section>
<a class="btn btn-secondary btn-block" href="/users">Kembali</a>
