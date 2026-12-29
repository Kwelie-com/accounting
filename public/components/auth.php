<?php

if (!defined('UPDATE_SIGNING_PUBLIC_KEY')) {
    define('UPDATE_SIGNING_PUBLIC_KEY', '-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEArisqCHjRfd/ND14VozWG
yvA56a27dInwSi7SKIljX3JM/zSfKBm08OKeQgKAyHv/ufYdQJBQa4H4w0Jn7GbB
d38mLERnd1Gda3B9z8coWH33IuidQVW5TZbZx7QBcP/+yEKd3UO45dM83bYRmURf
r6OqyHd6evchfv2DUUoKcv24W5IUMYJ7bWMttgRdpOBTJ3BwuphM/gWhJ8WM6e5O
RSxGhmiWhw5OLEmwEcSiOC62ApnhdCUwKPLORzKWJpaHmd4ELL9kW7dt2c8UPhJ6
8y9PjkFHnPDbCyYM6A+vkxBFi5biRmCyJFWvdruVY8OkqCVRlfRh/6HelxqI2qZs
kQIDAQAB
-----END PUBLIC KEY-----');
}
if (!defined('UPDATE_SERVER_URL')) {
    define('UPDATE_SERVER_URL', 'https://kwelie.com/updates');
}

if (defined('DEFINE_CONSTANTS_ONLY')) {
    return;
}

if (ob_get_level() === 0) {
    ob_start(null, 0);
}

function get_config_path() {
    $sub_config = __DIR__ . '/config.php';
    if (!file_exists($sub_config)) {
        die('Critical Error: The application path configuration file is missing at public/components/config.php');
    }
    require_once $sub_config;
    if (!defined('REAL_CONFIG_PATH') || !file_exists(REAL_CONFIG_PATH)) {
        die('Critical Error: REAL_CONFIG_PATH is not defined or the file does not exist. Please check public/components/config.php');
    }
    return REAL_CONFIG_PATH;
}

require_once(get_config_path());

$currentPage = basename($_SERVER['PHP_SELF']);

if (!file_exists(DB_FILE)) {
    if ($currentPage !== 'install.php') {
        header('Location: install.php');
        exit;
    }
    return;
}

require_once CORE_PATH . 'saas_policy.php';

ini_set('session.use_strict_mode', '1');
ini_set('session.gc_maxlifetime', defined('SESSION_LIFETIME') ? (int)SESSION_LIFETIME : 3600);

$secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => $secureCookie,
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function isSessionExpired(?int $lifetime = null): bool {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }
    if (!isset($_SESSION['last_activity'])) {
        return false;
    }
    if ($lifetime === null) {
        $lifetime = defined('SESSION_LIFETIME') ? (int)SESSION_LIFETIME : 3600;
    }
    return ((time() - (int)$_SESSION['last_activity']) > $lifetime);
}

function isAjaxRequest(): bool {
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') return true;
    if (isset($_SERVER['HTTP_HX_REQUEST'])) return true;
    if (($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '') === 'cors') return true;
    return false;
}

function ajaxUnauthorized(): void {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    while (ob_get_level() > 0) { ob_end_clean(); }
    echo json_encode(['unauthorized' => true, 'login_url' => 'login.php']);
    exit;
}

if (isset($_SESSION['username']) && isSessionExpired()) {
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
        session_destroy();
    }
    if (isAjaxRequest()) { ajaxUnauthorized(); }
    header('Location: login.php');
    exit;
}
if (isset($_SESSION['username'])) {
    $_SESSION['last_activity'] = time();
}

require_once CORE_PATH . 'csrf.php';
csrf_token();

require_once CORE_PATH . 'htmx.php';

try {
    global $pdo;
    if (!isset($pdo) || !$pdo instanceof PDO) {
        $pdo = new PDO('sqlite:' . DB_FILE);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }
    $pdo->exec('PRAGMA busy_timeout = 5000;');
} catch (PDOException $e) {
    if (function_exists('logError') && isset($pdo)) {
        logError($pdo, 'Auth DB Connection Error: ' . $e->getMessage());
    } else {
        error_log('Auth DB Connection Error: ' . $e->getMessage());
    }
    die("A critical database error occurred. Please contact support.");
}

require_once CORE_PATH . 'utilities.php';
ensureUnallocatedJournalBucket($pdo);

require_once(CORE_PATH . 'hooks.php');
require_once(CORE_PATH . 'services.php');

try {
    $stmt = $pdo->query("SELECT path FROM modules WHERE is_active = 1");
    $activeModules = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $hookService = new HookService($activeModules);
    AppServices::set('hooks', $hookService);

    if (!function_exists('do_action')) {
        function do_action(string $hookName, array $context = []) {
            $hookService = AppServices::get('hooks');
            return $hookService ? $hookService->dispatch($hookName, $context) : null;
        }
    }
} catch (PDOException $e) {
    if (!function_exists('do_action')) {
        function do_action(string $hookName, array $context = []) {
            return null;
        }
    }
}

if (!function_exists('regenerate_session')) {
    function regenerate_session(): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }
}

$publicPages = ['login.php', 'register.php', 'install.php'];

if (!isset($_SESSION['username']) && !in_array($currentPage, $publicPages)) {
    if (isAjaxRequest()) { ajaxUnauthorized(); }
    header('Location: login.php');
    exit;
}

$saasReadPostPages = [
    'trialbalance.php', 'incomestatement.php', 'balancesheet.php',
    'cashflowstatement.php', 'cashflowforecast.php', 'budgetvsactual.php',
    'vatreport.php', 'supplier_bulk_statements.php', 'client_bulk_statements.php',
];
if (saasReadOnly()
    && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    && !in_array($currentPage, $publicPages, true)
    && !in_array($currentPage, $saasReadPostPages, true)) {
    $roMsg = 'Your trial has expired. This workspace is read-only until you upgrade.';
    if (is_htmx_request()) {
        http_response_code(403);
        while (ob_get_level() > 0) { ob_end_clean(); }
        echo '<div class="alert"><p>' . htmlspecialchars($roMsg, ENT_QUOTES) . '</p></div>';
        exit;
    }
    if (isAjaxRequest()) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        while (ob_get_level() > 0) { ob_end_clean(); }
        echo json_encode(['readonly' => true, 'message' => $roMsg]);
        exit;
    }
    $_SESSION['error_message'] = $roMsg;
    header('Location: index.php');
    exit;
}

function checkRole($requiredRoles = []) {
    if (!isset($_SESSION['username'])) { header('Location: login.php'); exit; }
    $userRoles = $_SESSION['roles'] ?? [];
    if (in_array('admin', $userRoles)) { return true; }
    if (!empty($requiredRoles)) {
        foreach ($requiredRoles as $role) {
            if (in_array($role, $userRoles)) { return true; }
        }
        $_SESSION['error_message'] = 'Access denied. You do not have permission to view this page.';
        return false;
    }
    return true;
}

function hasRole($role) {
    if (!isset($_SESSION['username'])) { return false; }
    $userRoles = $_SESSION['roles'] ?? [];
    if (in_array('admin', $userRoles)) { return true; }
    return in_array($role, $userRoles);
}