<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\Exception\ValidationException;
use Programmerkeren\AbsensiOnline\Service\ApiClientService;

final class ApiClientServiceTest extends TestCase
{
    private ApiClientService $service;
    private int $actorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ApiClientService(self::$pdo);
        $this->actorId = $this->adminId();
    }

    /** @param array<string,mixed> $overrides */
    private function createClient(array $overrides = []): array
    {
        return $this->service->create(array_merge([
            "name" => "Aplikasi Test",
            "description" => "Client untuk pengujian",
            "scopes" => ["dashboard.view"],
            "expires_at" => "",
            "is_active" => true,
        ], $overrides), $this->actorId);
    }

    public function testCreateReturnsKeyOnceAndStoresOnlySha256Hash(): void
    {
        $result = $this->createClient([
            "name" => "  Mobile App  ",
            "description" => "  Integrasi mobile  ",
            "scopes" => ["dashboard.view", "employee.view", "dashboard.view"],
        ]);

        $key = $result["key"];
        $client = $result["client"];

        $this->assertMatchesRegularExpression('/^absk_[a-f0-9]{64}$/', $key);
        $this->assertSame("Mobile App", $client->name);
        $this->assertSame("Integrasi mobile", $client->description);
        $this->assertSame("dashboard.view,employee.view", $client->scopes);
        $this->assertSame(["dashboard.view", "employee.view"], $client->scopeList());
        $this->assertNull($client->expiresAt);
        $this->assertTrue($client->isActive);
        $this->assertSame($this->actorId, $client->userId);

        $row = self::$pdo->query("SELECT token_hash FROM api_clients WHERE id = " . $client->id)->fetch();
        $this->assertSame(ApiClientService::hashKey($key), $row["token_hash"]);
        $this->assertSame(hash("sha256", $key), $row["token_hash"]);
        $this->assertSame(64, strlen($row["token_hash"]));
        $this->assertNotSame($key, $row["token_hash"]);
        $this->assertStringNotContainsString($key, json_encode($this->service->findAll()) ?: "");

        $found = $this->service->findByKey($key);
        $this->assertNotNull($found);
        $this->assertSame($client->id, $found->id);
        $this->assertSame($client->id, $this->service->findByKey("  " . $key . "  ")?->id);
        $this->assertSame($client->id, $this->service->findById($client->id)?->id);
    }

    public function testFindByKeyRejectsInvalidTokens(): void
    {
        $this->createClient();

        $this->assertNull($this->service->findByKey(""));
        $this->assertNull($this->service->findByKey("bukan-api-key"));
        $this->assertNull($this->service->findByKey(str_repeat("a", 64)));
        $this->assertNull($this->service->findByKey("absk_" . str_repeat("0", 64)));
        $this->assertNull($this->service->findByKey("absk_pendek"));
    }

    public function testSessionLikeTokenIsNotAcceptedAsApiKey(): void
    {
        $sessionToken = bin2hex(random_bytes(32));
        $this->assertNull($this->service->findByKey($sessionToken));
    }

    public function testExpiryIsStoredAsEndOfDayAndEvaluated(): void
    {
        $tomorrow = $this->futureDate(1);
        $result = $this->createClient(["expires_at" => $tomorrow]);
        $client = $result["client"];

        $expected = strtotime($tomorrow . " 23:59:59");
        $this->assertSame($expected, $client->expiresAt);
        $this->assertFalse($client->isExpired($expected - 1));
        $this->assertFalse($client->isExpired($expected));
        $this->assertTrue($client->isExpired($expected + 1));
        $this->assertTrue($client->canAuthenticate());

        self::$pdo->prepare("UPDATE api_clients SET expires_at = ? WHERE id = ?")
            ->execute([time() - 60, $client->id]);
        $expired = $this->service->findByKey($result["key"]);
        $this->assertNotNull($expired);
        $this->assertTrue($expired->isExpired());
        $this->assertFalse($expired->canAuthenticate());
    }

    public function testCreateInactiveClient(): void
    {
        $result = $this->createClient(["is_active" => false]);

        $this->assertFalse($result["client"]->isActive);
        $this->assertFalse($result["client"]->canAuthenticate());
        $this->assertNotNull($this->service->findByKey($result["key"]));
    }

    public function testCreateValidationCases(): void
    {
        $cases = [
            "nama kosong" => [["name" => "   "], "/nama/i"],
            "nama terlalu panjang" => [["name" => str_repeat("a", 121)], "/120/i"],
            "deskripsi terlalu panjang" => [["description" => str_repeat("b", 256)], "/255/i"],
            "scope kosong" => [["scopes" => []], "/minimal satu/i"],
            "scope tidak dikenal" => [["scopes" => ["dashboard.view", "bogus.key"]], "/tidak dikenal/i"],
            "masa berlaku lampau" => [["expires_at" => "2020-01-01"], "/masa lalu/i"],
            "format masa berlaku salah" => [["expires_at" => "26-12-2026"], "/YYYY-MM-DD/i"],
            "masa berlaku invalid" => [["expires_at" => "2026-02-30"], "/YYYY-MM-DD/i"],
        ];

        foreach ($cases as $label => $case) {
            try {
                $this->createClient($case[0]);
                $this->fail("Kasus '$label' seharusnya ditolak");
            } catch (ValidationException $exception) {
                $this->assertMatchesRegularExpression($case[1], $exception->getMessage(), "Kasus: $label");
            }
        }
    }

    public function testRegenerateReplacesKeyAndInvalidatesOldKey(): void
    {
        $first = $this->createClient();
        $oldKey = $first["key"];
        $clientId = $first["client"]->id;

        $second = $this->service->regenerate($clientId);
        $newKey = $second["key"];

        $this->assertMatchesRegularExpression('/^absk_[a-f0-9]{64}$/', $newKey);
        $this->assertNotSame($oldKey, $newKey);
        $this->assertSame($clientId, $second["client"]->id);
        $this->assertNull($this->service->findByKey($oldKey));
        $this->assertSame($clientId, $this->service->findByKey($newKey)?->id);
        $this->assertSame(1, (int) self::$pdo->query("SELECT COUNT(*) FROM api_clients")->fetchColumn());
    }

    public function testToggleAndDeleteClient(): void
    {
        $result = $this->createClient();
        $id = $result["client"]->id;

        $this->assertFalse($this->service->toggle($id));
        $this->assertFalse($this->service->findById($id)?->isActive);
        $this->assertTrue($this->service->toggle($id));
        $this->assertTrue($this->service->findById($id)?->isActive);

        $this->service->delete($id);
        $this->assertNull($this->service->findById($id));
        $this->assertNull($this->service->findByKey($result["key"]));
        $this->assertSame([], $this->service->findAll());
    }

    public function testMissingClientOperationsThrow(): void
    {
        foreach (["regenerate", "toggle", "delete"] as $method) {
            try {
                if ($method === "delete") {
                    $this->service->delete(999999);
                } else {
                    $this->service->{$method}(999999);
                }
                $this->fail("Operasi $method pada id tidak ada seharusnya ditolak");
            } catch (ValidationException $exception) {
                $this->assertMatchesRegularExpression('/tidak ditemukan/i', $exception->getMessage());
            }
        }

        $this->assertNull($this->service->findById(999999));
    }

    public function testFindAllReturnsOwnerInformation(): void
    {
        $this->createClient(["name" => "Client A"]);
        $this->createClient(["name" => "Client B"]);

        $all = $this->service->findAll();
        $this->assertCount(2, $all);
        $names = array_map(static fn ($client) => $client->name, $all);
        $this->assertContains("Client A", $names);
        $this->assertContains("Client B", $names);
        $this->assertSame("admin@local.com", $all[0]->ownerEmail);
        $this->assertSame("Super Admin", $all[0]->ownerName);
    }
}
