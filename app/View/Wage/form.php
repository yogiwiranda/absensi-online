<?php

declare(strict_types=1);

$isEdit = $wage !== null;
$selectedEmployee = $wage?->employeeId !== null ? (string) $wage->employeeId : "";
$hasSelectedInList = false;
foreach ($employees as $emp) {
    if ((string) $emp->id === $selectedEmployee) {
        $hasSelectedInList = true;
        break;
    }
}
?>
<section class="card">
    <h3 class="card-title mb-3"><?= $isEdit ? "Edit Setting Upah" : "Tambah Setting Upah" ?></h3>
    <form method="post" action="<?= e($formAction) ?>" class="space-y-3">
        <div>
            <label class="label" for="employee_id">Berlaku Untuk</label>
            <select class="input" id="employee_id" name="employee_id">
                <option value="">Global — semua karyawan harian</option>
                <?php if ($selectedEmployee !== "" && !$hasSelectedInList): ?>
                    <option value="<?= e($selectedEmployee) ?>" selected>Karyawan #<?= e($selectedEmployee) ?></option>
                <?php endif; ?>
                <?php foreach ($employees as $emp): ?>
                    <option value="<?= (int) $emp->id ?>"<?= $selectedEmployee === (string) $emp->id ? " selected" : "" ?>><?= e($emp->name) ?><?= $emp->nip ? " (" . e($emp->nip) . ")" : "" ?></option>
                <?php endforeach; ?>
            </select>
            <p class="mt-1 text-xs text-slate-500">Hanya karyawan berkategori Harian yang dihitung payroll.</p>
        </div>
        <div>
            <label class="label" for="amount">Upah Harian (Rp)</label>
            <input class="input" id="amount" name="amount" type="number" inputmode="decimal" min="0.01" step="0.01" value="<?= $wage !== null ? e((string) $wage->amount) : "" ?>" placeholder="Contoh: 150000" required>
        </div>
        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="label" for="effective_from">Berlaku Mulai</label>
                <input class="input" id="effective_from" name="effective_from" type="date" value="<?= e($wage?->effectiveFrom ?? date("Y-m-d")) ?>" required>
            </div>
            <div>
                <label class="label" for="effective_to">Berlaku Sampai</label>
                <input class="input" id="effective_to" name="effective_to" type="date" value="<?= e($wage?->effectiveTo ?? "") ?>">
            </div>
        </div>
        <p class="text-xs text-slate-500">Kosongkan tanggal "Berlaku Sampai" bila upah berlaku seterusnya.</p>
        <label class="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="is_active" value="1" class="h-4 w-4 accent-teal-600"<?= !$isEdit || $wage->isActive ? " checked" : "" ?>> Setting upah aktif
        </label>
        <button type="submit" class="btn btn-primary btn-block"><?= absIcon("check", "h-4 w-4") ?> Simpan</button>
    </form>
</section>
<a class="btn btn-secondary btn-block" href="/wages">Kembali</a>
