<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\App\View;

require_once __DIR__ . "/helper.php";

$code = $errorCode ?? 500;
$message = $errorMessage ?? null;
$titles = [
    403 => "Akses Ditolak",
    404 => "Halaman Tidak Ditemukan",
    419 => "Form Kadaluarsa",
    500 => "Terjadi Kesalahan",
];
$descriptions = [
    403 => "Anda tidak memiliki izin untuk membuka halaman ini.",
    404 => "Halaman yang Anda cari tidak ada atau telah dipindahkan.",
    419 => "Token keamanan form sudah kedaluwarsa. Muat ulang halaman lalu coba lagi.",
    500 => "Terjadi kesalahan internal pada server. Silakan coba lagi beberapa saat.",
];
$title = $titles[$code] ?? "Terjadi Kesalahan";
$desc = $message ?? ($descriptions[$code] ?? $descriptions[500]);
$target = ($code === 403) ? "/" : "/";
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e((string) $code) ?> — <?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="icon" href="<?= e(absFaviconUrl()) ?>">
<link rel="stylesheet" href="/css/app.css">
</head>
<body class="min-h-screen bg-slate-100">
<div class="mx-auto flex min-h-screen w-full max-w-md flex-col items-center justify-center gap-4 bg-white px-6 text-center shadow-xl">
    <p class="text-7xl font-extrabold text-teal-600"><?= e((string) $code) ?></p>
    <h1 class="text-xl font-bold text-slate-900"><?= e($title) ?></h1>
    <p class="max-w-xs text-sm leading-relaxed text-slate-500"><?= e($desc) ?></p>
    <a class="btn btn-primary" href="<?= e($target) ?>">Kembali ke Beranda</a>
</div>
</body>
</html>
