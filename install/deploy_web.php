<?php
/**
 * JUSTI NUMBER ONE ERP — one-time web update for shared hosting (no SSH needed).
 *
 * HOW TO USE
 *   1. Upload the update ZIP (ctc_erp_full_*.zip) to the application root.
 *   2. Upload this file (deploy_web.php) and deploy_token.txt to the same root.
 *      deploy_token.txt must contain one long random token on a single line.
 *   3. Open https://your-site/deploy_web.php?token=THE_TOKEN in a browser.
 *   4. The script backs up the current code, extracts the ZIP, copies files
 *      over the app (never touching config/config.php or storage data), runs
 *      the idempotent database upgrades, then deletes the ZIP, the token file
 *      and itself.
 *
 * SECURITY
 *   - Refuses to run without the matching token file.
 *   - Only extracts entries with safe relative paths.
 *   - Never deletes application files or database rows.
 *   - Removes itself and the token file when it finishes.
 */

declare(strict_types=1);

@set_time_limit(0);
@ini_set('memory_limit', '512M');
header('Content-Type: text/plain; charset=utf-8');

$root = __DIR__;
$tokenFile = $root . '/deploy_token.txt';

function out(string $line = ''): void {
    echo $line . "\n";
    @flush();
}

/* ---------- 1. Authorise ---------- */
if (!is_file($tokenFile)) {
    http_response_code(403);
    exit("Deployment is not enabled: deploy_token.txt is missing.\n");
}
$expected = trim((string)file_get_contents($tokenFile));
$given = (string)($_GET['token'] ?? ($argv[1] ?? ''));
if ($expected === '' || !hash_equals($expected, $given)) {
    http_response_code(403);
    exit("Invalid deployment token.\n");
}

/* ---------- 2. Locate the update ZIP ---------- */
$zips = glob($root . '/ctc_erp_full_*.zip') ?: [];
if (!$zips) {
    $zips = glob($root . '/*.zip') ?: [];
}
$zipPath = '';
foreach ($zips as $candidate) {
    if (!is_file($candidate)) {
        continue;
    }
    // Never mistake a code backup for the update package.
    if (preg_match('/^deploy_backup_/i', basename($candidate))) {
        continue;
    }
    $zipPath = $candidate;
}
if ($zipPath === '') {
    exit("Update ZIP not found in {$root}. Upload ctc_erp_full_*.zip first.\n");
}
out('Update ZIP: ' . basename($zipPath) . ' (' . number_format(filesize($zipPath) / 1024, 1) . ' KB)');

/* ---------- 3. Validate and extract ---------- */
$tmp = $root . '/.deploy_tmp_' . bin2hex(random_bytes(5));
if (!mkdir($tmp, 0755, true) && !is_dir($tmp)) {
    exit("Cannot create temporary folder.\n");
}

$zip = new ZipArchive();
if ($zip->open($zipPath) !== true) {
    exit("Cannot open the update ZIP.\n");
}
$dangerous = 0;
for ($i = 0; $i < $zip->numFiles; $i++) {
    $name = (string)$zip->getNameIndex($i);
    $norm = str_replace('\\', '/', $name);
    if ($norm === '' || str_starts_with($norm, '/') || preg_match('#(^|/)\.\.(/|$)#', $norm)) {
        $dangerous++;
    }
}
if ($dangerous > 0) {
    $zip->close();
    exit("Refusing to deploy: the ZIP contains {$dangerous} unsafe path(s).\n");
}
if (!$zip->extractTo($tmp)) {
    $zip->close();
    exit("Could not extract the update ZIP.\n");
}
$extracted = $zip->numFiles;
$zip->close();
out("Extracted {$extracted} entries.");

/* ---------- 4. Back up the current code (best effort) ---------- */
$backupName = 'deploy_backup_' . date('Ymd_His') . '.zip';
$backupPath = $root . '/' . $backupName;
$backupOk = false;
try {
    $bz = new ZipArchive();
    if ($bz->open($backupPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
        $backupTargets = ['app', 'assets', 'database', 'install', 'index.php', '.htaccess', 'manifest.webmanifest'];
        $added = 0;
        foreach ($backupTargets as $rel) {
            $abs = $root . '/' . $rel;
            if (!file_exists($abs)) {
                continue;
            }
            if (is_file($abs)) {
                $bz->addFile($abs, $rel);
                $added++;
                continue;
            }
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($abs, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($it as $item) {
                /** @var SplFileInfo $item */
                if ($item->isDir()) {
                    continue;
                }
                $path = str_replace('\\', '/', $item->getPathname());
                $local = $rel . '/' . ltrim(substr($path, strlen(str_replace('\\', '/', $abs))), '/');
                if ($bz->addFile($item->getPathname(), $local)) {
                    $added++;
                }
            }
        }
        $bz->close();
        $backupOk = $added > 0 && is_file($backupPath);
    }
} catch (Throwable $e) {
    $backupOk = false;
}
out($backupOk
    ? "Code backup: {$backupName} (" . number_format(filesize($backupPath) / 1024, 1) . ' KB)'
    : 'Code backup skipped (live files will be overwritten, database is not touched).');

/* ---------- 5. Copy files over the app ---------- */
$copied = 0;
$skipped = 0;
$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
foreach ($it as $item) {
    /** @var SplFileInfo $item */
    $rel = ltrim(str_replace('\\', '/', substr($item->getPathname(), strlen(str_replace('\\', '/', $tmp)))), '/');
    if ($rel === '') {
        continue;
    }
    // Never replace the live configuration or business data.
    if ($rel === 'config/config.php' || $rel === 'config/config.local.php') {
        $skipped++;
        continue;
    }
    if (str_starts_with($rel, 'storage/') && !in_array(basename($rel), ['.htaccess', '.gitkeep'], true)) {
        $skipped++;
        continue;
    }
    if (preg_match('#(^|/)\.deploy_tmp_#', $rel)) {
        $skipped++;
        continue;
    }
    $target = $root . '/' . $rel;
    if ($item->isDir()) {
        if (!is_dir($target) && !mkdir($target, 0755, true) && !is_dir($target)) {
            out("WARN cannot create folder {$rel}");
        }
        continue;
    }
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true) && !is_dir(dirname($target))) {
        out("WARN cannot create parent of {$rel}");
        $skipped++;
        continue;
    }
    if (!copy($item->getPathname(), $target)) {
        out("WARN cannot write {$rel}");
        $skipped++;
        continue;
    }
    $copied++;
}
out("Copied {$copied} files ({$skipped} protected/skipped).");

/* ---------- 6. Run idempotent database upgrades ---------- */
if (!defined('STDERR')) {
    // The upgrade scripts write diagnostics to STDERR; in web SAPI that
    // constant is not defined, so point it at the response instead of failing.
    define('STDERR', fopen('php://output', 'w'));
}
if (!defined('OPENING_MIGRATION_WEB')) {
    define('OPENING_MIGRATION_WEB', true);
}

$driver = 'mysql';
$configReadable = false;
if (is_file($root . '/config/config.php')) {
    try {
        $probe = require $root . '/config/config.php';
        if (is_array($probe)) {
            $driver = (string)($probe['db']['driver'] ?? 'mysql');
            $configReadable = true;
        }
    } catch (Throwable $e) {
        out('WARN cannot read config/config.php: ' . $e->getMessage());
    }
}

$migrations = [
    'install/upgrade_schema_missing.php' => 'schema upgrade',
    'install/upgrade_opening_balances.php' => 'opening balances upgrade',
];
foreach ($migrations as $rel => $label) {
    $file = $root . '/' . $rel;
    if (!is_file($file)) {
        out("SKIP {$label}: {$rel} not found.");
        continue;
    }
    if (!$configReadable) {
        out("SKIP {$label}: config/config.php is missing or unreadable.");
        continue;
    }
    // upgrade_schema_missing.php exits on a non-MySQL driver; skip it here
    // so the rest of the cleanup still runs.
    if ($rel === 'install/upgrade_schema_missing.php' && $driver !== 'mysql') {
        out("SKIP {$label}: driver is {$driver}, not MySQL/MariaDB.");
        continue;
    }
    out('');
    out("== {$label} ==");
    ob_start();
    try {
        include $file;
    } catch (Throwable $e) {
        echo 'ERROR: ' . $e->getMessage() . "\n";
    }
    $output = (string)ob_get_clean();
    echo rtrim($output) . "\n";
}

/* ---------- 7. Clean up ---------- */
$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);
foreach ($it as $item) {
    /** @var SplFileInfo $item */
    if ($item->isDir()) {
        @rmdir($item->getPathname());
    } else {
        @unlink($item->getPathname());
    }
}
@rmdir($tmp);

$cleanup = [];
$cleanup[] = $zipPath;
$cleanup[] = $tokenFile;
$cleanup[] = __FILE__;
if ($backupOk) {
    // Keep the backup; it is deliberately not deleted.
    out('');
    out("Backup kept: {$backupName}");
}
foreach ($cleanup as $file) {
    if (is_file($file)) {
        @unlink($file);
    }
}
out('');
out('DONE — update applied. Remove any remaining ZIP/token files from the server.');
