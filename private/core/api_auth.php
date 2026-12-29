<?php

$apiPrevEr = error_reporting(error_reporting() & ~E_WARNING & ~E_NOTICE);
require_once __DIR__ . '/../../public/components/config.php';
require_once REAL_CONFIG_PATH;
error_reporting($apiPrevEr);

require_once CORE_PATH . 'error_handling.php';
require_once CORE_PATH . 'audit_logs.php';
require_once CORE_PATH . 'users.php';
require_once CORE_PATH . 'hooks.php';
require_once CORE_PATH . 'services.php';
require_once CORE_PATH . 'system_settings.php';
require_once CORE_PATH . 'api_json_schema.php';
require_once CORE_PATH . 'saas_policy.php';

function api_connect(): PDO {
    $pdo = new PDO('sqlite:' . DB_FILE);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}
if (!isset($pdo) || !($pdo instanceof PDO)) {
    $pdo = api_connect();
}

function api_ensure_schema(PDO $pdo): void {
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS api_keys (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            key_prefix TEXT NOT NULL,
            key_hash TEXT NOT NULL UNIQUE,
            user_id INTEGER NOT NULL,
            scopes TEXT,
            is_active INTEGER DEFAULT 1,
            is_deleted INTEGER DEFAULT 0,
            rate_limit_per_min INTEGER DEFAULT 60,
            last_used_at DATETIME,
            expires_at DATETIME,
            revoked_at DATETIME,
            created_by INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES users(id)
        );");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_api_keys_prefix ON api_keys(key_prefix);");
        $pdo->exec("CREATE TABLE IF NOT EXISTS webhooks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            url TEXT NOT NULL,
            event_types TEXT,
            secret TEXT,
            is_active INTEGER DEFAULT 1,
            is_deleted INTEGER DEFAULT 0,
            created_by INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (created_by) REFERENCES users(id)
        );");
        $pdo->exec("CREATE TABLE IF NOT EXISTS webhook_deliveries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            webhook_id INTEGER NOT NULL,
            event_type TEXT,
            payload TEXT,
            response_code INTEGER,
            response_body TEXT,
            attempt INTEGER DEFAULT 0,
            status TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (webhook_id) REFERENCES webhooks(id) ON DELETE CASCADE
        );");
        $pdo->exec("CREATE TABLE IF NOT EXISTS api_key_usage (
            api_key_id INTEGER NOT NULL,
            bucket_minute TEXT NOT NULL,
            count INTEGER DEFAULT 0,
            PRIMARY KEY (api_key_id, bucket_minute),
            FOREIGN KEY (api_key_id) REFERENCES api_keys(id) ON DELETE CASCADE
        );");
        $pdo->exec("INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES ('api_enabled', '0');");
    } catch (Throwable $e) {
    }
}
api_ensure_schema($pdo);


function api_send(int $status, array $body): void {
    $GLOBALS['api_response_code'] = $status;
    $GLOBALS['api_response_body'] = $body;
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
}

function api_truncate(string $s, int $max = 255): string {
    return strlen($s) <= $max ? $s : substr($s, 0, $max);
}

function api_client_ip(): string {
    try {
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        }
        return $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    } catch (Throwable $e) {
        return '0.0.0.0';
    }
}

function api_has_scope(array $scopes, string $scope): bool {
    return in_array('admin', $scopes, true) || in_array($scope, $scopes, true);
}
function api_has_any_scope(array $scopes, array $need): bool {
    if (in_array('admin', $scopes, true)) {
        return true;
    }
    foreach ($need as $s) {
        if (in_array($s, $scopes, true)) {
            return true;
        }
    }
    return false;
}

function api_has_role(string $role): bool {
    $roles = $_SESSION['roles'] ?? [];
    return in_array('admin', $roles, true) || in_array($role, $roles, true);
}
function api_has_any_role(array $need): bool {
    $roles = $_SESSION['roles'] ?? [];
    if (in_array('admin', $roles, true)) {
        return true;
    }
    foreach ($need as $r) {
        if (in_array($r, $roles, true)) {
            return true;
        }
    }
    return false;
}

if (!function_exists('hasRole')) {
    function hasRole(string $role): bool {
        return api_has_role($role);
    }
}
if (!function_exists('checkRole')) {
    function checkRole($roles): bool {
        $list = is_array($roles) ? $roles : [$roles];
        return api_has_any_role($list);
    }
}

if (!function_exists('do_action')) {
    function do_action(string $hookName, array $context = []) {
        $hs = AppServices::get('hooks');
        return $hs ? $hs->dispatch($hookName, $context) : null;
    }
}

try {
    if (!AppServices::get('hooks')) {
        $stmt = $pdo->query("SELECT path FROM modules WHERE is_active = 1");
        $activeModules = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
        AppServices::set('hooks', new HookService($activeModules ?: []));
    }
} catch (Throwable $e) {
    if (!function_exists('do_action')) {
        function do_action(string $hookName, array $context = []) { return null; }
    }
}

function api_resolve_token(PDO $pdo): array {
    $auth = '';
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $auth = $_SERVER['HTTP_AUTHORIZATION'];
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $auth = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    } else {
        $env = getenv('HTTP_AUTHORIZATION');
        if ($env !== false) {
            $auth = $env;
        }
    }
    if ($auth === '' || !preg_match('/^Bearer\s+(.+)$/i', $auth, $m)) {
        return ['ok' => false, 'message' => 'Missing or malformed Authorization header (expected "Bearer <key>").'];
    }
    $submitted = trim($m[1]);
    if (strlen($submitted) < 8) {
        return ['ok' => false, 'message' => 'Invalid API key.'];
    }
    $prefix = substr($submitted, 0, 8);
    $submittedHash = hash('sha256', $submitted);
    try {
        $stmt = $pdo->prepare("SELECT id, name, key_hash, user_id, scopes, is_active, is_deleted, revoked_at, expires_at, rate_limit_per_min, last_used_at FROM api_keys WHERE key_prefix = ? AND is_deleted = 0");
        $stmt->execute([$prefix]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => 'Invalid API key.'];
    }
    foreach ($rows as $row) {
        if (!hash_equals((string)$row['key_hash'], $submittedHash)) {
            continue;
        }
        if ((int)$row['is_active'] !== 1) {
            return ['ok' => false, 'message' => 'API key is inactive.'];
        }
        if ($row['revoked_at'] !== null && $row['revoked_at'] !== '') {
            return ['ok' => false, 'message' => 'API key has been revoked.'];
        }
        if ($row['expires_at'] !== null && $row['expires_at'] !== '' && strtotime($row['expires_at']) < time()) {
            return ['ok' => false, 'message' => 'API key has expired.'];
        }
        $user = getUser($pdo, (int)$row['user_id']);
        if (!$user || (int)($user['is_deleted'] ?? 1) === 1 || (int)($user['is_auth'] ?? 0) !== 1) {
            return ['ok' => false, 'message' => 'API key maps to an invalid user.'];
        }
        $roles = getUserRoles($pdo, (int)$row['user_id']);
        $scopes = json_decode((string)($row['scopes'] ?? '[]'), true);
        if (!is_array($scopes)) {
            $scopes = [];
        }
        $updateUsed = ($row['last_used_at'] === null || $row['last_used_at'] === '')
            || (strtotime($row['last_used_at']) < time() - 60);
        if ($updateUsed) {
            try {
                $u = $pdo->prepare("UPDATE api_keys SET last_used_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                $u->execute([$row['id']]);
            } catch (Throwable $e) { }
        }
        return [
            'ok' => true,
            'user' => $user,
            'roles' => $roles,
            'key_id' => (int)$row['id'],
            'key_name' => $row['name'],
            'scopes' => $scopes,
            'rate_limit_per_min' => (int)$row['rate_limit_per_min'],
        ];
    }
    return ['ok' => false, 'message' => 'Invalid API key.'];
}

function api_check_rate_limit(PDO $pdo, int $keyId, int $limitPerMin): array {
    $bucket = gmdate('YmdHi');
    try {
        $pdo->prepare("INSERT INTO api_key_usage (api_key_id, bucket_minute, count) VALUES (?, ?, 1)
                       ON CONFLICT(api_key_id, bucket_minute) DO UPDATE SET count = count + 1")
            ->execute([$keyId, $bucket]);
        $stmt = $pdo->prepare("SELECT count FROM api_key_usage WHERE api_key_id = ? AND bucket_minute = ?");
        $stmt->execute([$keyId, $bucket]);
        $count = (int)$stmt->fetchColumn();
        $cutoff = gmdate('YmdHi', time() - 300);
        $pdo->exec("DELETE FROM api_key_usage WHERE bucket_minute < '" . $cutoff . "'");
    } catch (Throwable $e) {
        return ['ok' => true, 'count' => 0, 'limit' => $limitPerMin];
    }
    return ['ok' => $count <= $limitPerMin, 'count' => $count, 'limit' => $limitPerMin];
}

function api_gather_actions(PDO $pdo): array {
    $hs = AppServices::get('hooks');
    if (!$hs) {
        return [];
    }
    $context = $hs->dispatch_gather('REGISTER_MODULE_ACTIONS', ['actions' => []]);
    $actions = $context['actions'] ?? [];
    if (!is_array($actions)) {
        return [];
    }
    $out = [];
    foreach ($actions as $def) {
        if (is_array($def) && !empty($def['name'])) {
            $out[$def['name']] = $def;
        }
    }
    return $out;
}