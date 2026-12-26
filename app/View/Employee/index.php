<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\Domain\Employee;
use Programmerkeren\AbsensiOnline\Service\PermissionService;

$canManage = (new PermissionService())->userHas($user, "employee.manage");
?>
<?php if ($canManage): ?>
    <a class="btn btn-primary btn-block" href="/employees/create"><?= absIcon("plus", "h-4 w-4") ?> Tambah Karyawan</a>
<?php endif; ?>

<form method="get" action="/employees" class="card space-y-3">
    <div>
        <label class="label" for="q">Cari</label>
        <input class="input" id="q" name="q" type="search" value="<?= e($filters["q"]) ?>" placeholder="Nama, NIP, atau jabatan">
    </div>
    <div>
        <label class="label" for="category">Kategori</label>
        <select class="input" id="category" name="category">
            <option value="">Semua Kategori</option>
            <?php foreach (["tetap" => "Tetap", "kontrak" => "Kontrak", "harian" => "Harian"] as $key => $label): ?>
                <option value="<?= e($key) ?>"<?= $filters["category"] === $key ? " selected" : "" ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-secondary btn-block">Cari</button>
</form>

<?php if ($employees === []): ?>
    <div class="empty">Belum ada data karyawan.</div>
<?php else: ?>
    <div class="space-y-2">
        <?php foreach ($employees as $employee): ?>
            <article class="card">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold text-slate-900"><?= e($employee->name) ?></p>
                        <p class="text-xs text-slate-500"><?= e($employee->nip ?? "Tanpa NIP") ?><?= $employee->divisionName ? " · " . e($employee->divisionName) : "" ?><?= $employee->position ? " · " . e($employee->position) : "" ?></p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1">
                        <span class="badge badge-blue"><?= e(Employee::categoryLabel($employee->category)) ?></span>
                        <span class="badge <?= $employee->isActive ? "badge-green" : "badge-gray" ?>"><?= $employee->isActive ? "Aktif" : "Nonaktif" ?></span>
                    </div>
                </div>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    <span class="chip">Wajah: <?= $employee->hasFaceTemplate() ? "Terdaftar" : "Belum" ?></span>
                    <?php if ($employee->phone): ?><span class="chip"><?= e($employee->phone) ?></span><?php endif; ?>
                    <?php if ($employee->userEmail): ?><span class="chip"><?= e($employee->userEmail) ?></span><?php endif; ?>
                </div>
                <?php if ($canManage): ?>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <a class="btn btn-secondary btn-sm" href="/employees/<?= (int) $employee->id ?>/edit"><?= absIcon("edit", "h-3.5 w-3.5") ?> Edit</a>
                        <a class="btn btn-secondary btn-sm" href="/employees/<?= (int) $employee->id ?>/face"><?= absIcon("camera", "h-3.5 w-3.5") ?> Wajah</a>
                        <form method="post" action="/employees/<?= (int) $employee->id ?>/toggle" class="inline">
                            <button type="submit" class="btn btn-secondary btn-sm"><?= $employee->isActive ? "Nonaktifkan" : "Aktifkan" ?></button>
                        </form>
                        <form method="post" action="/employees/<?= (int) $employee->id ?>/delete" class="inline">
                            <button type="submit" class="btn btn-danger btn-sm" data-confirm="Hapus karyawan <?= e($employee->name) ?>?"><?= absIcon("trash", "h-3.5 w-3.5") ?> Hapus</button>
                        </form>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
