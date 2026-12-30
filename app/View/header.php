<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\App\Flasher;
use Programmerkeren\AbsensiOnline\Service\PermissionService;
use Programmerkeren\AbsensiOnline\Service\SessionService;

require_once __DIR__ . "/helper.php";

$headerUser = $headerUser ?? ($user ?? null) ?? (new SessionService())->current();
$permissionService = new PermissionService();

$requestUri = $_SERVER["REQUEST_URI"] ?? "/";
$currentPath = $_SERVER["PATH_INFO"] ?? parse_url($requestUri, PHP_URL_PATH) ?? "/";
$activePath = rtrim($currentPath, "/") ?: "/";

$flash = Flasher::getFlash();
$faviconUrl = absFaviconUrl();
$companyLogoUrl = absCompanyLogoUrl();

$menuSections = [];
$menuSections[] = ["label" => "Utama", "items" => [
    ["href" => "/", "icon" => "home", "label" => "Beranda", "show" => true],
    ["href" => "/attendance", "icon" => "camera", "label" => "Absensi Hari Ini", "show" => $headerUser !== null && $permissionService->userHas($headerUser, "attendance.clock")],
    ["href" => "/attendances", "icon" => "list", "label" => "Riwayat Absensi", "show" => $headerUser !== null && $permissionService->userHas($headerUser, "attendance.view")],
]];

$leaveItems = [];
if ($headerUser !== null && $permissionService->userHas($headerUser, "leave.view")) {
    $leaveItems[] = ["href" => "/leaves", "icon" => "calendar", "label" => "Cuti / Izin / Sakit", "show" => true];
}
if ($headerUser !== null && $permissionService->userHas($headerUser, "overtime.view")) {
    $leaveItems[] = ["href" => "/overtimes", "icon" => "clock", "label" => "Lembur", "show" => true];
}
if ($headerUser !== null && $permissionService->userHas($headerUser, "revision.view")) {
    $leaveItems[] = ["href" => "/attendance-revisions", "icon" => "edit", "label" => "Revisi Absensi", "show" => true];
}
if ($headerUser !== null && $permissionService->userHas($headerUser, "payroll.view")) {
    $leaveItems[] = ["href" => "/payslips", "icon" => "receipt", "label" => "Slip Gaji", "show" => true];
}
if ($leaveItems !== []) {
    $menuSections[] = ["label" => "Pengajuan & Gaji", "items" => $leaveItems];
}

$masterItems = [];
$masterMap = [
    ["href" => "/employees", "icon" => "users", "label" => "Karyawan", "perm" => "employee.view"],
    ["href" => "/divisions", "icon" => "building", "label" => "Divisi", "perm" => "employee.manage"],
    ["href" => "/wages", "icon" => "wallet", "label" => "Upah Harian", "perm" => "wage.manage"],
    ["href" => "/payroll", "icon" => "receipt", "label" => "Penggajian", "perm" => "payroll.generate"],
    ["href" => "/reports", "icon" => "chart", "label" => "Laporan", "perm" => "report.view"],
];
foreach ($masterMap as $item) {
    if ($headerUser !== null && $permissionService->userHas($headerUser, $item["perm"])) {
        $masterItems[] = ["href" => $item["href"], "icon" => $item["icon"], "label" => $item["label"], "show" => true];
    }
}
if ($masterItems !== []) {
    $menuSections[] = ["label" => "Master & Laporan", "items" => $masterItems];
}

$adminItems = [];
$adminMap = [
    ["href" => "/users", "icon" => "users", "label" => "Pengguna", "perm" => "user.manage"],
    ["href" => "/permissions", "icon" => "shield", "label" => "Hak Akses & Pengaturan", "perm" => "permissions.manage"],
    ["href" => "/api-clients", "icon" => "key", "label" => "API Client", "perm" => "api_client.manage"],
    ["href" => "/settings/backup", "icon" => "database", "label" => "Backup & Restore", "perm" => "backup.manage"],
];
foreach ($adminMap as $item) {
    if ($headerUser !== null && $permissionService->userHas($headerUser, $item["perm"])) {
        $adminItems[] = ["href" => $item["href"], "icon" => $item["icon"], "label" => $item["label"], "show" => true];
    }
}
if ($adminItems !== []) {
    $menuSections[] = ["label" => "Administrasi", "items" => $adminItems];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#0f172a">
<title><?= e(($pageTitle ?? "Beranda") . " — " . APP_NAME) ?></title>
<link rel="icon" href="<?= e($faviconUrl) ?>">
<link rel="stylesheet" href="/css/app.css?v=<?= (int) @filemtime(__DIR__ . "/../../public/css/app.css") ?>">
</head>
<body class="min-h-screen bg-slate-200 text-slate-800">
<div class="relative mx-auto flex min-h-screen w-full max-w-md flex-col bg-slate-50 shadow-xl">
    <header class="sticky top-0 z-30 flex items-center gap-2 border-b border-slate-200 bg-white/95 px-3 py-2.5 backdrop-blur">
        <button type="button" class="icon-btn" data-drawer-toggle aria-label="Buka menu"><?= absIcon("menu") ?></button>
        <div class="min-w-0 flex-1">
            <p class="truncate text-base font-bold leading-tight text-slate-900"><?= e($pageTitle ?? APP_SHORT) ?></p>
            <p class="truncate text-[11px] font-medium uppercase tracking-wide text-slate-400"><?= e(APP_NAME) ?></p>
        </div>
        <?php if ($headerUser !== null && $headerUser->isSuperadmin()): ?>
            <a class="icon-btn" href="/docs/" target="_blank" rel="noopener" aria-label="Dokumentasi API" title="Dokumentasi API"><?= absIcon("book") ?></a>
        <?php endif; ?>
        <a class="grid h-10 w-10 place-items-center rounded-full bg-teal-600 text-sm font-bold text-white" href="/profile" aria-label="Profil"><?= e(strtoupper(substr($headerUser?->name ?? "?", 0, 1))) ?></a>
    </header>

    <div class="drawer" id="drawer" hidden>
        <div class="drawer-backdrop" data-drawer-close></div>
        <aside class="drawer-panel" aria-label="Menu navigasi">
            <div class="flex items-center justify-between border-b border-slate-200 px-4 py-4">
                <div class="flex items-center gap-3">
                    <?php if ($companyLogoUrl !== null): ?>
                        <span class="grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-xl border border-slate-200 bg-white p-0.5">
                            <img src="<?= e($companyLogoUrl) ?>" alt="Logo perusahaan" class="h-full w-full object-contain">
                        </span>
                    <?php else: ?>
                        <span class="grid h-10 w-10 place-items-center rounded-xl bg-teal-600 text-white"><?= absIcon("camera") ?></span>
                    <?php endif; ?>
                    <div>
                        <p class="text-sm font-bold text-slate-900"><?= e(APP_NAME) ?></p>
                        <p class="text-xs text-slate-500">v<?= e(APP_VERSION) ?></p>
                    </div>
                </div>
                <button type="button" class="icon-btn" data-drawer-close aria-label="Tutup menu"><?= absIcon("x") ?></button>
            </div>
            <div class="flex-1 overflow-y-auto px-3 py-3">
                <?php foreach ($menuSections as $section): ?>
                    <p class="px-2 pb-1 pt-3 text-[11px] font-bold uppercase tracking-wider text-slate-400"><?= e($section["label"]) ?></p>
                    <div class="space-y-1">
                        <?php foreach ($section["items"] as $item): ?>
                            <?php if (empty($item["show"])) { continue; } ?>
                            <?php $isActive = absNavActive($item["href"], $activePath); ?>
                            <a class="drawer-link<?= $isActive ? " is-active" : "" ?>" href="<?= e($item["href"]) ?>">
                                <?= absIcon($item["icon"]) ?>
                                <span><?= e($item["label"]) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
                <div class="mt-4 border-t border-slate-200 pt-3">
                    <a class="drawer-link" href="/profile"><?= absIcon("user") ?><span>Profil Saya</span></a>
                    <a class="drawer-link" href="/password"><?= absIcon("shield") ?><span>Ubah Password</span></a>
                    <a class="drawer-link text-red-600" href="/logout" data-confirm="Yakin ingin keluar dari aplikasi?"><?= absIcon("logout") ?><span>Keluar</span></a>
                </div>
            </div>
            <div class="border-t border-slate-200 px-4 py-3 text-xs text-slate-500">
                <p class="font-semibold text-slate-700"><?= e($headerUser?->name ?? "-") ?></p>
                <p><?= e($headerUser?->email ?? "") ?> · <?= e(ucfirst($headerUser?->role ?? "-")) ?></p>
            </div>
        </aside>
    </div>

    <main class="flex-1 space-y-4 px-4 pb-28 pt-4">
        <?php if ($flash !== null): ?>
            <div id="toastWrap" data-toast-src='<?= e(json_encode($flash)) ?>'></div>
        <?php endif; ?>
