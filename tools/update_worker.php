<?php

$base = dirname(__DIR__);
$publicDir = is_dir($base . '/SOURCE/public') ? $base . '/SOURCE/public' : $base . '/public';
require_once $publicDir . '/components/config.php';
require_once REAL_CONFIG_PATH;
define('DEFINE_CONSTANTS_ONLY', true);
require_once $publicDir . '/components/auth.php';
require_once CORE_PATH . 'updater.php';

$token  = $argv[1] ?? '';
$dryRun = in_array('--dry-run', array_slice($argv, 2), true);

$statusFile  = sys_get_temp_dir() . '/donnotec_update_status_' . $token . '.json';
$writeStatus = function (string $state, string $message = '') use ($statusFile): void {
    $prev    = is_file($statusFile) ? json_decode((string) file_get_contents($statusFile), true) : [];
    $payload = ['state' => $state, 'message' => $message, 'started' => $prev['started'] ?? time()];
    if (in_array($state, ['done', 'failed'], true)) {
        $payload['finished'] = time();
    }
    file_put_contents($statusFile, json_encode($payload), LOCK_EX);
};

$writeStatus('running');

if ($dryRun) {
    $writeStatus('done', 'dry-run ok');
    exit;
}

$pdo = new PDO('sqlite:' . DB_FILE);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

try {
    $result = performUpdate($pdo);
    $writeStatus($result['success'] ? 'done' : 'failed', $result['message']);
} catch (Throwable $e) {
    $writeStatus('failed', $e->getMessage());
}