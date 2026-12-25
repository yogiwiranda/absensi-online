<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\Service\LoginThrottleService;

final class LoginThrottleServiceTest extends TestCase
{
    private LoginThrottleService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LoginThrottleService(self::$pdo);
    }

    public function testCheckAllowsWhenNoAttempts(): void
    {
        $this->assertNull($this->service->check("admin@local.com", "127.0.0.1"));
    }

    public function testFourFailuresStillAllowed(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->service->recordFailure("admin@local.com", "127.0.0.1");
        }

        $this->assertNull($this->service->check("admin@local.com", "127.0.0.1"));
        $attempts = (int) self::$pdo->query("SELECT attempts FROM login_attempts WHERE scope = 'username'")->fetchColumn();
        $this->assertSame(4, $attempts);
    }

    public function testFifthFailureLocksEmail(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->service->recordFailure("admin@local.com", "127.0.0.1");
        }

        $minutes = $this->service->check("admin@local.com", "127.0.0.1");
        $this->assertNotNull($minutes);
        $this->assertGreaterThan(0, $minutes);
        $this->assertLessThanOrEqual(15, $minutes);

        $this->assertNull($this->service->check("orang.lain@local.com", "10.0.0.99"));
    }

    public function testLockExpiresAfterWindow(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->service->recordFailure("admin@local.com", "127.0.0.1");
        }
        $this->assertNotNull($this->service->check("admin@local.com", "127.0.0.1"));

        self::$pdo->exec("UPDATE login_attempts SET locked_until = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE scope = 'username'");

        $this->assertNull($this->service->check("admin@local.com", "127.0.0.1"));
    }

    public function testWindowRollingResetsAttemptCounter(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->service->recordFailure("admin@local.com", "127.0.0.1");
        }
        self::$pdo->exec("UPDATE login_attempts SET first_attempt_at = DATE_SUB(NOW(), INTERVAL 20 MINUTE) WHERE scope = 'username'");

        $this->service->recordFailure("admin@local.com", "127.0.0.1");
        $this->assertNull($this->service->check("admin@local.com", "127.0.0.1"));
        $attempts = (int) self::$pdo->query("SELECT attempts FROM login_attempts WHERE scope = 'username'")->fetchColumn();
        $this->assertSame(1, $attempts);
    }

    public function testIpIsLockedAfterTwentyFailuresAcrossIdentifiers(): void
    {
        $ip = "203.0.113.10";
        for ($i = 1; $i <= 19; $i++) {
            $this->service->recordFailure("orang{$i}@local.test", $ip);
        }
        $this->assertNull($this->service->check("orang1@local.test", $ip));

        $this->service->recordFailure("orang20@local.test", $ip);

        $minutes = $this->service->check("baru@local.test", $ip);
        $this->assertNotNull($minutes);
        $this->assertGreaterThan(0, $minutes);
        $this->assertLessThanOrEqual(15, $minutes);
        $this->assertNull($this->service->check("baru@local.test", "203.0.113.11"));

        $this->service->reset("baru@local.test");
        $this->assertNotNull($this->service->check("baru@local.test", $ip));
    }

    public function testResetClearsEmailLock(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->service->recordFailure("admin@local.com", "127.0.0.1");
        }
        $this->assertNotNull($this->service->check("admin@local.com", "127.0.0.1"));

        $this->service->reset("admin@local.com");

        $this->assertNull($this->service->check("admin@local.com", "127.0.0.1"));
    }
}
