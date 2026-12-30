<?php
if (!function_exists('fetchUrlWithCurl')) {
function fetchUrlWithCurl(string $url, string $userAgent = 'KWELIE-Updater/1.0'): string|false
{
    if (!function_exists('curl_init')) {
        $context = stream_context_create(['http' => ['timeout' => 15, 'header' => 'User-Agent: ' . $userAgent]]);
        return @file_get_contents($url, false, $context);
    }
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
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
    if (!defined('LIB_PATH') || !is_file(LIB_PATH . 'pclzip/pclzip.lib.php')) {
        return ['success' => false, 'message' => 'PclZip library not found — cannot create the backup archive.'];
    }
    require_once(LIB_PATH . 'pclzip/pclzip.lib.php');
    $backupFileList = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootPath), RecursiveIteratorIterator::LEAVES_ONLY);
    foreach ($files as $name => $file) {
        if (!$file->isDir()) {
            $filePath = $file->getRealPath();
            $relativePath = substr($filePath, strlen($rootPath) + 1);
            if (strpos($relativePath, 'private/backups') === false && filesize($filePath) > 0) {
                $backupFileList[] = $filePath;
            }
        }
    }
    $backupArchive = new PclZip($backupFile);
    if ($backupArchive->create($backupFileList, PCLZIP_OPT_REMOVE_PATH, $rootPath) == 0) {
        return ['success' => false, 'message' => 'Backup failed: ' . $backupArchive->errorInfo(true)];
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
    if (!defined('LIB_PATH') || !is_file(LIB_PATH . 'pclzip/pclzip.lib.php')) {
        @unlink($tmpFile);
        return false;
    }
    require_once(LIB_PATH . 'pclzip/pclzip.lib.php');
    $archive = new PclZip($tmpFile);
    $result = $archive->extract(PCLZIP_OPT_PATH, $destDir);
    @unlink($tmpFile);
    return $result > 0;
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

function github_module_repo(string $moduleDir, array $manifest): ?string
{
    foreach (['github', 'repository', 'repo'] as $key) {
        if (!empty($manifest[$key]) && is_string($manifest[$key])) {
            $value = $manifest[$key];
            if (preg_match('#github\.com[/:]([\w.-]+/[\w.-]+)#', $value, $m)) {
                return $m[1];
            }
            if (preg_match('#^[\w.-]+/[\w.-]+$#', $value)) {
                return $value;
            }
        }
    }
    $org = defined('KWELIE_GITHUB_ORG') ? KWELIE_GITHUB_ORG : 'Kwelie-com';
    return $org . '/' . $moduleDir;
}

function github_latest_release(string $repo): ?array
{
    $json = fetchUrlWithCurl('https://api.github.com/repos/' . $repo . '/releases/latest');
    if ($json === false || $json === '') {
        return null;
    }
    $release = json_decode($json, true);
    if (!is_array($release) || empty($release['tag_name'])) {
        return null;
    }
    return $release;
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
        if (!$localManifest || !isset($localManifest['version'])) {
            continue;
        }

        $localVersion = $localManifest['version'];
        $updated = false;

        // 1) Declared update manifest (e.g. kwelie.com) when present.
        if (!empty($localManifest['update'])) {
            $updateUrl = rtrim($localManifest['update'], '/') . '/module.json';
            $remoteManifestJson = fetchUrlWithCurl($updateUrl);
            if ($remoteManifestJson !== false) {
                $remoteManifest = json_decode($remoteManifestJson, true);
                if (is_array($remoteManifest) && isset($remoteManifest['version'])
                    && version_compare($remoteManifest['version'], $localVersion, '>')) {
                    $pageUrl = rtrim($localManifest['update'], '/');
                    if (isset($remoteManifest['page_url'])) {
                        $pageUrl .= '/' . ltrim($remoteManifest['page_url'], '/');
                    }

                    $availableUpdates[] = [
                        'path' => $moduleDir,
                        'name' => $remoteManifest['name'] ?? $localManifest['name'],
                        'current_version' => $localVersion,
                        'new_version' => $remoteManifest['version'],
                        'summary' => $remoteManifest['summary'] ?? 'No summary available.',
                        'page_url' => $pageUrl,
                        'notes' => (string)($remoteManifest['notes'] ?? ''),
                        'download_url' => $remoteManifest['download_url'] ?? null,
                        'digest' => $remoteManifest['sha256'] ?? null
                    ];
                    $updated = true;
                }
            }
        }
        if ($updated) {
            continue;
        }

        // 2) Fallback: the module's GitHub release (open-source / self-hosted).
        $repo = github_module_repo($moduleDir, $localManifest);
        if ($repo !== null) {
            $release = github_latest_release($repo);
            if ($release !== null && !empty($release['tag_name'])) {
                $remoteVersion = ltrim((string)$release['tag_name'], 'vV');
                if (version_compare($remoteVersion, $localVersion, '>')) {
                    $downloadUrl = null;
                    $digest = null;
                    foreach (($release['assets'] ?? []) as $asset) {
                        $aname = (string)($asset['name'] ?? '');
                        if (strtolower(pathinfo($aname, PATHINFO_EXTENSION)) === 'dmod') {
                            $downloadUrl = 'https://raw.githubusercontent.com/' . $repo . '/' . $release['tag_name'] . '/' . $aname;
                            break;
                        }
                    }
                    $availableUpdates[] = [
                        'path' => $moduleDir,
                        'name' => $localManifest['name'] ?? $moduleDir,
                        'current_version' => $localVersion,
                        'new_version' => $remoteVersion,
                        'summary' => 'New release on GitHub: ' . ($release['name'] ?? $release['tag_name']),
                        'page_url' => $release['html_url'] ?? ('https://github.com/' . $repo),
                        'notes' => (string)($release['body'] ?? ''),
                        'download_url' => $downloadUrl,
                        'digest' => $digest
                    ];
                }
            }
        }
    }

    return $availableUpdates;
}

function module_rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if ($items === false) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            module_rrmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

function module_update_install(string $modulePath, string $downloadUrl, string $expectedVersion, ?string $digest = null): array
{
    if (!defined('MODULES_PATH')) {
        return ['ok' => false, 'message' => 'MODULES_PATH not defined.'];
    }
    $modulesDir = rtrim(MODULES_PATH, '/') . '/';
    $finalPath = $modulesDir . $modulePath;
    if (!is_dir($finalPath)) {
        return ['ok' => false, 'message' => "Module '$modulePath' is not installed."];
    }

    $localManifestPath = $finalPath . '/module.json';
    $localVersion = '0.0.0';
    if (is_file($localManifestPath)) {
        $lm = json_decode((string)file_get_contents($localManifestPath), true);
        if (is_array($lm) && isset($lm['version'])) {
            $localVersion = (string)$lm['version'];
        }
    }
    if (version_compare($expectedVersion, $localVersion, '<=')) {
        return ['ok' => false, 'message' => "Version $expectedVersion is not newer than the installed $localVersion."];
    }

    $tmpDir = sys_get_temp_dir() . '/kwelie_modupd_' . bin2hex(random_bytes(6));
    if (!mkdir($tmpDir, 0777, true)) {
        return ['ok' => false, 'message' => 'Could not create a temporary folder.'];
    }

    $body = fetchUrlWithCurl($downloadUrl);
    if ($body === false || $body === '') {
        module_rrmdir($tmpDir);
        return ['ok' => false, 'message' => 'Could not download the module archive.'];
    }
    $zipPath = $tmpDir . '/module.dmod';
    file_put_contents($zipPath, $body);

    if ($digest !== null && $digest !== '') {
        $expected = $digest;
        if (stripos($expected, 'sha256:') === 0) {
            $expected = substr($expected, 7);
        }
        if (strtolower(hash_file('sha256', $zipPath)) !== strtolower($expected)) {
            module_rrmdir($tmpDir);
            return ['ok' => false, 'message' => 'Checksum mismatch — the download was not installed.'];
        }
    }

    if (!defined('LIB_PATH') || !is_file(LIB_PATH . 'pclzip/pclzip.lib.php')) {
        module_rrmdir($tmpDir);
        return ['ok' => false, 'message' => 'PclZip library not found.'];
    }
    require_once(LIB_PATH . 'pclzip/pclzip.lib.php');
    $archive = new PclZip($zipPath);
    $archiveList = $archive->listContent();
    if (!is_array($archiveList)) {
        module_rrmdir($tmpDir);
        return ['ok' => false, 'message' => 'Could not read the module archive.'];
    }
    $unsafeEntry = false;
    foreach ($archiveList as $entry) {
        $zname = str_replace('\\', '/', (string)($entry['stored_filename'] ?? ($entry['filename'] ?? '')));
        if ($zname === '') {
            continue;
        }
        if ($zname[0] === '/' || preg_match('#^[a-zA-Z]:#', $zname)) {
            $unsafeEntry = true;
            break;
        }
        foreach (explode('/', $zname) as $seg) {
            if ($seg === '..') {
                $unsafeEntry = true;
                break 2;
            }
        }
    }
    if ($unsafeEntry) {
        module_rrmdir($tmpDir);
        return ['ok' => false, 'message' => 'Archive contains an unsafe path. Installation aborted.'];
    }
    $extractDir = $tmpDir . '/extract';
    if (!mkdir($extractDir, 0777, true)) {
        module_rrmdir($tmpDir);
        return ['ok' => false, 'message' => 'Could not create the extraction folder.'];
    }
    $result = $archive->extract(PCLZIP_OPT_PATH, $extractDir);
    if ($result == 0) {
        module_rrmdir($tmpDir);
        return ['ok' => false, 'message' => 'Extraction failed: ' . $archive->errorInfo(true)];
    }

    $manifestRoot = null;
    if (is_file($extractDir . '/module.json')) {
        $manifestRoot = $extractDir;
    } else {
        $subs = array_values(array_filter(scandir($extractDir) ?: [], static fn($d) => $d !== '.' && $d !== '..'));
        if (count($subs) === 1 && is_dir($extractDir . '/' . $subs[0]) && is_file($extractDir . '/' . $subs[0] . '/module.json')) {
            $manifestRoot = $extractDir . '/' . $subs[0];
        }
    }
    if ($manifestRoot === null) {
        module_rrmdir($tmpDir);
        return ['ok' => false, 'message' => 'module.json not found in the archive.'];
    }
    $newManifest = json_decode((string)file_get_contents($manifestRoot . '/module.json'), true);
    $newVersion = (is_array($newManifest) && isset($newManifest['version'])) ? (string)$newManifest['version'] : '';
    if ($newVersion === '' || version_compare($newVersion, $expectedVersion, '!=')) {
        module_rrmdir($tmpDir);
        return ['ok' => false, 'message' => 'Archive version does not match the detected version.'];
    }

    $backupBase = (defined('DATA_PATH') ? DATA_PATH : PRIVATE_PATH . '/data/') . 'module_backups/';
    if (!is_dir($backupBase)) {
        @mkdir($backupBase, 0777, true);
    }
    $backupPath = $backupBase . $modulePath . '_' . date('Ymd_His');
    if (!rename($finalPath, $backupPath)) {
        module_rrmdir($tmpDir);
        return ['ok' => false, 'message' => 'Could not back up the current module.'];
    }

    if (!is_dir($finalPath) && !mkdir($finalPath, 0775, true)) {
        rename($backupPath, $finalPath);
        module_rrmdir($tmpDir);
        return ['ok' => false, 'message' => 'Could not recreate the module folder.'];
    }
    try {
        copyDirRecursive($manifestRoot, $finalPath);
    } catch (Throwable $e) {
        module_rrmdir($finalPath);
        rename($backupPath, $finalPath);
        module_rrmdir($tmpDir);
        return ['ok' => false, 'message' => 'Copy failed — previous version restored.'];
    }
    module_rrmdir($tmpDir);

    return ['ok' => true, 'message' => "Module '$modulePath' updated to $newVersion.", 'backup' => $backupPath];
}
