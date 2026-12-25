<?php

declare(strict_types=1);

/**
 * Build arsip deploy shared hosting (InfinityFree / Hostinger).
 *
 * - Menyalin whitelist file ke staging (tanpa tests, .github, log, backup, uploads dev).
 * - `composer install --no-dev --optimize-autoloader` di staging.
 * - Strip UTF-8 BOM dari semua file teks (BOM merusak parsing Apache/PHP di hosting).
 * - Zip dengan entri DI ROOT (tanpa folder pembungkus, forward slash).
 * - Self-verify: root-level, .htaccess bebas BOM & valid, tanpa .env, folder runtime
 *   kosong/.gitkeep saja, APP_VERSION sesuai, spec OpenAPI ikut. Gagal -> exit non-zero.
 *
 * Cara pakai:
 *   php scripts/build-deploy.php [--version=x.y.z] [--out=<path-zip>]
 */

if (PHP_SAPI !== "cli") {
    fwrite(STDERR, "Hanya bisa dijalankan via CLI.\n");
    exit(1);
}

if (!extension_loaded("zip")) {
    fwrite(STDERR, "Ekstensi PHP ext-zip tidak tersedia.\n");
    exit(1);
}

$projectRoot = dirname(__DIR__);
$options = getopt("", ["version::", "out::", "help"]);

if (isset($options["help"])) {
    echo "Pakai: php scripts/build-deploy.php [--version=x.y.z] [--out=<path-zip>]\n";
    exit(0);
}

$version = $options["version"] ?? null;
if ($version === null || $version === false || $version === "") {
    $appConfig = file_get_contents($projectRoot . "/config/app.php");
    if ($appConfig === false || !preg_match('/const\s+APP_VERSION\s*=\s*"([^"]+)"/', $appConfig, $match)) {
        fwrite(STDERR, "Gagal membaca APP_VERSION dari config/app.php.\n");
        exit(1);
    }
    $version = $match[1];
}

$outPath = $options["out"] ?? null;
if ($outPath === null || $outPath === false || $outPath === "") {
    $profile = getenv("USERPROFILE") ?: (getenv("HOME") ?: sys_get_temp_dir());
    $outPath = rtrim($profile, "/\\") . DIRECTORY_SEPARATOR . "Desktop"
        . DIRECTORY_SEPARATOR . "absensi-online-v{$version}-deploy.zip";
}

$stage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "absensi-online-deploy-{$version}";

// Direktori & file yang ikut di-pack (whitelist).
$copyDirs = ["app", "config", "docs", "public", "scripts", "storage"];
$copyRootFiles = [
    ".env.example",
    ".gitignore",
    ".htaccess",
    "composer.json",
    "composer.lock",
    "PANDUAN-DEPLOY-HOSTING.md",
    "absensi-openapi.json",
];

// Pola yang TIDAK ikut di-pack (relatif, forward slash).
$excludePatterns = [
    "#(^|/)\.git(/|$)#",
    "#(^|/)tests(/|$)#",
    "#(^|/)\.github(/|$)#",
    "#(^|/)\.idea(/|$)#",
    "#(^|/)\.opencode(/|$)#",
    "#(^|/)node_modules(/|$)#",
    "#(^|/)vendor(/|$)#",
    "#(^|/)\.env$#",
    "#\.phpunit\.result\.cache$#",
    "#phpunit\.xml$#",
    "#redocly\.yaml$#",
    "#tailwind\.config\.js$#",
    "#(^|/)AGENTS\.md$#",
    "#(^|/)CHANGELOG\.md$#",
    "#(^|/)README\.md$#",
    "#(^|/)scripts/sample_#",
    "#(^|/)scripts/build-deploy\.php$#",
    "#\.log$#",
    "#(^|/)storage/backups/.+#",
    "#(^|/)public/uploads/.+#",
    "#(^|/)app/Logs/.+#",
];

// Ekstensi file teks yang di-scan & di-strip BOM-nya.
$textExtensions = [
    "php", "htaccess", "env", "css", "js", "md", "txt", "json", "lock",
    "html", "ini", "sql", "xml", "phtml", "yaml", "yml", "puml", "map",
];

function logLine(string $message): void
{
    echo $message . PHP_EOL;
}

function removeDir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
        if ($item->isDir() && !$item->isLink()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($dir);
}

function isExcluded(string $relative): bool
{
    global $excludePatterns;
    foreach ($excludePatterns as $pattern) {
        if (preg_match($pattern, $relative) === 1) {
            return true;
        }
    }
    return false;
}

function copyTree(string $source, string $target, string $prefix): void
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iterator as $item) {
        /** @var SplFileInfo $item */
        $relative = $prefix . "/" . $iterator->getSubPathName();
        $relative = str_replace("\\", "/", $relative);
        if (isExcluded($relative)) {
            continue;
        }
        $destination = $target . "/" . $iterator->getSubPathName();
        if ($item->isDir()) {
            if (!is_dir($destination)) {
                mkdir($destination, 0777, true);
            }
        } else {
            $parent = dirname($destination);
            if (!is_dir($parent)) {
                mkdir($parent, 0777, true);
            }
            copy($item->getPathname(), $destination);
        }
    }
}

function isTextFile(string $path): bool
{
    global $textExtensions;
    $base = basename($path);
    if ($base === ".htaccess" || $base === ".env.example") {
        return true;
    }
    $extension = strtolower(pathinfo($base, PATHINFO_EXTENSION));
    return in_array($extension, $textExtensions, true);
}

function stripBomTree(string $dir): int
{
    $stripped = 0;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $item) {
        /** @var SplFileInfo $item */
        if (!$item->isFile() || !isTextFile($item->getPathname())) {
            continue;
        }
        $content = file_get_contents($item->getPathname());
        if ($content !== false && str_starts_with($content, "\xEF\xBB\xBF")) {
            file_put_contents($item->getPathname(), substr($content, 3));
            $stripped++;
        }
    }
    return $stripped;
}

function countBomTree(string $dir): int
{
    $found = 0;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $item) {
        /** @var SplFileInfo $item */
        if (!$item->isFile() || !isTextFile($item->getPathname())) {
            continue;
        }
        $handle = fopen($item->getPathname(), "rb");
        if ($handle === false) {
            continue;
        }
        $head = fread($handle, 3);
        fclose($handle);
        if ($head === "\xEF\xBB\xBF") {
            $found++;
        }
    }
    return $found;
}

function resetRuntimeDir(string $path, bool $keepGitkeep): void
{
    removeDir($path);
    mkdir($path, 0777, true);
    if ($keepGitkeep) {
        file_put_contents($path . "/.gitkeep", "");
    }
}

// ---------- 1. Staging ----------
logLine("[1/6] Menyiapkan staging: {$stage}");
removeDir($stage);
mkdir($stage, 0777, true);
register_shutdown_function(static function () use ($stage): void {
    removeDir($stage);
});

foreach ($copyDirs as $dir) {
    copyTree($projectRoot . "/" . $dir, $stage . "/" . $dir, $dir);
}
foreach ($copyRootFiles as $file) {
    $source = $projectRoot . "/" . $file;
    if (!is_file($source)) {
        fwrite(STDERR, "File wajib hilang: {$file}\n");
        exit(1);
    }
    copy($source, $stage . "/" . $file);
}

// Folder runtime harus ada & bersih (isinya data operasional hosting, bukan data dev).
resetRuntimeDir($stage . "/storage/backups", false);
resetRuntimeDir($stage . "/public/uploads", true);
resetRuntimeDir($stage . "/app/Logs", true);

// ---------- 2. Composer prod-only ----------
logLine("[2/6] composer install --no-dev di staging...");
$composerCommand = "composer install --no-dev --optimize-autoloader --no-interaction --no-progress --working-dir="
    . escapeshellarg($stage) . " 2>&1";
exec($composerCommand, $composerOutput, $composerExit);
echo implode(PHP_EOL, $composerOutput) . PHP_EOL;
if ($composerExit !== 0 || !is_file($stage . "/vendor/autoload.php")) {
    fwrite(STDERR, "composer install di staging GAGAL.\n");
    exit(1);
}
if (is_dir($stage . "/vendor/phpunit") || is_file($stage . "/vendor/bin/phpunit")) {
    fwrite(STDERR, "Vendor staging masih berisi phpunit (dev tidak ke-strip).\n");
    exit(1);
}

// ---------- 3. Strip BOM ----------
logLine("[3/6] Strip UTF-8 BOM file teks...");
$stripped = stripBomTree($stage);
logLine("      File di-strip BOM: {$stripped}");
$remaining = countBomTree($stage);
if ($remaining !== 0) {
    fwrite(STDERR, "Masih ada {$remaining} file ber-BOM di staging.\n");
    exit(1);
}

// ---------- 4. Zip root-level ----------
logLine("[4/6] Membuat zip: {$outPath}");
$outDir = dirname($outPath);
if (!is_dir($outDir)) {
    mkdir($outDir, 0777, true);
}
if (is_file($outPath)) {
    unlink($outPath);
}
$zip = new ZipArchive();
if ($zip->open($outPath, ZipArchive::CREATE) !== true) {
    fwrite(STDERR, "Gagal membuat zip: {$outPath}\n");
    exit(1);
}
$fileCount = 0;
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
foreach ($iterator as $item) {
    /** @var SplFileInfo $item */
    $entry = str_replace("\\", "/", $iterator->getSubPathName());
    if ($entry === "" || $entry === "." || $entry === "..") {
        continue;
    }
    if ($item->isDir()) {
        $zip->addEmptyDir($entry);
    } else {
        $zip->addFile($item->getPathname(), $entry);
        $fileCount++;
    }
}
$zip->close();

// ---------- 5. Verifikasi dari dalam zip ----------
logLine("[5/6] Verifikasi zip...");
$zip = new ZipArchive();
if ($zip->open($outPath) !== true) {
    fwrite(STDERR, "Gagal membuka zip hasil build.\n");
    exit(1);
}

$fail = static function (string $message): void {
    fwrite(STDERR, "VERIFY GAGAL: {$message}\n");
    exit(1);
};

$topLevels = [];
$forbiddenDirs = ["tests", ".github", ".idea", ".git", ".opencode"];
for ($i = 0; $i < $zip->numFiles; $i++) {
    $name = $zip->getNameIndex($i);
    if ($name === false) {
        continue;
    }
    if (str_contains($name, "\\") || str_starts_with($name, "./") || str_starts_with($name, "/")) {
        $fail("entri tidak root-level/forward-slash: {$name}");
    }
    if (str_contains($name, "../")) {
        $fail("entri path traversal: {$name}");
    }
    $top = explode("/", rtrim($name, "/"))[0];
    $topLevels[$top] = true;

    if (in_array($top, $forbiddenDirs, true)) {
        $fail("folder dev ikut ter-pack: {$name}");
    }
    if (!str_contains($name, "/") && in_array($name, [
        ".env", "AGENTS.md", "CHANGELOG.md", "README.md", "phpunit.xml",
        "redocly.yaml", "tailwind.config.js", ".phpunit.result.cache",
    ], true)) {
        $fail("file terlarang ikut ter-pack: {$name}");
    }
    if ($name === "vendor/bin/phpunit" || $name === "vendor/phpunit/phpunit") {
        $fail("file terlarang ikut ter-pack: {$name}");
    }
    if (str_starts_with($name, "scripts/sample_") || $name === "scripts/build-deploy.php") {
        $fail("script dev ikut ter-pack: {$name}");
    }
    if (preg_match('#\.log$#', $name) === 1) {
        $fail("file log ikut ter-pack: {$name}");
    }
    if (str_starts_with($name, "public/uploads/")
        && $name !== "public/uploads/"
        && $name !== "public/uploads/.gitkeep"
    ) {
        $fail("file uploads dev ikut ter-pack: {$name}");
    }
    if (str_starts_with($name, "app/Logs/")
        && $name !== "app/Logs/"
        && $name !== "app/Logs/.gitkeep"
    ) {
        $fail("file log ikut ter-pack: {$name}");
    }
    if (str_starts_with($name, "storage/backups/") && $name !== "storage/backups/") {
        $fail("file backup ikut ter-pack: {$name}");
    }
}

$expectedTop = [
    "app", "config", "docs", "public", "scripts", "storage", "vendor",
    ".env.example", ".gitignore", ".htaccess", "composer.json",
    "composer.lock", "PANDUAN-DEPLOY-HOSTING.md", "absensi-openapi.json",
];
foreach ($expectedTop as $expected) {
    if (!isset($topLevels[$expected])) {
        $fail("top-level hilang: {$expected}");
    }
}
foreach (array_keys($topLevels) as $actual) {
    if (!in_array($actual, $expectedTop, true)) {
        $fail("top-level tak dikenal (wrapper?): {$actual}");
    }
}

// .htaccess root & public bebas BOM — cek byte langsung dari dalam zip.
foreach ([".htaccess", "public/.htaccess"] as $htaccess) {
    $content = $zip->getFromName($htaccess);
    if ($content === false) {
        $fail("tidak ada {$htaccess} di zip");
    }
    if (str_starts_with($content, "\xEF\xBB\xBF")) {
        $fail("{$htaccess} ber-BOM di dalam zip");
    }
}
$rootHtaccess = $zip->getFromName(".htaccess");
if ($rootHtaccess === false || preg_match('/^\s*;/m', $rootHtaccess) === 1) {
    $fail(".htaccess root berisi baris komentar tidak valid (;)");
}

$appConfig = $zip->getFromName("config/app.php");
if ($appConfig === false || !str_contains($appConfig, 'APP_VERSION = "' . $version . '"')) {
    $fail("APP_VERSION di zip bukan {$version}");
}
foreach ([
    "vendor/autoload.php",
    "public/index.php",
    "public/router.php",
    "scripts/seed.php",
    "absensi-openapi.json",
    "PANDUAN-DEPLOY-HOSTING.md",
    "public/docs/index.html",
] as $requiredFile) {
    if ($zip->getFromName($requiredFile) === false) {
        $fail("file wajib hilang di zip: {$requiredFile}");
    }
}
$spec = $zip->getFromName("absensi-openapi.json");
if ($spec !== false) {
    $decoded = json_decode($spec, true);
    if (!is_array($decoded) || !isset($decoded["openapi"], $decoded["paths"])) {
        $fail("absensi-openapi.json tidak valid");
    }
}
$zip->close();

// ---------- 6. Verifikasi folder runtime staging ----------
logLine("[6/6] Verifikasi folder runtime...");
$checkDir = static function (string $dir, array $allowed) use ($fail): void {
    if (!is_dir($dir)) {
        $fail("folder runtime hilang di staging: {$dir}");
    }
    $files = [];
    foreach (new DirectoryIterator($dir) as $item) {
        if ($item->isDot()) {
            continue;
        }
        $files[] = $item->getFilename();
    }
    sort($files);
    $want = $allowed;
    sort($want);
    if ($files !== $want) {
        $fail("isi {$dir} tak sesuai (dapat: " . implode(",", $files) . ")");
    }
};
$checkDir($stage . "/public/uploads", [".gitkeep"]);
$checkDir($stage . "/app/Logs", [".gitkeep"]);
$checkDir($stage . "/storage/backups", []);

// Bersihkan staging, pertahankan zip.
removeDir($stage);

$zipSize = filesize($outPath);
logLine("OK: {$fileCount} file, " . number_format((int) $zipSize) . " byte -> {$outPath}");
logLine("BOM di-strip: {$stripped} file; sisa BOM: 0.");
