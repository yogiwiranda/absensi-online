<?php

declare(strict_types=1);

$filters = ["" => "Semua", "pending" => "Pending", "approved" => "Approved", "rejected" => "Rejected"];
$fmtDateTime = static fn (?string $dt): string => $dt !== null && $dt !== "" ? formatDate($dt) . " " . formatTime($dt) : "-";
?>
<?php if (!empty($canCreate)): ?>
    <a class="btn btn-primary btn-block" href="/attendance-revisions/create"><?= absIcon("plus", "h-4 w-4") ?> Ajukan Revisi Absensi</a>
<?php endif; ?>

<div class="flex flex-wrap gap-1.5">
    <?php foreach ($filters as $key => $label): ?>
        <a class="chip<?= $statusFilter === $key ? " border-teal-300 bg-teal-50 text-teal-700" : "" ?>" href="/attendance-revisions<?= $key !== "" ? "?status=" . $key : "" ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($requests === []): ?>
    <div class="empty">Belum ada pengajuan revisi absensi.</div>
<?php else: ?>
    <div class="space-y-2">
        <?php foreach ($requests as $request): ?>
            <?php
            $current = $currentAttendances[$request->id] ?? null;
            $isOwn = $request->employeeUserId !== null && (int) $request->employeeUserId === (int) $user->id;
            $draftPeriod = $draftPeriods[$request->id] ?? null;
            ?>
            <article class="card">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-900">Revisi Absensi</p>
                        <p class="text-xs text-slate-500">Tanggal mulai shift: <?= e(formatDate($request->attendanceDate)) ?></p>
                        <?php if ($isApprover && $request->employeeName !== null): ?>
                            <p class="mt-0.5 truncate text-xs text-slate-500"><?= e($request->employeeName) ?><?= $request->employeeNip ? " · " . e($request->employeeNip) : "" ?></p>
                        <?php endif; ?>
                        <div class="mt-1"><?= shiftBadge($request->shift) ?></div>
                    </div>
                    <?= statusBadge($request->status) ?>
                </div>

                <?php if ($request->status !== "approved"): ?>
                    <div class="mt-2 rounded-lg bg-slate-50 px-3 py-2">
                        <p class="text-[11px] font-bold uppercase tracking-wide text-slate-400">Absensi Saat Ini</p>
                        <?php if ($current === null): ?>
                            <p class="mt-1 text-xs text-slate-500">Belum ada data absensi pada tanggal ini.</p>
                        <?php else: ?>
                            <div class="mt-1 flex flex-wrap items-center gap-1.5"><?= statusBadge($current->status) ?><?= shiftBadge($current->shift) ?></div>
                            <p class="mt-1 text-xs text-slate-600">Clock In: <?= e($fmtDateTime($current->clockInAt)) ?></p>
                            <p class="text-xs text-slate-600">Clock Out: <?= e($fmtDateTime($current->clockOutAt)) ?></p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="mt-2 rounded-lg bg-slate-50 px-3 py-2">
                        <p class="text-[11px] font-bold uppercase tracking-wide text-slate-400">Sebelum Revisi</p>
                        <?php if ($request->wasCreatedNew()): ?>
                            <p class="mt-1 text-xs text-slate-500">Belum ada data absensi (baris absensi baru dibuat).</p>
                        <?php else: ?>
                            <?php if ($request->previousShift !== null): ?>
                                <div class="mt-1"><?= shiftBadge($request->previousShift) ?></div>
                            <?php endif; ?>
                            <?php if ($request->previousStatus !== null): ?>
                                <div class="mt-1"><?= statusBadge($request->previousStatus) ?></div>
                            <?php endif; ?>
                            <p class="mt-1 text-xs text-slate-600">Clock In: <?= e($fmtDateTime($request->previousClockInAt)) ?></p>
                            <p class="text-xs text-slate-600">Clock Out: <?= e($fmtDateTime($request->previousClockOutAt)) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="mt-2 rounded-lg bg-teal-50 px-3 py-2">
                    <p class="text-[11px] font-bold uppercase tracking-wide text-teal-600">Usulan Revisi</p>
                    <p class="mt-1 text-xs text-slate-700">Clock In: <?= e($fmtDateTime($request->clockInAt)) ?></p>
                    <p class="text-xs text-slate-700">Clock Out: <?= e($fmtDateTime($request->clockOutAt)) ?></p>
                    <?php if ($request->status === "approved" && $current !== null): ?>
                        <div class="mt-1 flex flex-wrap items-center gap-1.5"><?= statusBadge($current->status) ?><?= shiftBadge($request->shift) ?></div>
                    <?php endif; ?>
                </div>

                <p class="mt-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600"><strong>Alasan:</strong> <?= e($request->reason) ?></p>

                <div class="mt-2 flex flex-wrap gap-1.5">
                    <?php if ($request->reviewedAt !== null): ?>
                        <span class="chip">Direview <?= e(formatDate($request->reviewedAt)) ?><?= $request->reviewerName ? " oleh " . e($request->reviewerName) : "" ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($request->reviewNote !== null && $request->reviewNote !== ""): ?>
                    <p class="mt-2 text-xs text-slate-500"><strong>Catatan:</strong> <?= e($request->reviewNote) ?></p>
                <?php endif; ?>

                <?php if ($request->status === "approved" && !empty($canGeneratePayroll) && $draftPeriod !== null): ?>
                    <div class="mt-2 rounded-xl border border-amber-200 bg-amber-50 p-2.5 text-xs leading-relaxed text-amber-800">
                        <p>Tanggal ini tercakup periode payroll draft. Generate ulang periode draft agar slip memakai data revisi terbaru.</p>
                        <a class="btn btn-secondary btn-sm mt-2" href="/payroll/<?= (int) $draftPeriod->id ?>"><?= absIcon("refresh", "h-3.5 w-3.5") ?> Buka Periode Draft</a>
                    </div>
                <?php endif; ?>

                <?php if ($isApprover && $request->status === "pending" && !$isOwn): ?>
                    <div class="mt-3 space-y-2 border-t border-slate-100 pt-3">
                        <form method="post" action="/attendance-revisions/<?= (int) $request->id ?>/approve" class="space-y-2">
                            <input class="input" name="note" type="text" placeholder="Catatan persetujuan (opsional)" maxlength="500">
                            <button type="submit" class="btn btn-primary btn-sm btn-block" data-confirm="Setujui revisi ini dan terapkan ke data absensi?"><?= absIcon("check", "h-3.5 w-3.5") ?> Setujui</button>
                        </form>
                        <form method="post" action="/attendance-revisions/<?= (int) $request->id ?>/reject" class="space-y-2">
                            <input class="input" name="note" type="text" placeholder="Alasan penolakan (opsional)" maxlength="500">
                            <button type="submit" class="btn btn-danger btn-sm btn-block" data-confirm="Tolak pengajuan revisi ini?"><?= absIcon("x", "h-3.5 w-3.5") ?> Tolak</button>
                        </form>
                    </div>
                <?php elseif ($request->status === "pending"): ?>
                    <p class="mt-2 text-[11px] text-slate-400">Menunggu persetujuan admin.</p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
