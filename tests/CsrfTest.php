<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\App\Csrf;
use Programmerkeren\AbsensiOnline\Repository\SessionRepository;
use Programmerkeren\AbsensiOnline\Service\SessionService;

final class CsrfTest extends TestCase
{
    private function createSession(int $userId): string
    {
        return (new SessionService(self::$pdo))->create($userId);
    }

    public function testTokenIsSixtyFourHexCharsForAnonymous(): void
    {
        unset($_COOKIE[SESSION_COOKIE], $_COOKIE[CSRF_COOKIE]);

        $token = Csrf::token();

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertSame($token, $_COOKIE[CSRF_COOKIE] ?? "");
        $this->assertSame($token, Csrf::token());
    }

    public function testValidateAcceptsExactToken(): void
    {
        unset($_COOKIE[SESSION_COOKIE], $_COOKIE[CSRF_COOKIE]);
        $token = Csrf::token();

        $this->assertTrue(Csrf::validate($token));
        $this->assertFalse(Csrf::validate(strtoupper($token)));
        $this->assertFalse(Csrf::validate("abc"));
        $this->assertFalse(Csrf::validate(""));
        $this->assertFalse(Csrf::validate($token . "x"));
    }

    public function testValidateRejectsWhenNoCookie(): void
    {
        unset($_COOKIE[SESSION_COOKIE], $_COOKIE[CSRF_COOKIE]);

        $this->assertFalse(Csrf::validate("x"));
    }

    public function testSessionTokenIsStoredInSessionRow(): void
    {
        $sessionId = $this->createSession($this->adminId());
        unset($_COOKIE[CSRF_COOKIE]);

        $token = Csrf::token();

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertSame($token, (new SessionRepository(self::$pdo))->findCsrfToken($sessionId));
        $this->assertTrue(Csrf::validate($token));
        $this->assertFalse(Csrf::validate("salah"));
        $this->assertArrayNotHasKey(CSRF_COOKIE, $_COOKIE);

        $this->assertSame($token, Csrf::token());
    }

    public function testSessionTokenIsPreferredOverCookie(): void
    {
        $sessionId = $this->createSession($this->adminId());
        $sessionToken = Csrf::token();
        $_COOKIE[CSRF_COOKIE] = "cookie-token-lain";

        $this->assertTrue(Csrf::validate($sessionToken));
        $this->assertFalse(Csrf::validate("cookie-token-lain"));
        $this->assertSame($sessionToken, (new SessionRepository(self::$pdo))->findCsrfToken($sessionId));
    }

    public function testInjectFormsAddsHiddenInputToPostFormsOnly(): void
    {
        $html = '<form method="post" action="/a"><input name="x"></form>' .
            '<form action="/b" method="GET"><input name="y"></form>' .
            '<form method="POST" action="/c"></form>';

        $result = Csrf::injectForms($html, "tok123");

        $this->assertSame(2, substr_count($result, 'name="_csrf" value="tok123"'));
        $this->assertStringContainsString('<form method="post" action="/a"><input type="hidden"', $result);
        $this->assertStringContainsString('action="/c"><input type="hidden"', $result);
        $this->assertStringContainsString('<form action="/b" method="GET"><input name="y"></form>', $result);
    }

    public function testInjectFormsEscapesToken(): void
    {
        $result = Csrf::injectForms('<form method="post"></form>', 'a"b');

        $this->assertStringContainsString('value="a&quot;b"', $result);
    }

    public function testInjectFormsLeavesNonPostHtmlUntouched(): void
    {
        $html = '<div>no form here</div>';

        $this->assertSame($html, Csrf::injectForms($html, "tok"));
    }
}
