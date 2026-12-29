<?php
if (!function_exists('fetchUrlWithCurl')) {
function fetchUrlWithCurl(string $url): string|false
{
    if (!function_exists('curl_init')) {
        $context = stream_context_create(['http' => ['timeout' => 15]]);
        return @file_get_contents($url, false, $context);
    }
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    $result = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($httpCode >= 400) {
        return false;
    }
    return $result;
}
}

require_once CORE_PATH . 'system_settings.php';
require_once CORE_PATH . 'saas_policy.php';

function kweliePhpCliBinary(): string {
    if (PHP_SAPI === 'cli') {
        return PHP_BINARY;
    }
    $candidates = [];
    $base = basename(PHP_BINARY);
    if (preg_match('/^php(-fpm)?(\d[\d.]*)?$/i', $base, $m)) {
        $ver = isset($m[2]) ? $m[2] : '';
        $candidates[] = '/usr/bin/php' . $ver;
        $candidates[] = '/usr/sbin/php' . $ver;
        $candidates[] = '/usr/local/bin/php' . $ver;
    }
    $candidates[] = '/usr/bin/php';
    $candidates[] = '/usr/sbin/php';
    $candidates[] = '/usr/local/bin/php';
    foreach ($candidates as $c) {
        if (is_file($c) && is_executable($c)) {
            return $c;
        }
    }
    return 'php';
}

function updater_bases(PDO $pdo): array {
    if (function_exists('saasPolicy')) {
        $p = saasPolicy();
        if (!empty($p['active']) && !empty($p['updates']['server_url'])) {
            $stable = rtrim((string)$p['updates']['server_url'], '/');
            return ['stable' => $stable, 'dev' => $stable . '/dev'];
        }
    }
    return ['stable' => UPDATE_SERVER_URL, 'dev' => UPDATE_SERVER_URL . '/dev'];
}

function updater_channel(PDO $pdo): string {
    if (function_exists('saasPolicy')) {
        $p = saasPolicy();
        if (!empty($p['active']) && isset($p['updates'])) {
            return (($p['updates']['channel'] ?? 'stable') === 'dev') ? 'dev' : 'stable';
        }
    }
    return setting_get($pdo, 'update_channel', 'stable') === 'dev' ? 'dev' : 'stable';
}

function updater_channel_base(PDO $pdo): string {
    $bases = updater_bases($pdo);
    return updater_channel($pdo) === 'dev' ? $bases['dev'] : $bases['stable'];
}

function updater_fetch_manifest(string $base): array {
    $manifestJson = fetchUrlWithCurl($base . '/manifest.json');
    $signature = fetchUrlWithCurl($base . '/manifest.json.sig');
    if ($manifestJson === false || $signature === false) {
        return ['ok' => false, 'error' => 'Could not connect to the update server.'];
    }
    $publicKey = openssl_get_publickey(UPDATE_SIGNING_PUBLIC_KEY);
    if (!$publicKey) {
        return ['ok' => false, 'error' => 'Could not process internal public key.'];
    }
    $isVerified = openssl_verify($manifestJson, $signature, $publicKey, OPENSSL_ALGO_SHA256);
    if ($isVerified !== 1) {
        return ['ok' => false, 'error' => 'Update manifest signature is invalid. Update server may be compromised.'];
    }
    $manifestData = json_decode($manifestJson, true);
    if ($manifestData === null) {
        return ['ok' => false, 'error' => 'Could not parse update manifest.'];
    }
    return ['ok' => true, 'manifest' => $manifestData];
}

function checkForUpdates(PDO $pdo): array
{
    $localVersionFile = PRIVATE_PATH . '/data/version.txt';
    $localVersion = (is_file($localVersionFile) ? trim((string)file_get_contents($localVersionFile)) : '0.0.0');
    $base = updater_channel_base($pdo);
    $res = updater_fetch_manifest($base);
    if (!$res['ok'] && updater_channel($pdo) === 'dev') {
        $res = updater_fetch_manifest(updater_bases($pdo)['stable']);
        if ($res['ok']) {
            $res['note'] = 'dev channel unavailable — used stable';
        }
    }
    if (!$res['ok']) {
        return ['update_available' => false, 'error' => $res['error']];
    }
    $manifestData = $res['manifest'];
    $latestVersion = $manifestData['latest_version'] ?? '0.0.0';
    $out = ['update_available' => false];
    if (version_compare($latestVersion, $localVersion, '>')) {
        $out = [
            'update_available' => true,
            'latest_version' => $latestVersion,
            'notes' => $manifestData['notes'] ?? 'No release notes available.',
            'github_release_url' => $manifestData['github_release_url'] ?? null,
        ];
    }
    if (isset($res['note'])) {
        $out['note'] = $res['note'];
    }
    return $out;
}

function performUpdate(PDO $pdo): array
{
    if (update_mode() === 'agent') {
        return performUpdateViaAgent();
    }
    return performUpdateInPlace($pdo);
}

function update_mode(): string
{
    return 'inplace';
}

function performUpdateViaAgent(): array
{
    $updateScript = getenv('KWELIE_AGENT_UPDATE_SCRIPT') ?: '/opt/kwelie-agent/update.sh';
    if (!is_file($updateScript)) {
        return ['success' => false, 'message' => 'Update script not found at ' . $updateScript . '. Contact your KWELIE administrator.'];
    }
    $cmd = 'sudo -n ' . escapeshellarg($updateScript) . ' 2>&1';
    exec($cmd, $out, $rc);
    $out = implode("\n", $out);
    $json = json_decode($out, true);
    if ($rc !== 0 || !is_array($json) || empty($json['ok'])) {
        return ['success' => false, 'message' => 'Update failed: ' . (trim($out) !== '' ? trim($out) : "exit $rc")];
    }
    if (!empty($json['up_to_date'])) {
        return ['success' => true, 'message' => 'Already up to date (version ' . ($json['version'] ?? '?') . ').'];
    }
    return ['success' => true, 'message' => 'Successfully updated from ' . ($json['from_version'] ?? '?') . ' to ' . ($json['to_version'] ?? '?') . '.'];
}

function performUpdateInPlace(PDO $pdo): array
{
    if (!is_writable(PRIVATE_PATH) || !is_writable(PUBLIC_PATH)) {
        return ['success' => false, 'message' => 'Error: Insufficient file permissions. The web server needs to be able to write to the /private and /public directories.'];
    }
    $rootPath = realpath(PRIVATE_PATH . '/..');
    $backupDir = PRIVATE_PATH . '/backups/';
    if (!is_dir($backupDir)) {
        mkdir($backupDir, 0775, true);
    }
    $backupFile = $backupDir . 'backup-before-update-' . date('Y-m-d-His') . '.zip';
    try {
        $zip = new ZipArchive();
        if ($zip->open($backupFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
            throw new Exception("Cannot create backup archive at: $backupFile");
        }
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootPath), RecursiveIteratorIterator::LEAVES_ONLY);
        foreach ($files as $name => $file) {
            if (!$file->isDir()) {
                $filePath = $file->getRealPath();
                $relativePath = substr($filePath, strlen($rootPath) + 1);
                if (strpos($relativePath, 'private/backups') === false) {
                    $zip->addFile($filePath, $relativePath);
                }
            }
        }
        $zip->close();
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Backup failed: ' . $e->getMessage()];
    }
    $updateInfo = checkForUpdates($pdo);
    if (!$updateInfo['update_available']) {
        return ['success' => false, 'message' => 'No update available or manifest is invalid. Aborting.'];
    }
    $base = updater_channel_base($pdo);
    $manifestJson = fetchUrlWithCurl($base . '/manifest.json');
    $manifestData = json_decode($manifestJson, true);
    if (!is_array($manifestData) || empty($manifestData['latest_version']) || empty($manifestData['file']) || empty($manifestData['hash'])) {
        return ['success' => false, 'message' => 'Update manifest is malformed. Aborting.'];
    }
    $latestVersion = $manifestData['latest_version'];
    $zipBytes = fetchUrlWithCurl($base . '/' . $manifestData['file']);
    if ($zipBytes === false) {
        return ['success' => false, 'message' => 'Could not download the update package ' . $manifestData['file'] . '.'];
    }
    if (hash('sha256', $zipBytes) !== $manifestData['hash']) {
        return ['success' => false, 'message' => 'Update package hash mismatch. The package is corrupt or has been tampered with.'];
    }
    $tempUpdateDir = $backupDir . 'temp_update_' . $latestVersion . '/';
    if (!is_dir($tempUpdateDir)) {
        mkdir($tempUpdateDir, 0775, true);
    }
    if (!kwelieZipExtractBytes($zipBytes, $tempUpdateDir, $backupDir)) {
        return ['success' => false, 'message' => 'Failed to open or extract the update package.'];
    }
    try {
        copyDirRecursive($tempUpdateDir, $rootPath, ['/private/data/']);
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'File replacement failed: ' . $e->getMessage() . '. Please restore from the backup located at: ' . $backupFile];
    }
    removeDirRecursive($tempUpdateDir);
    file_put_contents(PRIVATE_PATH . '/data/version.txt', $latestVersion);
    return ['success' => true, 'message' => "Successfully updated to version {$latestVersion}."];
}

function kwelieZipExtractBytes(string $zipBytes, string $destDir, string $tmpDir): bool
{
    $tmpFile = $tmpDir . 'update_pkg_' . getmypid() . '_' . bin2hex(random_bytes(4)) . '.zip';
    if (file_put_contents($tmpFile, $zipBytes) === false) {
        return false;
    }
    $zip = new ZipArchive();
    if ($zip->open($tmpFile) !== true) {
        @unlink($tmpFile);
        return false;
    }
    $ok = $zip->extractTo($destDir);
    $zip->close();
    @unlink($tmpFile);
    return $ok;
}

function copyDirRecursive(string $src, string $dst, array $skip = []): void
{
    $src = rtrim($src, '/');
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $file) {
        $rel = substr($file->getPathname(), strlen($src));
        foreach ($skip as $prefix) {
            if (strpos($rel, $prefix) === 0) continue 2;
        }
        $target = $dst . $rel;
        $dir = dirname($target);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        copy($file->getPathname(), $target);
    }
}

function removeDirRecursive(string $dir): void
{
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($dir);
}

function updater_maybe_auto_apply(PDO $pdo, array $updateInfo): ?string {
    if (setting_get($pdo, 'auto_apply_updates', '0') !== '1') {
        return null;
    }
    if (updater_channel($pdo) !== 'stable') {
        return null;
    }
    if (empty($updateInfo['update_available'])) {
        return null;
    }
    $statusGlob = sys_get_temp_dir() . '/donnotec_update_status_*.json';
    foreach (glob($statusGlob) ?: [] as $oldStatusFile) {
        if (!is_file($oldStatusFile)) {
            continue;
        }
        $old = json_decode((string)file_get_contents($oldStatusFile), true);
        $oldStarted = $old['started'] ?? 0;
        $oldState = $old['state'] ?? '';
        if ($oldState === 'running' && $oldStarted > time() - 600) {
            return null;
        }
    }
    $token = bin2hex(random_bytes(8));
    $statusFile = sys_get_temp_dir() . '/donnotec_update_status_' . $token . '.json';
    if (file_put_contents($statusFile, json_encode(['state' => 'running', 'started' => time()]), LOCK_EX) === false) {
        return null;
    }
    $workerPath = getenv('DONNOTEC_UPDATE_WORKER') ?: realpath(__DIR__ . '/../../tools/update_worker.php');
    if (!$workerPath || !is_file($workerPath)) {
        @unlink($statusFile);
        return null;
    }
    $logFile = sys_get_temp_dir() . '/donnotec_update_worker_' . $token . '.log';
    $cmd = 'nohup ' . escapeshellarg(kweliePhpCliBinary()) . ' ' . escapeshellarg($workerPath)
         . ' ' . escapeshellarg($token) . ' > ' . escapeshellarg($logFile) . ' 2>&1 &';
    exec($cmd);
    return $token;
}

function checkForModuleUpdates(PDO $pdo): array
{
    $availableUpdates = [];
    $modulesDir = MODULES_PATH;

    if (!is_dir($modulesDir)) {
        return [];
    }

    $moduleDirs = array_filter(scandir($modulesDir), function ($item) use ($modulesDir) {
        return is_dir($modulesDir . '/' . $item) && !in_array($item, ['.', '..']);
    });

    foreach ($moduleDirs as $moduleDir) {
        $localManifestPath = $modulesDir . $moduleDir . '/module.json';
        if (!file_exists($localManifestPath)) {
            continue;
        }

        $localManifest = json_decode(file_get_contents($localManifestPath), true);
        if (!$localManifest || !isset($localManifest['update']) || !isset($localManifest['version'])) {
            continue;
        }

        $localVersion = $localManifest['version'];
        $updateUrl = rtrim($localManifest['update'], '/') . '/module.json';

        $remoteManifestJson = fetchUrlWithCurl($updateUrl);
        if ($remoteManifestJson === false) {
            continue;
        }

        $remoteManifest = json_decode($remoteManifestJson, true);
        if (!$remoteManifest || !isset($remoteManifest['version'])) {
            continue;
        }

        $remoteVersion = $remoteManifest['version'];

        if (version_compare($remoteVersion, $localVersion, '>')) {
            $pageUrl = rtrim($localManifest['update'], '/');
            if (isset($remoteManifest['page_url'])) {
                $pageUrl .= '/' . ltrim($remoteManifest['page_url'], '/');
            }

            $availableUpdates[] = [
                'name' => $remoteManifest['name'] ?? $localManifest['name'],
                'current_version' => $localVersion,
                'new_version' => $remoteVersion,
                'summary' => $remoteManifest['summary'] ?? 'No summary available.',
                'page_url' => $pageUrl
            ];
        }
    }

    return $availableUpdates;
}
