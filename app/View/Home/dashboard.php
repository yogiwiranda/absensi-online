<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\Domain\Employee;

$tiles = [];
$badgeFor = static fn (string $key): int => (int) ($tileBadges[$key] ?? 0);
if (!empty($canClock)) {
    $tiles[] = ["href" => "/attendance", "icon" => "camera", "label" => "Absensi"];
}
$tiles[] = ["href" => "/attendances", "icon" => "list", "label" => "Riwayat"];
if (!empty($canViewLeaves)) {
    $tiles[] = ["href" => "/leaves", "icon" => "calendar", "label" => "Cuti/Izin", "badge" => $badgeFor("leaves")];
}
if (!empty($canViewOvertimes)) {
    $tiles[] = ["href" => "/overtimes", "icon" => "clock", "label" => "Lembur", "badge" => $badgeFor("overtimes")];
}
if (!empty($canViewRevisions)) {
    $tiles[] = ["href" => "/attendance-revisions", "icon" => "edit", "label" => "Revisi", "badge" => $badgeFor("revisions")];
}
if (!empty($canViewPayslips)) {
    $tiles[] = ["href" => "/payslips", "icon" => "receipt", "label" => "Slip Gaji", "badge" => $badgeFor("payslips")];
}
if (!empty($canManageEmployees)) {
    $tiles[] = ["href" => "/employees", "icon" => "users", "label" => "Karyawan"];
}
if (!empty($canManageWages)) {
    $tiles[] = ["href" => "/wages", "icon" => "wallet", "label" => "Upah"];
}
if (!empty($canGeneratePayroll)) {
    $tiles[] = ["href" => "/payroll", "icon" => "settings", "label" => "Payroll"];
}
if (!empty($canViewReports)) {
    $tiles[] = ["href" => "/reports", "icon" => "chart", "label" => "Laporan"];
}
?>
<section class="rounded-2xl bg-gradient-to-br from-teal-600 to-emerald-600 p-4 text-white shadow-md">
    <p class="text-xs font-medium uppercase tracking-wider text-teal-100"><?= e(date("l, d F Y", strtotime($todayDate))) ?></p>
    <h2 class="mt-1 text-xl font-extrabold">Halo, <?= e($user->name) ?>!</h2>
    <?php if ($employee !== null): ?>
        <p class="mt-2 text-sm text-teal-50"><?= e($employee->name) ?><?= $employee->nip ? " · " . e($employee->nip) : "" ?><?= $employee->divisionName ? " · " . e($employee->divisionName) : "" ?></p>
        <span class="mt-2 inline-flex rounded-full bg-white/20 px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wide"><?= e(Employee::categoryLabel($employee->category)) ?></span>
    <?php else: ?>
        <p class="mt-2 rounded-xl bg-white/15 px-3 py-2 text-xs leading-relaxed">Akun Anda belum tertaut ke data karyawan. Hubungi admin agar bisa melakukan absensi &amp; mengajukan cuti/lembur.</p>
    <?php endif; ?>
</section>

<?php if ($employee !== null): ?>
<section class="card">
    <div class="flex items-center justify-between">
        <div>
            <h3 class="card-title">Absensi Hari Ini</h3>
            <p class="card-sub"><?= e(formatDate($today !== null ? $today->attendanceDate : $todayDate)) ?></p>
        </div>
        <?php if ($today !== null): ?>
            <div class="flex flex-col items-end gap-1">
                <?= statusBadge($today->status) ?>
                <?= shiftBadge($today->shift) ?>
            </div>
        <?php else: ?>
            <span class="badge badge-gray">Belum Absen</span>
        <?php endif; ?>
    </div>

    <?php if ($today === null): ?>
        <p class="mt-3 text-sm text-slate-500">Anda belum melakukan clock in hari ini.</p>
        <?php if (!empty($canClock)): ?>
            <a class="btn btn-primary btn-block mt-3" href="/attendance"><?= absIcon("camera", "h-4 w-4") ?> Clock In Sekarang</a>
        <?php endif; ?>
    <?php else: ?>
        <dl class="mt-3 divide-y divide-slate-100">
            <div class="kv"><dt>Clock In</dt><dd><?= e(formatTime($today->clockInAt)) ?> · <?= $today->clockInDistanceM !== null ? e((string) $today->clockInDistanceM) . " m" : "-" ?></dd></div>
            <?php if ($today->clockOutAt !== null): ?>
                <div class="kv"><dt>Clock Out</dt><dd><?= e(formatTime($today->clockOutAt)) ?> · <?= $today->clockOutDistanceM !== null ? e((string) $today->clockOutDistanceM) . " m" : "-" ?></dd></div>
            <?php endif; ?>
            <?php if ($today->notes !== null && $today->notes !== ""): ?>
                <div class="kv"><dt>Catatan</dt><dd class="font-normal"><?= e($today->notes) ?></dd></div>
            <?php endif; ?>
        </dl>
        <?php if ($today->clockInAt !== null && $today->clockOutAt === null && !empty($canClock)): ?>
            <a class="btn btn-primary btn-block mt-3" href="/attendance"><?= absIcon("clock", "h-4 w-4") ?> Clock Out</a>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>

<section>
    <p class="section-title">Menu</p>
    <div class="grid grid-cols-4 gap-2">
        <?php foreach ($tiles as $tile): ?>
            <a class="menu-tile" href="<?= e($tile["href"]) ?>">
                <span class="relative inline-flex">
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-teal-50 text-teal-600"><?= absIcon($tile["icon"], "h-5 w-5") ?></span>
                    <?php if (($tile["badge"] ?? 0) > 0): ?>
                        <span class="nav-count-badge"><?= ($tile["badge"] ?? 0) > 99 ? "99+" : (int) $tile["badge"] ?></span>
                    <?php endif; ?>
                </span>
                <span class="leading-tight"><?= e($tile["label"]) ?></span>
            </a>
        <?php endforeach; ?>
        <?php if ($user->isSuperadmin()): ?>
            <a class="menu-tile" href="/docs/" target="_blank" rel="noopener">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-slate-100 text-slate-600"><?= absIcon("book", "h-5 w-5") ?></span>
                <span class="leading-tight">API Docs</span>
            </a>
        <?php endif; ?>
    </div>
</section>

<?php if ($recent !== []): ?>
<section class="card">
    <h3 class="card-title mb-1">Absensi Terakhir</h3>
    <div class="divide-y divide-slate-100">
        <?php foreach ($recent as $item): ?>
            <div class="list-row">
                <div>
                    <p class="text-sm font-semibold text-slate-800"><?= e(formatDate($item->attendanceDate)) ?></p>
                    <p class="text-xs text-slate-500">In <?= e(formatTime($item->clockInAt)) ?> · Out <?= e(formatTime($item->clockOutAt)) ?></p>
                </div>
                <div class="flex flex-col items-end gap-1">
                    <?= statusBadge($item->status) ?>
                    <?= shiftBadge($item->shift) ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
