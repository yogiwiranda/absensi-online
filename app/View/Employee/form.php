<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\Domain\Employee;

$isEdit = $employee !== null;
$selectedCategory = $employee?->category ?? "harian";
$selectedUserId = (string) ($employee?->userId ?? "");
$selectedDivisionId = (string) ($employee?->divisionId ?? "");
$activeDivisions = array_values(array_filter($divisions ?? [], static fn ($division) => $division->isActive));
if (!$isEdit && $selectedDivisionId === "" && $activeDivisions !== []) {
    $selectedDivisionId = (string) $activeDivisions[0]->id;
}
$hasSelectableDivision = $activeDivisions !== [] || ($employee?->divisionId !== null);
?>
<section class="card">
    <h3 class="card-title mb-3"><?= $isEdit ? "Edit Data Karyawan" : "Tambah Karyawan" ?></h3>
    <form method="post" action="<?= e($formAction) ?>" class="space-y-3">
        <div>
            <label class="label" for="name">Nama Lengkap</label>
            <input class="input" id="name" name="name" type="text" value="<?= e($employee?->name ?? "") ?>" required>
        </div>
        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="label" for="nip">NIP / Kode</label>
                <input class="input" id="nip" name="nip" type="text" maxlength="30" value="<?= e($employee?->nip ?? "") ?>" placeholder="Contoh: EMP001" required>
            </div>
            <div>
                <label class="label" for="category">Kategori</label>
                <select class="input" id="category" name="category">
                    <?php foreach (["tetap", "kontrak", "harian"] as $cat): ?>
                        <option value="<?= e($cat) ?>"<?= $selectedCategory === $cat ? " selected" : "" ?>><?= e(Employee::categoryLabel($cat)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div>
            <label class="label" for="division_id">Divisi</label>
            <select class="input" id="division_id" name="division_id" required<?= $hasSelectableDivision ? "" : " disabled" ?>>
                <?php if (!$hasSelectableDivision): ?>
                    <option value="">Belum ada divisi aktif</option>
                <?php endif; ?>
                <?php foreach ($divisions ?? [] as $division): ?>
                    <?php
                    $isCurrentSelection = $employee?->divisionId === $division->id;
                    if (!$division->isActive && !$isCurrentSelection) {
                        continue;
                    }
                    ?>
                    <option value="<?= (int) $division->id ?>"<?= $selectedDivisionId === (string) $division->id ? " selected" : "" ?>><?= e($division->name) ?><?= $division->isActive ? "" : " (Nonaktif)" ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (!$hasSelectableDivision): ?>
                <p class="mt-1 text-xs text-amber-700">Tambahkan divisi aktif terlebih dahulu di menu <a class="font-semibold underline" href="/divisions/create">Divisi</a>.</p>
            <?php endif; ?>
        </div>
        <div>
            <label class="label" for="position">Jabatan</label>
            <input class="input" id="position" name="position" type="text" value="<?= e($employee?->position ?? "") ?>" placeholder="Contoh: Operator Produksi">
        </div>
        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="label" for="phone">No. HP</label>
                <input class="input" id="phone" name="phone" type="tel" inputmode="tel" value="<?= e($employee?->phone ?? "") ?>">
            </div>
            <div>
                <label class="label" for="join_date">Tgl Bergabung</label>
                <input class="input" id="join_date" name="join_date" type="date" value="<?= e($employee?->joinDate ?? "") ?>">
            </div>
        </div>
        <div>
            <label class="label" for="user_id">Akun Login (opsional)</label>
            <select class="input" id="user_id" name="user_id">
                <option value="">— Tanpa akun login —</option>
                <?php foreach ($users as $account): ?>
                    <option value="<?= (int) $account->id ?>"<?= $selectedUserId === (string) $account->id ? " selected" : "" ?>><?= e($account->name) ?> (<?= e($account->email) ?>)</option>
                <?php endforeach; ?>
            </select>
            <p class="mt-1 text-xs text-slate-500">Tautkan akun agar karyawan bisa login, absensi, dan melihat slip sendiri.</p>
        </div>
        <label class="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="is_active" value="1" class="h-4 w-4 accent-teal-600"<?= !$isEdit || $employee->isActive ? " checked" : "" ?>> Karyawan aktif
        </label>
        <button type="submit" class="btn btn-primary btn-block"<?= $hasSelectableDivision ? "" : " disabled" ?>><?= absIcon("check", "h-4 w-4") ?> Simpan</button>
    </form>
</section>
<div class="flex gap-2">
    <a class="btn btn-secondary flex-1" href="/employees">Kembali</a>
    <?php if ($isEdit): ?>
        <a class="btn btn-secondary flex-1" href="/employees/<?= (int) $employee->id ?>/face">Enrollment Wajah</a>
    <?php endif; ?>
</div>
