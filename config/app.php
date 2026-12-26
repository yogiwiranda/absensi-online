<?php

declare(strict_types=1);

date_default_timezone_set("Asia/Jakarta");

const APP_NAME = "Absensi Online";
const APP_SHORT = "Absensi";
const APP_VERSION = "1.1.0";

const SESSION_COOKIE = "ABS-SESSION";
const FLASH_COOKIE = "ABS-FLASH";
const CSRF_COOKIE = "ABS-CSRF";

const SESSION_DURATION = 18000;
const FLASH_DURATION = 30;

const BASE_PATH = __DIR__ . "/../";

const UPLOAD_PATH = __DIR__ . "/../public/uploads";
const BACKUP_PATH = __DIR__ . "/../storage/backups";

function formatDate(?string $value, bool $withTime = false): string
{
    if ($value === null || $value === "") {
        return "-";
    }
    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return $value;
    }

    return date($withTime ? "d-m-Y H:i" : "d-m-Y", $timestamp);
}

function formatTime(?string $value): string
{
    if ($value === null || $value === "") {
        return "-";
    }
    $timestamp = strtotime($value);

    return $timestamp === false ? $value : date("H:i", $timestamp);
}

function formatNumber(float|int|string|null $value): string
{
    return number_format((float) $value, 0, ",", ".");
}

function formatRupiah(float|int|string|null $value): string
{
    return "Rp " . number_format((float) $value, 0, ",", ".");
}
