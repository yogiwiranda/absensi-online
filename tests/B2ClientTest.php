<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline;

use Programmerkeren\AbsensiOnline\Service\B2Client;

final class B2ClientTest extends TestCase
{
    private function config(array $overrides = []): array
    {
        return array_merge([
            "key_id" => "keyid",
            "application_key" => "appkey",
            "bucket_name" => "my-bucket",
            "bucket_id" => "bucket-123",
            "auth_base_url" => "https://auth.example.test/",
        ], $overrides);
    }

    private function authResponse(array $overrides = []): array
    {
        return array_merge([
            "authorizationToken" => "auth-token",
            "apiInfo" => [
                "storageApi" => [
                    "apiUrl" => "https://api.example.test",
                    "downloadUrl" => "https://download.example.test",
                    "bucketId" => "bucket-from-auth",
                    "bucketName" => "bucket-from-auth-name",
                    "allowed" => [
                        "capabilities" => ["listFiles", "readFiles", "shareFiles", "writeFiles"],
                        "buckets" => [
                            ["id" => "bucket-from-auth", "name" => "bucket-from-auth-name"],
                        ],
                    ],
                ],
            ],
        ], $overrides);
    }

    private function jsonResponse(int $status, array $data): array
    {
        return [
            "status" => $status,
            "headers" => ["content-type" => "application/json"],
            "body" => json_encode($data, JSON_UNESCAPED_SLASHES),
        ];
    }

    /**
     * @param callable(array<string,mixed>):array{status:int,headers:array<string,string>,body:string} $uploadHandler
     * @return array{client:B2Client,calls:array<int,array<string,mixed>>}
     */
    private function makeClient(callable $uploadHandler, ?callable $apiHandler = null): array
    {
        $calls = [];
        $transport = function (string $method, string $url, array $headers, ?string $body) use (&$calls, $uploadHandler, $apiHandler): array {
            $calls[] = ["method" => $method, "url" => $url, "headers" => $headers, "body" => $body];

            if (str_ends_with($url, "/b2_authorize_account")) {
                return $this->jsonResponse(200, $this->authResponse());
            }
            if (str_contains($url, "upload.example.test")) {
                return $uploadHandler(["method" => $method, "url" => $url, "headers" => $headers, "body" => $body]);
            }
            if ($apiHandler !== null) {
                $handled = $apiHandler(["method" => $method, "url" => $url, "headers" => $headers, "body" => $body]);
                if ($handled !== null) {
                    return $handled;
                }
            }
            if (str_ends_with($url, "/b2_get_upload_url")) {
                return $this->jsonResponse(200, [
                    "uploadUrl" => "https://upload.example.test/upload",
                    "authorizationToken" => "upload-token",
                ]);
            }
            if (str_ends_with($url, "/b2_list_file_names")) {
                return $this->jsonResponse(200, ["files" => []]);
            }
            if (str_ends_with($url, "/b2_get_download_authorization")) {
                return $this->jsonResponse(200, ["authorizationToken" => "dl-token"]);
            }

            return $this->jsonResponse(404, ["code" => "not_found", "message" => "Unknown URL " . $url]);
        };

        return ["client" => new B2Client($this->config(), $transport), "calls" => &$calls];
    }

    private function headerValue(array $headers, string $name): ?string
    {
        foreach ($headers as $header) {
            if (stripos($header, $name . ":") === 0) {
                return trim(substr($header, strlen($name) + 1));
            }
        }

        return null;
    }

    public function testUploadSendsRawBinaryWithSha1AndHeaders(): void
    {
        $path = sys_get_temp_dir() . "/b2test_" . uniqid("", true) . ".bin";
        file_put_contents($path, "hello-b2-content");

        try {
            $made = $this->makeClient(function (array $request): array {
                $this->assertSame("hello-b2-content", $request["body"]);
                $this->assertSame("upload-token", $this->headerValue($request["headers"], "Authorization"));

                return $this->jsonResponse(200, [
                    "fileId" => "file-1",
                    "fileName" => "attendance/photo one.webp",
                    "contentLength" => strlen("hello-b2-content"),
                    "contentSha1" => sha1("hello-b2-content"),
                ]);
            });
            $client = $made["client"];

            $result = $client->uploadFile("attendance/photo one.webp", $path, "image/webp");

            $this->assertSame("file-1", $result["fileId"]);
            $this->assertSame(strlen("hello-b2-content"), $result["contentLength"]);

            $calls = $made["calls"];
            $this->assertCount(3, $calls);

            $this->assertSame("POST", $calls[0]["method"]);
            $this->assertSame("https://auth.example.test/b2api/v3/b2_authorize_account", $calls[0]["url"]);
            $this->assertSame("Basic " . base64_encode("keyid:appkey"), $this->headerValue($calls[0]["headers"], "Authorization"));
            $this->assertSame("{}", $calls[0]["body"]);

            $this->assertSame("https://api.example.test/b2api/v3/b2_get_upload_url", $calls[1]["url"]);
            $this->assertSame("auth-token", $this->headerValue($calls[1]["headers"], "Authorization"));
            $payload = json_decode((string) $calls[1]["body"], true);
            $this->assertSame("bucket-123", $payload["bucketId"]);

            $upload = $calls[2];
            $this->assertSame("https://upload.example.test/upload", $upload["url"]);
            $this->assertSame("attendance%2Fphoto%20one.webp", $this->headerValue($upload["headers"], "X-Bz-File-Name"));
            $this->assertSame("image/webp", $this->headerValue($upload["headers"], "Content-Type"));
            $this->assertSame(sha1("hello-b2-content"), $this->headerValue($upload["headers"], "X-Bz-Content-Sha1"));
            $this->assertSame("hello-b2-content", $upload["body"]);
        } finally {
            @unlink($path);
        }
    }

    public function testAuthorizeDerivesBucketIdAndNameFromStorageApi(): void
    {
        $calls = [];
        $transport = function (string $method, string $url, array $headers, ?string $body) use (&$calls): array {
            $calls[] = ["url" => $url, "headers" => $headers, "body" => $body];
            if (str_ends_with($url, "/b2_authorize_account")) {
                return $this->jsonResponse(200, $this->authResponse([
                    "apiInfo" => [
                        "storageApi" => [
                            "apiUrl" => "https://api.example.test",
                            "downloadUrl" => "https://download.example.test",
                            "bucketId" => "derived-bucket-id",
                            "bucketName" => "derived-bucket-name",
                            "allowed" => ["capabilities" => [], "buckets" => []],
                        ],
                    ],
                ]));
            }
            if (str_ends_with($url, "/b2_get_upload_url")) {
                return $this->jsonResponse(200, [
                    "uploadUrl" => "https://upload.example.test/upload",
                    "authorizationToken" => "upload-token",
                ]);
            }

            return $this->jsonResponse(200, ["authorizationToken" => "dl-token"]);
        };

        $client = new B2Client($this->config(["bucket_name" => "", "bucket_id" => ""]), $transport);
        $auth = $client->authorize();
        $this->assertSame("derived-bucket-id", $auth["bucket_id"]);
        $this->assertSame("derived-bucket-name", $auth["bucket_name"]);

        $url = $client->createDownloadUrl("attendance/a.webp");
        $this->assertStringContainsString("/file/derived-bucket-name/attendance/a.webp", $url);

        $uploadPayload = json_decode((string) $calls[1]["body"], true);
        $this->assertSame("derived-bucket-id", $uploadPayload["bucketId"]);
    }

    public function testUploadRetriesWithFreshUploadUrlAfterServerError(): void
    {
        $path = sys_get_temp_dir() . "/b2test_" . uniqid("", true) . ".bin";
        file_put_contents($path, "retry-me");

        try {
            $uploadAttempts = 0;
            $uploadUrlCalls = 0;
            $made = $this->makeClient(
                function () use (&$uploadAttempts): array {
                    $uploadAttempts++;
                    if ($uploadAttempts === 1) {
                        return $this->jsonResponse(500, ["code" => "internal_error", "message" => "boom"]);
                    }

                    return $this->jsonResponse(200, [
                        "fileId" => "file-retry",
                        "contentLength" => strlen("retry-me"),
                        "contentSha1" => sha1("retry-me"),
                    ]);
                },
                function (array $request) use (&$uploadUrlCalls): ?array {
                    if (str_ends_with($request["url"], "/b2_get_upload_url")) {
                        $uploadUrlCalls++;

                        return $this->jsonResponse(200, [
                            "uploadUrl" => "https://upload.example.test/upload" . $uploadUrlCalls,
                            "authorizationToken" => "upload-token-" . $uploadUrlCalls,
                        ]);
                    }

                    return null;
                }
            );
            $client = $made["client"];

            $result = $client->uploadFile("attendance/retry.webp", $path, "image/webp");

            $this->assertSame("file-retry", $result["fileId"]);
            $this->assertSame(2, $uploadAttempts);
            $this->assertSame(2, $uploadUrlCalls);
        } finally {
            @unlink($path);
        }
    }

    public function testUploadThrowsAfterThreeFailures(): void
    {
        $path = sys_get_temp_dir() . "/b2test_" . uniqid("", true) . ".bin";
        file_put_contents($path, "always-fail");

        try {
            $uploadAttempts = 0;
            $made = $this->makeClient(function () use (&$uploadAttempts): array {
                $uploadAttempts++;

                return $this->jsonResponse(503, ["code" => "service_unavailable", "message" => "down"]);
            });

            try {
                $made["client"]->uploadFile("attendance/fail.webp", $path, "image/webp");
                $this->fail("Upload seharusnya gagal");
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString("Upload ke B2 gagal", $exception->getMessage());
                $this->assertStringContainsString("down", $exception->getMessage());
            }
            $this->assertSame(3, $uploadAttempts);
        } finally {
            @unlink($path);
        }
    }

    public function testExpiredAccountTokenTriggersReauthorizationOnce(): void
    {
        $path = sys_get_temp_dir() . "/b2test_" . uniqid("", true) . ".bin";
        file_put_contents($path, "reauth");

        try {
            $authorizeCalls = 0;
            $uploadUrlCalls = 0;
            $transport = function (string $method, string $url, array $headers, ?string $body) use (&$authorizeCalls, &$uploadUrlCalls): array {
                if (str_ends_with($url, "/b2_authorize_account")) {
                    $authorizeCalls++;

                    return $this->jsonResponse(200, $this->authResponse(["authorizationToken" => "auth-token-" . $authorizeCalls]));
                }
                if (str_ends_with($url, "/b2_get_upload_url")) {
                    $uploadUrlCalls++;
                    if ($uploadUrlCalls === 1) {
                        return $this->jsonResponse(401, ["code" => "expired_auth_token", "message" => "expired"]);
                    }
                    $this->assertSame("auth-token-2", $this->headerValue($headers, "Authorization"));

                    return $this->jsonResponse(200, [
                        "uploadUrl" => "https://upload.example.test/upload",
                        "authorizationToken" => "upload-token",
                    ]);
                }
                if (str_contains($url, "upload.example.test")) {
                    return $this->jsonResponse(200, [
                        "fileId" => "file-reauth",
                        "contentLength" => strlen("reauth"),
                        "contentSha1" => sha1("reauth"),
                    ]);
                }

                return $this->jsonResponse(404, ["code" => "not_found", "message" => "unexpected"]);
            };

            $client = new B2Client($this->config(), $transport);
            $result = $client->uploadFile("attendance/reauth.webp", $path, "image/webp");

            $this->assertSame("file-reauth", $result["fileId"]);
            $this->assertSame(2, $authorizeCalls);
            $this->assertSame(2, $uploadUrlCalls);
        } finally {
            @unlink($path);
        }
    }

    public function testCreateDownloadUrlEncodesKeySegmentsAndToken(): void
    {
        $calls = [];
        $transport = function (string $method, string $url, array $headers, ?string $body) use (&$calls): array {
            $calls[] = ["url" => $url, "body" => $body];
            if (str_ends_with($url, "/b2_authorize_account")) {
                return $this->jsonResponse(200, $this->authResponse());
            }

            return $this->jsonResponse(200, ["authorizationToken" => "tok+/="]);
        };

        $client = new B2Client($this->config(), $transport);
        $url = $client->createDownloadUrl("attendance/img 1.webp", 300);

        $this->assertSame(
            "https://download.example.test/file/my-bucket/attendance/img%201.webp?Authorization=tok%2B%2F%3D",
            $url
        );
        $payload = json_decode((string) $calls[1]["body"], true);
        $this->assertSame("bucket-123", $payload["bucketId"]);
        $this->assertSame("attendance/img 1.webp", $payload["fileNamePrefix"]);
        $this->assertSame(300, $payload["validDurationInSeconds"]);
    }

    public function testCreateDownloadUrlRejectsPathTraversal(): void
    {
        $client = new B2Client($this->config(), function (): array {
            $this->fail("Transport tidak boleh terpanggil");
        });

        $this->expectException(\InvalidArgumentException::class);
        $client->createDownloadUrl("../secret");
    }

    public function testConnectionChecksCapabilitiesAndCallsNonDestructiveEndpoints(): void
    {
        $made = $this->makeClient(function (): array {
            $this->fail("Tes koneksi tidak boleh mengunggah file");
        });
        $calls = &$made["calls"];

        $result = $made["client"]->testConnection();

        $this->assertSame("bucket-123", $result["bucket_id"]);
        $this->assertSame("my-bucket", $result["bucket_name"]);
        $this->assertContains("writeFiles", $result["capabilities"]);

        $urls = array_column($calls, "url");
        $this->assertContains("https://api.example.test/b2api/v3/b2_get_upload_url", $urls);
        $this->assertContains("https://api.example.test/b2api/v3/b2_list_file_names", $urls);
        $this->assertContains("https://api.example.test/b2api/v3/b2_get_download_authorization", $urls);
    }

    public function testConnectionFailsWhenRequiredCapabilityMissing(): void
    {
        $auth = $this->authResponse();
        $auth["apiInfo"]["storageApi"]["allowed"]["capabilities"] = array_values(array_diff(
            $auth["apiInfo"]["storageApi"]["allowed"]["capabilities"],
            ["shareFiles"]
        ));
        $transport = function (string $method, string $url) use ($auth): array {
            if (str_ends_with($url, "/b2_authorize_account")) {
                return $this->jsonResponse(200, $auth);
            }
            $this->fail("Tidak boleh memanggil endpoint API setelah capability gagal: " . $url);
        };

        $client = new B2Client($this->config(), $transport);

        try {
            $client->testConnection();
            $this->fail("testConnection seharusnya gagal");
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString("shareFiles", $exception->getMessage());
        }
    }

    public function testIsConfiguredAndMissingConfigHelper(): void
    {
        $this->assertTrue(B2Client::isConfigured($this->config()));
        $this->assertFalse(B2Client::isConfigured(["key_id" => "", "application_key" => "", "bucket_name" => ""]));
        $this->assertSame(
            ["B2_KEY_ID", "B2_APPLICATION_KEY", "B2_BUCKET_NAME"],
            b2ConfigMissing([])
        );
    }
}
