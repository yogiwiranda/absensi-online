<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\App;

class Flasher
{
    public static function flash(string $message, string $type = "success"): void
    {
        $payload = json_encode(["message" => $message, "type" => $type]);
        setcookie(FLASH_COOKIE, $payload, [
            "expires" => time() + FLASH_DURATION,
            "path" => "/",
            "secure" => false,
            "httponly" => true,
            "samesite" => "Lax",
        ]);
        $_COOKIE[FLASH_COOKIE] = $payload;
    }

    public static function getFlash(): ?array
    {
        $value = $_COOKIE[FLASH_COOKIE] ?? null;
        if ($value === null) {
            return null;
        }

        self::clear();

        $decoded = json_decode($value, true);
        if (!is_array($decoded) || !isset($decoded["message"])) {
            return null;
        }

        return [
            "message" => $decoded["message"],
            "type" => $decoded["type"] ?? "success",
        ];
    }

    private static function clear(): void
    {
        setcookie(FLASH_COOKIE, "", [
            "expires" => time() - 3600,
            "path" => "/",
            "secure" => false,
            "httponly" => true,
            "samesite" => "Lax",
        ]);
        unset($_COOKIE[FLASH_COOKIE]);
    }
}
