<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\App\Flasher;

require_once __DIR__ . "/helper.php";

$flash = Flasher::getFlash();
$faviconUrl = absFaviconUrl();
$companyLogoUrl = absCompanyLogoUrl();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#0f172a">
<title><?= e(($pageTitle ?? "Masuk") . " — " . APP_NAME) ?></title>
<link rel="icon" href="<?= e($faviconUrl) ?>">
<link rel="stylesheet" href="/css/app.css?v=<?= (int) @filemtime(__DIR__ . "/../../public/css/app.css") ?>">
</head>
<body class="min-h-screen bg-slate-100 text-slate-800">
<div class="mx-auto flex min-h-screen w-full max-w-md flex-col justify-center bg-white px-6 py-10 shadow-xl">
    <div class="mb-8 text-center">
        <?php if ($companyLogoUrl !== null): ?>
            <div class="mx-auto grid h-14 w-14 place-items-center overflow-hidden rounded-2xl border border-slate-200 bg-white p-1 shadow-sm">
                <img src="<?= e($companyLogoUrl) ?>" alt="Logo perusahaan" class="h-full w-full object-contain">
            </div>
        <?php else: ?>
            <div class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-teal-600 text-white">
                <?= absIcon("camera", "h-8 w-8") ?>
            </div>
        <?php endif; ?>
        <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-slate-900"><?= e(APP_NAME) ?></h1>
        <p class="mt-1 text-sm text-slate-500"><?= e($authHint ?? "Absensi mudah, foto & lokasi") ?></p>
    </div>
    <?php if ($flash !== null): ?>
        <div id="toastWrap" data-toast-src='<?= e(json_encode($flash)) ?>'></div>
    <?php endif; ?>
