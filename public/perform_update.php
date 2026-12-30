<?php
define('DEFINE_CONSTANTS_ONLY', true);
require_once('components/auth.php');
session_start();
if (!isset($_SESSION['roles']) || !in_array('admin', $_SESSION['roles'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access Denied.']);
    exit;
}
require_once(__DIR__ . '/components/config.php');
require_once(REAL_CONFIG_PATH);
require_once(CORE_PATH . 'updater.php');
require_once(CORE_PATH . 'csrf.php');

require_once(CORE_PATH . 'saas_policy.php');
if (!saasFeature('update_manager')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Updates are managed by your KWELIE administrator.']);
    exit;
}

$action = $_GET['action'] ?? '';

$pdo = new PDO('sqlite:' . DB_FILE);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if ($action === 'check_fragment') {
    header('Content-Type: text/html; charset=utf-8');
    $coreInfo = checkForUpdates($pdo);
    $_SESSION['update_info']['core_update'] = $coreInfo;
    if (isset($coreInfo['error'])) {
        echo '<span style="color: red;">Error: ' . htmlspecialchars($coreInfo['error']) . '</span>';
    } elseif (!empty($coreInfo['update_available'])) {
        echo '<span style="color: green;">A core system update is available! Version: ' . htmlspecialchars($coreInfo['latest_version'] ?? '?') . '</span>';
    } else {
        echo '<span>Your application is up to date.</span>';
    }
    exit;
}

if ($action === 'progress_fragment') {
    header('Content-Type: text/html; charset=utf-8');
    $token      = $_GET['token'] ?? '';
    $statusFile = sys_get_temp_dir() . '/donnotec_update_status_' . $token . '.json';
    $status     = is_file($statusFile) ? json_decode((string) file_get_contents($statusFile), true) : null;
    $terminal   = false;
    $html       = '';
    if ($status === null) {
        $html = '<div>Starting update…</div>';
    } else {
        $state   = $status['state']   ?? '';
        $message = $status['message'] ?? '';
        $started = $status['started']  ?? time();
        if ($state === 'running' && $started > time() - 600) {
            $html = '<div>Update in progress… (elapsed ' . (int) (time() - $started) . 's)</div>';
        } elseif ($state === 'running') {
            $terminal = true;
            $html = '<div>Update may have crashed — check the worker log. Last status: running.</div>';
        } elseif ($state === 'done') {
            $terminal = true;
            $html = '<div>Update complete: ' . htmlspecialchars($message) . ' Please refresh the page.</div>';
        } else {
            $terminal = true;
            $html = '<div>Update failed: ' . htmlspecialchars($message) . '</div>';
        }
    }
    if ($terminal) {
        header('HX-Trigger: updateFinished');
    }
    echo $html;
    exit;
}

header('Content-Type: application/json');

if ($action === 'check') {
    $coreUpdateInfo = checkForUpdates($pdo);
    $moduleUpdateInfo = checkForModuleUpdates($pdo);

    $response = [
        'core_update' => $coreUpdateInfo,
        'module_updates' => $moduleUpdateInfo,
        'checked_at' => time()
    ];

    $_SESSION['update_info'] = $response;
    echo json_encode($response);
    exit;
}

if ($action === 'install') {
    csrf_ajax_require();


    $statusGlob = sys_get_temp_dir() . '/donnotec_update_status_*.json';
    foreach (glob($statusGlob) ?: [] as $oldStatusFile) {
        $old       = is_file($oldStatusFile) ? json_decode((string) file_get_contents($oldStatusFile), true) : null;
        $oldStarted = $old['started'] ?? 0;
        $oldState   = $old['state']   ?? '';
        if ($oldState === 'running' && $oldStarted > time() - 600) {
            echo json_encode(['started' => false, 'message' => 'An update is already in progress.']);
            exit;
        }
        if ($oldStarted < time() - 3600) {
            @unlink($oldStatusFile);
            $oldToken = substr(basename($oldStatusFile, '.json'), strlen('donnotec_update_status_'));
            @unlink(sys_get_temp_dir() . '/donnotec_update_worker_' . $oldToken . '.log');
        }
    }

    $token      = bin2hex(random_bytes(8));
    $statusFile = sys_get_temp_dir() . '/donnotec_update_status_' . $token . '.json';
    if (file_put_contents($statusFile, json_encode(['state' => 'running', 'started' => time()]), LOCK_EX) === false) {
        echo json_encode(['started' => false, 'message' => 'Cannot write update status to temp dir.']);
        exit;
    }

    $workerPath = getenv('DONNOTEC_UPDATE_WORKER') ?: realpath(__DIR__ . '/../tools/update_worker.php');
    if (!$workerPath || !is_file($workerPath)) {
        http_response_code(500);
        echo json_encode(['started' => false, 'message' => 'Update worker not found.']);
        exit;
    }
    $logFile = sys_get_temp_dir() . '/donnotec_update_worker_' . $token . '.log';
    $cmd = 'nohup ' . escapeshellarg(kweliePhpCliBinary()) . ' ' . escapeshellarg($workerPath)
         . ' ' . escapeshellarg($token) . ' > ' . escapeshellarg($logFile) . ' 2>&1 &';
    exec($cmd);

    echo json_encode(['started' => true, 'token' => $token]);
    exit;
}

if ($action === 'install_module') {
    csrf_ajax_require();
    $modulePath  = (string)($_POST['module_path'] ?? '');
    if ($modulePath === '' || $modulePath === '.' || $modulePath === '..' || basename($modulePath) !== $modulePath) {
        echo json_encode(['ok' => false, 'message' => 'Invalid module.']);
        exit;
    }
    $rows = checkForModuleUpdates($pdo);
    $row = null;
    foreach ($rows as $r) {
        if (($r['path'] ?? '') === $modulePath) {
            $row = $r;
            break;
        }
    }
    if ($row === null) {
        echo json_encode(['ok' => false, 'message' => 'No detected update for this module.']);
        exit;
    }
    $downloadUrl = (string)($row['download_url'] ?? '');
    $newVersion  = (string)($row['new_version'] ?? '');
    $digest      = $row['digest'] ?? null;
    if ($downloadUrl === '' || !preg_match('#^https://#i', $downloadUrl)) {
        echo json_encode(['ok' => false, 'message' => 'No download URL for this update.']);
        exit;
    }
    if ($newVersion === '') {
        echo json_encode(['ok' => false, 'message' => 'Missing target version.']);
        exit;
    }
    echo json_encode(module_update_install($modulePath, $downloadUrl, $newVersion, is_string($digest) ? $digest : null));
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action specified.']);
exit;
