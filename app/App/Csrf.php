<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\App;

use Programmerkeren\AbsensiOnline\Config\Database;
use Programmerkeren\AbsensiOnline\Repository\SessionRepository;

class Csrf
{
    public static function token(): string
    {
        $current = self::currentToken();
        if ($current !== "") {
            return $current;
        }

        $token = bin2hex(random_bytes(32));

        $sessionId = $_COOKIE[SESSION_COOKIE] ?? "";
        if ($sessionId !== "") {
            try {
                $repository = new SessionRepository(Database::getConnection());
                $repository->updateCsrfToken($sessionId, $token);
                return $token;
            } catch (\Throwable) {
                // fallback cookie
            }
        }

        $_COOKIE[CSRF_COOKIE] = $token;
        setcookie(CSRF_COOKIE, $token, [
            "expires" => time() + 3600,
            "path" => "/",
            "secure" => false,
            "httponly" => true,
            "samesite" => "Lax",
        ]);

        return $token;
    }

    public static function validate(string $submitted): bool
    {
        $expected = self::currentToken();
        return $expected !== "" && $submitted !== "" && hash_equals($expected, $submitted);
    }

    public static function injectForms(string $html, string $token): string
    {
        $input = '<input type="hidden" name="_csrf" value="' . htmlspecialchars($token, ENT_QUOTES) . '">';

        return preg_replace(
            '/(<form\b[^>]*\bmethod\s*=\s*["\']?post["\']?[^>]*>)/i',
            '$1' . $input,
            $html
        ) ?? $html;
    }

    private static function currentToken(): string
    {
        $sessionId = $_COOKIE[SESSION_COOKIE] ?? "";
        if ($sessionId !== "") {
            try {
                $repository = new SessionRepository(Database::getConnection());
                $token = $repository->findCsrfToken($sessionId);
                if ($token !== null && $token !== "") {
                    return $token;
                }
            } catch (\Throwable) {
                // abaikan, lanjut ke cookie
            }
        }

        return $_COOKIE[CSRF_COOKIE] ?? "";
    }
}
