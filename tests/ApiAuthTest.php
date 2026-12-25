<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\App\View;
use Programmerkeren\AbsensiOnline\Middleware\ApiAuth;
use Programmerkeren\AbsensiOnline\Service\ApiClientService;

final class ApiAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        View::resetJson();
        ApiAuth::reset();
    }

    protected function tearDown(): void
    {
        ApiAuth::reset();
        unset($_SERVER["HTTP_X_API_KEY"]);
        View::resetJson();
    }

    /** @return array{id: int, token_hash: string} */
    private function createClient(int $ownerId, array $scopes = ["dashboard.view"]): array
    {
        $service = new ApiClientService(self::$pdo);
        $result = $service->create([
            "name" => "Client Auth Test",
            "description" => "",
            "scopes" => $scopes,
            "expires_at" => "",
            "is_active" => true,
        ], $ownerId);

        return [
            "id" => $result["client"]->id,
            "key" => $result["key"],
            "token_hash" => (string) self::$pdo->query("SELECT token_hash FROM api_clients WHERE id = " . $result["client"]->id)->fetchColumn(),
        ];
    }

    private function runAuth(?string $key, ?string $permission = null): void
    {
        if ($key === null) {
            unset($_SERVER["HTTP_X_API_KEY"]);
        } else {
            $_SERVER["HTTP_X_API_KEY"] = $key;
        }

        (new ApiAuth($permission, self::$pdo))->before();
    }

    public function testValidKeyAuthenticatesOwnerAndClient(): void
    {
        $client = $this->createClient($this->adminId());
        View::resetJson();

        $this->runAuth($client["key"]);

        $this->assertFalse(ApiAuth::denied());
        $this->assertNotNull(ApiAuth::user());
        $this->assertSame("admin@local.com", ApiAuth::user()?->email);
        $this->assertNotNull(ApiAuth::client());
        $this->assertSame($client["id"], ApiAuth::client()?->id);
        $this->assertNull(View::$lastJson);
        $this->assertSame(200, View::$lastStatus);
    }

    public function testMissingKeyReturns401(): void
    {
        $this->runAuth(null);

        $this->assertTrue(ApiAuth::denied());
        $this->assertNull(ApiAuth::user());
        $this->assertNull(ApiAuth::client());
        $this->assertSame(401, View::$lastStatus);
        $this->assertIsArray(View::$lastJson);
        $this->assertStringContainsString("X-API-Key", (string) View::$lastJson["error"]);
    }

    public function testInvalidKeysReturn401(): void
    {
        $this->createClient($this->adminId());

        foreach ([
            "bukan-prefix",
            "absk_" . str_repeat("f", 64),
            bin2hex(random_bytes(32)),
            "absk_",
        ] as $key) {
            View::resetJson();
            $this->runAuth($key);

            $this->assertTrue(ApiAuth::denied(), "Key '$key' harus ditolak");
            $this->assertNull(ApiAuth::user());
            $this->assertSame(401, View::$lastStatus);
            $this->assertStringContainsString("tidak valid", (string) View::$lastJson["error"]);
        }
    }

    public function testSessionTokenIsRejectedByApi(): void
    {
        $this->createClient($this->adminId());
        $sessionToken = bin2hex(random_bytes(32));

        $this->runAuth($sessionToken);

        $this->assertTrue(ApiAuth::denied());
        $this->assertSame(401, View::$lastStatus);
        $this->assertStringContainsString("tidak valid", (string) View::$lastJson["error"]);
    }

    public function testInactiveClientReturns401(): void
    {
        $client = $this->createClient($this->adminId());
        self::$pdo->prepare("UPDATE api_clients SET is_active = 0 WHERE id = ?")->execute([$client["id"]]);

        $this->runAuth($client["key"]);

        $this->assertTrue(ApiAuth::denied());
        $this->assertSame(401, View::$lastStatus);
        $this->assertStringContainsString("nonaktif", (string) View::$lastJson["error"]);
    }

    public function testExpiredClientReturns401(): void
    {
        $client = $this->createClient($this->adminId());
        self::$pdo->prepare("UPDATE api_clients SET expires_at = ? WHERE id = ?")
            ->execute([time() - 10, $client["id"]]);

        $this->runAuth($client["key"]);

        $this->assertTrue(ApiAuth::denied());
        $this->assertSame(401, View::$lastStatus);
        $this->assertStringContainsString("kedaluwarsa", (string) View::$lastJson["error"]);
    }

    public function testInactiveOwnerReturns401(): void
    {
        $owner = $this->createUser("owner.api@local.test", "admin");
        $client = $this->createClient($owner->id);
        self::$pdo->prepare("UPDATE users SET is_active = 0 WHERE id = ?")->execute([$owner->id]);

        $this->runAuth($client["key"]);

        $this->assertTrue(ApiAuth::denied());
        $this->assertSame(401, View::$lastStatus);
        $this->assertStringContainsString("tidak aktif", (string) View::$lastJson["error"]);
    }

    public function testClientScopeAllowsPermissionOwnerHas(): void
    {
        $client = $this->createClient($this->adminId(), ["dashboard.view", "payroll.generate"]);
        View::resetJson();

        $this->runAuth($client["key"], "payroll.generate");

        $this->assertFalse(ApiAuth::denied());
        $this->assertNull(View::$lastJson);
    }

    public function testMissingClientScopeReturns403(): void
    {
        $client = $this->createClient($this->adminId(), ["dashboard.view"]);

        $this->runAuth($client["key"], "payroll.generate");

        $this->assertTrue(ApiAuth::denied());
        $this->assertSame(403, View::$lastStatus);
        $this->assertStringContainsString("payroll.generate", (string) View::$lastJson["error"]);
        $this->assertNotNull(ApiAuth::user());
    }

    public function testScopeCannotExceedOwnerPermission(): void
    {
        $admin = $this->createUser("admin.scope@local.test", "admin");
        $client = $this->createClient($admin->id, ["permissions.manage"]);

        $this->runAuth($client["key"], "permissions.manage");

        $this->assertTrue(ApiAuth::denied());
        $this->assertSame(403, View::$lastStatus);
        $this->assertStringContainsString("permissions.manage", (string) View::$lastJson["error"]);
    }

    public function testAdminOwnerWithGrantedScopeIsAllowed(): void
    {
        $admin = $this->createUser("admin.granted@local.test", "admin");
        $client = $this->createClient($admin->id, ["employee.manage"]);

        $this->runAuth($client["key"], "employee.manage");

        $this->assertFalse(ApiAuth::denied());
        $this->assertSame($admin->id, ApiAuth::user()?->id);
    }

    public function testSuperadminWildcardScopeAllowsAnyPermission(): void
    {
        $client = $this->createClient($this->adminId());
        self::$pdo->prepare("UPDATE api_clients SET scopes = '*' WHERE id = ?")->execute([$client["id"]]);

        $this->runAuth($client["key"], "permissions.manage");
        $this->assertFalse(ApiAuth::denied());
        $this->assertTrue(ApiAuth::client()?->hasScope("*"));

        $admin = $this->createUser("admin.wildcard@local.test", "admin");
        $adminClient = $this->createClient($admin->id);
        self::$pdo->prepare("UPDATE api_clients SET scopes = '*' WHERE id = ?")->execute([$adminClient["id"]]);

        View::resetJson();
        $this->runAuth($adminClient["key"], "permissions.manage");
        $this->assertTrue(ApiAuth::denied());
        $this->assertSame(403, View::$lastStatus);
    }

    public function testEachCallResetsPreviousAuthState(): void
    {
        $client = $this->createClient($this->adminId());

        $this->runAuth(null);
        $this->assertTrue(ApiAuth::denied());

        $this->runAuth($client["key"]);
        $this->assertFalse(ApiAuth::denied());
        $this->assertNotNull(ApiAuth::user());

        $this->runAuth("absk_" . str_repeat("0", 64));
        $this->assertTrue(ApiAuth::denied());
        $this->assertNull(ApiAuth::user());
        $this->assertNull(ApiAuth::client());
    }
}
