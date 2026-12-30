<?php

declare(strict_types=1);
?>
<?php if (!empty($canCreateRevision)): ?>
    <a class="btn btn-secondary btn-block" href="/attendance-revisions/create"><?= absIcon("edit", "h-4 w-4") ?> Ajukan Revisi Absensi</a>
<?php endif; ?>

<form method="get" action="/attendances" class="card space-y-3">
    <?php if (!empty($isAdminView)): ?>
        <div>
            <label class="label" for="employee_id">Karyawan</label>
            <select class="input" id="employee_id" name="employee_id">
                <option value="">Semua Karyawan</option>
                <?php foreach ($employees as $emp): ?>
                    <option value="<?= (int) $emp->id ?>"<?= (string) $emp->id === ($filters["employee_id"] ?? "") ? " selected" : "" ?>><?= e($emp->name) ?><?= $emp->nip ? " (" . e($emp->nip) . ")" : "" ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <div class="grid grid-cols-2 gap-2">
        <div>
            <label class="label" for="from">Dari Tanggal</label>
            <input class="input" id="from" name="from" type="date" value="<?= e($filters["from"]) ?>">
        </div>
        <div>
            <label class="label" for="to">Sampai Tanggal</label>
            <input class="input" id="to" name="to" type="date" value="<?= e($filters["to"]) ?>">
        </div>
    </div>
    <div>
        <label class="label" for="status">Status</label>
        <select class="input" id="status" name="status">
            <option value="">Semua Status</option>
            <?php foreach (["hadir" => "Hadir", "terlambat" => "Terlambat", "cuti" => "Cuti", "izin" => "Izin", "sakit" => "Sakit", "alpha" => "Alpha"] as $key => $label): ?>
                <option value="<?= e($key) ?>"<?= $filters["status"] === $key ? " selected" : "" ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="label" for="shift">Shift</label>
        <select class="input" id="shift" name="shift">
            <option value="">Semua Shift</option>
            <?php foreach (($shiftOptions ?? []) as $key => $opt): ?>
                <option value="<?= e($key) ?>"<?= ($filters["shift"] ?? "") === $key ? " selected" : "" ?>><?= e($opt["label"]) ?> (<?= e($opt["start"]) ?> - <?= $opt["is_wfa"] ? "bebas" : e($opt["end"]) ?>)</option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-primary btn-block">Terapkan Filter</button>
</form>

<?php if ($records === []): ?>
    <div class="empty">Belum ada data absensi sesuai filter.</div>
<?php else: ?>
    <div class="space-y-2">
        <?php foreach ($records as $record): ?>
            <article class="card">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-900"><?= e(formatDate($record->attendanceDate)) ?></p>
                        <?php if (!empty($isAdminView)): ?>
                            <p class="truncate text-xs text-slate-500"><?= e($record->employeeName ?? "-") ?><?= $record->employeeNip ? " · " . e($record->employeeNip) : "" ?></p>
                        <?php endif; ?>
                        <div class="mt-1"><?= shiftBadge($record->shift) ?></div>
                    </div>
                    <?= statusBadge($record->status) ?>
                </div>
                <dl class="mt-2 divide-y divide-slate-100">
                    <div class="kv"><dt>Clock In</dt><dd><?= e(formatTime($record->clockInAt)) ?><?= $record->clockInDistanceM !== null ? " · " . e((string) $record->clockInDistanceM) . " m" : "" ?></dd></div>
                    <div class="kv"><dt>Clock Out</dt><dd><?= e(formatTime($record->clockOutAt)) ?><?= $record->clockOutDistanceM !== null ? " · " . e((string) $record->clockOutDistanceM) . " m" : "" ?></dd></div>
                </dl>
                <?php if ($record->clockInPhoto !== null || $record->clockOutPhoto !== null): ?>
                    <div class="mt-2 flex gap-2">
                        <?php if ($record->clockInPhoto !== null): ?>
                            <a href="/attendances/<?= (int) $record->id ?>/photo/in" target="_blank" rel="noopener" class="chip">Foto In</a>
                        <?php endif; ?>
                        <?php if ($record->clockOutPhoto !== null): ?>
                            <a href="/attendances/<?= (int) $record->id ?>/photo/out" target="_blank" rel="noopener" class="chip">Foto Out</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($record->notes !== null && $record->notes !== ""): ?>
                    <p class="mt-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600"><?= e($record->notes) ?></p>
                <?php endif; ?>
                <?php if (!empty($canCreateRevision) && !empty($ownEmployeeId) && (int) $record->employeeId === (int) $ownEmployeeId): ?>
                    <div class="mt-2 flex justify-end">
                        <a class="chip" href="/attendance-revisions/create?date=<?= e($record->attendanceDate) ?>"><?= absIcon("edit", "h-3 w-3") ?> Ajukan Revisi</a>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
