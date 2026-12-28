<?php

declare(strict_types=1);

namespace Programmerkeren\AbsensiOnline\Service;

use InvalidArgumentException;
use RuntimeException;

class B2Client
{
    private const REQUIRED_CAPABILITIES = ["writeFiles", "listFiles", "shareFiles"];

    /** @var array{key_id:string,application_key:string,bucket_name:string,bucket_id:string,auth_base_url:string} */
    private array $config;

    /** @var callable(string,string,array<int,string>,?string):array{status:int,headers:array<string,string>,body:string} */
    private $transport;

    /** @var array{api_url:string,download_url:string,token:string,bucket_id:string,bucket_name:string,capabilities:string[]}|null */
    private ?array $auth = null;

    /** @var array{upload_url:string,token:string}|null */
    private ?array $uploadTarget = null;

    public function __construct(array $config, ?callable $transport = null, ?string $authBaseUrl = null)
    {
        $configuredAuthUrl = trim((string) ($config["auth_base_url"] ?? ""));
        $authUrl = trim((string) ($authBaseUrl ?? ""));
        if ($authUrl === "") {
            $authUrl = $configuredAuthUrl !== "" ? $configuredAuthUrl : "https://api.backblazeb2.com";
        }

        $this->config = [
            "key_id" => trim((string) ($config["key_id"] ?? "")),
            "application_key" => trim((string) ($config["application_key"] ?? "")),
            "bucket_name" => trim((string) ($config["bucket_name"] ?? "")),
            "bucket_id" => trim((string) ($config["bucket_id"] ?? "")),
            "auth_base_url" => rtrim($authUrl, "/"),
        ];
        $this->transport = $transport ?? self::curlTransport(...);
    }

    public static function isConfigured(array $config): bool
    {
        return b2ConfigMissing($config) === [];
    }

    /**
     * @return array{api_url:string,download_url:string,token:string,bucket_id:string,bucket_name:string,capabilities:string[]}
     */
    public function authorize(bool $force = false): array
    {
        if ($this->auth !== null && !$force) {
            return $this->auth;
        }

        if ($this->config["key_id"] === "" || $this->config["application_key"] === "") {
            throw new RuntimeException("Kredensial B2 belum lengkap: isi B2_KEY_ID dan B2_APPLICATION_KEY di .env");
        }

        $response = $this->http("POST", $this->config["auth_base_url"] . "/b2api/v3/b2_authorize_account", [
            "Authorization: Basic " . base64_encode($this->config["key_id"] . ":" . $this->config["application_key"]),
            "Content-Type: application/json",
            "Expect:",
        ], "{}");
        $data = self::decodeJson($response["body"]);
        if ($response["status"] !== 200) {
            throw new RuntimeException("Otorisasi B2 gagal: " . self::errorMessage($data, $response["status"]));
        }

        $storage = $data["apiInfo"]["storageApi"] ?? $data["apiInfo"]["storage_api"] ?? [];
        if (!is_array($storage)) {
            $storage = [];
        }
        $apiUrl = rtrim((string) ($storage["apiUrl"] ?? $data["apiUrl"] ?? ""), "/");
        $downloadUrl = rtrim((string) ($storage["downloadUrl"] ?? $data["downloadUrl"] ?? ""), "/");
        $token = (string) ($data["authorizationToken"] ?? $data["authorization_token"] ?? "");

        $bucketId = $this->config["bucket_id"];
        if ($bucketId === "") {
            $bucketId = trim((string) ($storage["bucketId"] ?? $data["bucketId"] ?? ""));
        }
        $buckets = $storage["allowed"]["buckets"] ?? $data["allowed"]["buckets"] ?? [];
        if ($bucketId === "" && is_array($buckets) && isset($buckets[0]["id"])) {
            $bucketId = trim((string) $buckets[0]["id"]);
        }

        $bucketName = $this->config["bucket_name"];
        if ($bucketName === "") {
            $bucketName = trim((string) ($storage["bucketName"] ?? $data["bucketName"] ?? ""));
        }
        if ($bucketName === "" && is_array($buckets) && isset($buckets[0]["name"])) {
            $bucketName = trim((string) $buckets[0]["name"]);
        }

        if ($apiUrl === "" || $downloadUrl === "" || $token === "") {
            throw new RuntimeException("Respons otorisasi B2 tidak valid");
        }
        if ($bucketId === "") {
            throw new RuntimeException("Bucket ID B2 tidak ditemukan: isi B2_BUCKET_ID di .env atau batasi Application Key ke satu bucket");
        }
        if ($bucketName === "") {
            throw new RuntimeException("Nama bucket B2 tidak ditemukan: isi B2_BUCKET_NAME di .env");
        }

        $capabilities = $storage["allowed"]["capabilities"] ?? $data["allowed"]["capabilities"] ?? $storage["capabilities"] ?? [];
        $this->auth = [
            "api_url" => $apiUrl,
            "download_url" => $downloadUrl,
            "token" => $token,
            "bucket_id" => $bucketId,
            "bucket_name" => $bucketName,
            "capabilities" => is_array($capabilities) ? array_values(array_map("strval", $capabilities)) : [],
        ];

        return $this->auth;
    }

    /**
     * @return array{fileId:string,fileName?:string,contentLength?:int,contentSha1?:string,auth_token?:string}
     */
    public function uploadFile(string $key, string $localPath, string $mime): array
    {
        $key = ltrim($key, "/");
        if ($key === "" || str_contains($key, "..") || str_ends_with($key, "/")) {
            throw new InvalidArgumentException("Object key B2 tidak valid");
        }

        $content = @file_get_contents($localPath);
        if ($content === false) {
            throw new RuntimeException("Gagal membaca file untuk diunggah ke B2: " . basename($localPath));
        }

        $sha1 = sha1($content);
        $length = strlen($content);
        $lastError = "Upload ke B2 gagal";

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $target = $this->getUploadUrl();
            $headers = [
                "Authorization: " . $target["token"],
                "X-Bz-File-Name: " . rawurlencode($key),
                "Content-Type: " . $mime,
                "X-Bz-Content-Sha1: " . $sha1,
                "Expect:",
            ];

            try {
                $response = $this->http("POST", $target["upload_url"], $headers, $content);
            } catch (RuntimeException $exception) {
                $this->uploadTarget = null;
                $lastError = "Upload ke B2 gagal: " . $exception->getMessage();
                continue;
            }

            $data = self::decodeJson($response["body"]);
            if ($response["status"] === 200) {
                $fileId = (string) ($data["fileId"] ?? "");
                if ($fileId === "") {
                    $this->uploadTarget = null;
                    $lastError = "Respons upload B2 tidak memuat fileId";
                    continue;
                }
                if (isset($data["contentLength"]) && (int) $data["contentLength"] !== $length) {
                    $this->uploadTarget = null;
                    $lastError = "Ukuran file di B2 tidak cocok";
                    continue;
                }
                $remoteSha1 = strtolower((string) ($data["contentSha1"] ?? ""));
                if ($remoteSha1 !== "" && $remoteSha1 !== "none" && $remoteSha1 !== $sha1) {
                    $this->uploadTarget = null;
                    $lastError = "Checksum SHA-1 di B2 tidak cocok";
                    continue;
                }

                return [
                    "fileId" => $fileId,
                    "fileName" => (string) ($data["fileName"] ?? $key),
                    "contentLength" => (int) ($data["contentLength"] ?? $length),
                    "contentSha1" => (string) ($data["contentSha1"] ?? $sha1),
                ];
            }

            $this->uploadTarget = null;

            if ($response["status"] === 401) {
                if ($attempt < 3) {
                    $code = strtolower((string) ($data["code"] ?? ""));
                    if (in_array($code, ["expired_auth_token", "bad_auth_token"], true)) {
                        $this->auth = null;
                    }
                    continue;
                }
                $lastError = "Upload ke B2 gagal: " . self::errorMessage($data, $response["status"]);
            } elseif ($response["status"] >= 500) {
                $lastError = "Upload ke B2 gagal: " . self::errorMessage($data, $response["status"]);
                continue;
            } else {
                throw new RuntimeException("Upload ke B2 gagal: " . self::errorMessage($data, $response["status"]));
            }
        }

        throw new RuntimeException($lastError);
    }

    public function createDownloadUrl(string $key, int $ttlSeconds = 300): string
    {
        $key = ltrim($key, "/");
        if ($key === "" || str_contains($key, "..") || str_ends_with($key, "/")) {
            throw new InvalidArgumentException("Object key B2 tidak valid");
        }

        $ttl = max(1, min($ttlSeconds, 604800));
        $auth = $this->authorize();
        $data = $this->apiPost("b2_get_download_authorization", [
            "bucketId" => $auth["bucket_id"],
            "fileNamePrefix" => $key,
            "validDurationInSeconds" => $ttl,
        ]);
        $token = (string) ($data["authorizationToken"] ?? "");
        if ($token === "") {
            throw new RuntimeException("Respons otorisasi unduh B2 tidak valid");
        }

        $current = $this->auth ?? $auth;
        $encodedKey = implode("/", array_map("rawurlencode", explode("/", $key)));

        return rtrim($current["download_url"], "/")
            . "/file/" . rawurlencode($current["bucket_name"])
            . "/" . $encodedKey
            . "?Authorization=" . rawurlencode($token);
    }

    /**
     * Tes non-destruktif: otorisasi + cek capability + list + upload URL + download authorization.
     *
     * @return array{bucket_id:string,bucket_name:string,capabilities:string[]}
     */
    public function testConnection(): array
    {
        $auth = $this->authorize(true);

        if ($auth["capabilities"] !== []) {
            $missing = array_values(array_diff(self::REQUIRED_CAPABILITIES, $auth["capabilities"]));
            if ($missing !== []) {
                throw new RuntimeException(
                    "Application Key B2 tidak memiliki capability yang dibutuhkan: " . implode(", ", $missing)
                );
            }
        }

        $this->apiPost("b2_list_file_names", [
            "bucketId" => $auth["bucket_id"],
            "maxFileCount" => 1,
        ]);

        $this->uploadTarget = null;
        $this->getUploadUrl();

        $this->apiPost("b2_get_download_authorization", [
            "bucketId" => $auth["bucket_id"],
            "fileNamePrefix" => "connection-test.txt",
            "validDurationInSeconds" => 60,
        ]);

        return [
            "bucket_id" => $auth["bucket_id"],
            "bucket_name" => $auth["bucket_name"],
            "capabilities" => $auth["capabilities"],
        ];
    }

    /** @return array{upload_url:string,token:string} */
    private function getUploadUrl(): array
    {
        if ($this->uploadTarget !== null) {
            return $this->uploadTarget;
        }

        $auth = $this->authorize();
        $data = $this->apiPost("b2_get_upload_url", ["bucketId" => $auth["bucket_id"]]);
        $uploadUrl = (string) ($data["uploadUrl"] ?? "");
        $token = (string) ($data["authorizationToken"] ?? "");
        if ($uploadUrl === "" || $token === "") {
            throw new RuntimeException("Respons upload URL B2 tidak valid");
        }

        $this->uploadTarget = ["upload_url" => $uploadUrl, "token" => $token];

        return $this->uploadTarget;
    }

    private function apiPost(string $call, array $payload): array
    {
        $auth = $this->authorize();

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $response = $this->http("POST", $auth["api_url"] . "/b2api/v3/" . $call, [
                "Authorization: " . $auth["token"],
                "Content-Type: application/json",
                "Expect:",
            ], json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $data = self::decodeJson($response["body"]);

            if ($response["status"] === 401 && $attempt === 0) {
                $code = strtolower((string) ($data["code"] ?? ""));
                if (in_array($code, ["expired_auth_token", "bad_auth_token"], true)) {
                    $this->auth = null;
                    $this->uploadTarget = null;
                    $auth = $this->authorize();
                    continue;
                }
            }

            if ($response["status"] < 200 || $response["status"] >= 300) {
                throw new RuntimeException("Permintaan B2 " . $call . " gagal: " . self::errorMessage($data, $response["status"]));
            }

            return $data;
        }

        throw new RuntimeException("Permintaan B2 " . $call . " gagal setelah otorisasi ulang");
    }

    /**
     * @param array<int,string> $headers
     * @return array{status:int,headers:array<string,string>,body:string}
     */
    private function http(string $method, string $url, array $headers, ?string $body): array
    {
        return ($this->transport)($method, $url, $headers, $body);
    }

    /**
     * @return array{status:int,headers:array<string,string>,body:string}
     */
    private static function curlTransport(string $method, string $url, array $headers, ?string $body): array
    {
        if (!function_exists("curl_init")) {
            throw new RuntimeException("Ekstensi PHP cURL belum aktif");
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException("Gagal menginisialisasi cURL");
        }

        $responseHeaders = [];
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $length = strlen($line);
                $trimmed = trim($line);
                if ($trimmed === "") {
                    return $length;
                }
                if (str_starts_with($trimmed, "HTTP/")) {
                    $responseHeaders = [];

                    return $length;
                }
                $parts = explode(":", $trimmed, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return $length;
            },
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $options);

        $rawBody = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($rawBody === false || $errno !== 0) {
            throw new RuntimeException("Koneksi ke Backblaze B2 gagal: " . ($error !== "" ? $error : "cURL error " . $errno));
        }

        return [
            "status" => $status,
            "headers" => $responseHeaders,
            "body" => (string) $rawBody,
        ];
    }

    private static function decodeJson(string $body): array
    {
        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }

    private static function errorMessage(array $data, int $status): string
    {
        $message = trim((string) ($data["message"] ?? $data["description"] ?? ""));
        $code = trim((string) ($data["code"] ?? ""));
        if ($message !== "") {
            return $code !== "" ? $message . " (" . $code . ")" : $message;
        }

        return "HTTP " . $status;
    }
}
