<?php

declare(strict_types=1);

/**
 * Router script untuk PHP built-in dev server.
 * Penggunaan: php -S 127.0.0.1:8000 -t public public/router.php
 * Wajib disertakan agar file statis di dalam direktori nyata ditangani
 * dan semua route diproses oleh public/index.php.
 */

$path = parse_url($_SERVER["REQUEST_URI"] ?? "/", PHP_URL_PATH) ?? "/";

$file = __DIR__ . $path;
if ($path !== "/" && is_file($file)) {
    return false;
}

$dirIndex = rtrim($file, "/\\") . "/index.html";
if (is_dir($file) && is_file($dirIndex)) {
    return false;
}

require __DIR__ . "/index.php";
