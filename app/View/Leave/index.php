<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\Domain\LeaveRequest;

$filters = ["" => "Semua", "pending" => "Pending", "approved" => "Approved", "rejected" => "Rejected"];
?>
<?php if (!empty($canCreate)): ?>
    <a class="btn btn-primary btn-block" href="/leaves/create"><?= absIcon("plus", "h-4 w-4") ?> Ajukan Cuti / Izin / Sakit</a>
<?php endif; ?>

<div class="flex flex-wrap gap-1.5">
    <?php foreach ($filters as $key => $label): ?>
        <a class="chip<?= $statusFilter === $key ? " border-teal-300 bg-teal-50 text-teal-700" : "" ?>" href="/leaves<?= $key !== "" ? "?status=" . $key : "" ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($requests === []): ?>
    <div class="empty">Belum ada pengajuan cuti / izin / sakit.</div>
<?php else: ?>
    <div class="space-y-2">
        <?php foreach ($requests as $request): ?>
            <article class="card">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-slate-900"><?= e(LeaveRequest::typeLabel($request->type)) ?></p>
                        <p class="text-xs text-slate-500"><?= e(formatDate($request->startDate)) ?> — <?= e(formatDate($request->endDate)) ?></p>
                        <?php if ($isAdmin && $request->employeeName !== null): ?>
                            <p class="mt-0.5 truncate text-xs text-slate-500"><?= e($request->employeeName) ?><?= $request->employeeNip ? " · " . e($request->employeeNip) : "" ?></p>
                        <?php endif; ?>
                    </div>
                    <?= statusBadge($request->status) ?>
                </div>
                <p class="mt-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600"><?= e($request->reason) ?></p>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    <?php if ($request->attachment !== null): ?>
                        <a class="chip" href="/uploads/<?= e($request->attachment) ?>" target="_blank" rel="noopener"><?= absIcon("download", "h-3 w-3") ?> Lampiran</a>
                    <?php endif; ?>
                    <?php if ($request->reviewedAt !== null): ?>
                        <span class="chip">Direview <?= e(formatDate($request->reviewedAt)) ?><?= $request->reviewerName ? " oleh " . e($request->reviewerName) : "" ?></span>
                    <?php endif; ?>
                </div>
                <?php if ($request->reviewNote !== null && $request->reviewNote !== ""): ?>
                    <p class="mt-2 text-xs text-slate-500"><strong>Catatan:</strong> <?= e($request->reviewNote) ?></p>
                <?php endif; ?>

                <?php if ($isAdmin && $request->status === "pending" && $request->employeeUserId !== (int) $user->id): ?>
                    <div class="mt-3 space-y-2 border-t border-slate-100 pt-3">
                        <form method="post" action="/leaves/<?= (int) $request->id ?>/approve" class="space-y-2">
                            <input class="input" name="note" type="text" placeholder="Catatan persetujuan (opsional)">
                            <button type="submit" class="btn btn-primary btn-sm btn-block" data-confirm="Setujui pengajuan ini dan tandai absensi?"><?= absIcon("check", "h-3.5 w-3.5") ?> Setujui</button>
                        </form>
                        <form method="post" action="/leaves/<?= (int) $request->id ?>/reject" class="space-y-2">
                            <input class="input" name="note" type="text" placeholder="Alasan penolakan (opsional)">
                            <button type="submit" class="btn btn-danger btn-sm btn-block" data-confirm="Tolak pengajuan ini?"><?= absIcon("x", "h-3.5 w-3.5") ?> Tolak</button>
                        </form>
                    </div>
                <?php elseif ($request->status === "pending"): ?>
                    <p class="mt-2 text-[11px] text-slate-400">Menunggu persetujuan admin.</p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
