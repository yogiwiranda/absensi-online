<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\Domain\Employee;
?>
<section class="card">
    <div class="flex items-center gap-3">
        <span class="grid h-14 w-14 place-items-center rounded-2xl bg-teal-600 text-xl font-bold text-white"><?= e(strtoupper(substr($user->name, 0, 1))) ?></span>
        <div class="min-w-0">
            <p class="truncate text-base font-bold text-slate-900"><?= e($user->name) ?></p>
            <p class="truncate text-sm text-slate-500"><?= e($user->email) ?></p>
            <span class="mt-1 inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-bold uppercase text-slate-600"><?= e($user->role) ?></span>
        </div>
    </div>
</section>

<section class="card">
    <h3 class="card-title mb-3">Data Akun</h3>
    <form method="post" action="/profile" class="space-y-3">
        <div>
            <label class="label" for="name">Nama</label>
            <input class="input" id="name" name="name" type="text" value="<?= e($user->name) ?>" required>
        </div>
        <div>
            <label class="label" for="email">Email</label>
            <input class="input" id="email" name="email" type="email" value="<?= e($user->email) ?>" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Simpan Profil</button>
    </form>
</section>

<?php if ($employee !== null): ?>
<section class="card">
    <h3 class="card-title mb-3">Data Karyawan</h3>
    <dl class="divide-y divide-slate-100">
        <div class="kv"><dt>Nama</dt><dd><?= e($employee->name) ?></dd></div>
        <div class="kv"><dt>NIP</dt><dd><?= e($employee->nip ?? "-") ?></dd></div>
        <div class="kv"><dt>Divisi</dt><dd><?= e($employee->divisionName ?? "-") ?></dd></div>
        <div class="kv"><dt>Kategori</dt><dd><?= e(Employee::categoryLabel($employee->category)) ?></dd></div>
        <div class="kv"><dt>Jabatan</dt><dd><?= e($employee->position ?? "-") ?></dd></div>
        <div class="kv"><dt>Wajah</dt><dd><?= $employee->hasFaceTemplate() ? '<span class="badge badge-green">Terdaftar</span>' : '<span class="badge badge-yellow">Belum Enrollment</span>' ?></dd></div>
    </dl>
</section>
<?php endif; ?>

<section class="space-y-2">
    <a class="btn btn-secondary btn-block" href="/password"><?= absIcon("shield", "h-4 w-4") ?> Ubah Password</a>
    <a class="btn btn-danger btn-block" href="/logout" data-confirm="Yakin ingin keluar dari aplikasi?"><?= absIcon("logout", "h-4 w-4") ?> Keluar</a>
</section>
