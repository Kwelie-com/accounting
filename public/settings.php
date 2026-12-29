<?php
define('API_ADMIN_CONTEXT', true);

require_once('components/auth.php');
require_once CORE_PATH . 'csrf.php';
require_once CORE_PATH . 'system_settings.php';
require_once CORE_PATH . 'api_keys.php';
require_once CORE_PATH . 'theming.php';
require_once CORE_PATH . 'account_categories.php';

$allTabs = [
    'api'     => ['key' => 'api',     'label' => 'API',     'order' => 0,  'required_role' => 'admin', 'is_core' => true],
    'updates' => ['key' => 'updates', 'label' => 'Updates', 'order' => 10, 'required_role' => 'admin', 'is_core' => true],
    'documents' => ['key' => 'documents', 'label' => 'Documents', 'order' => 20, 'required_role' => 'admin', 'is_core' => true],
    'theme'   => ['key' => 'theme',   'label' => 'Theme',   'order' => 30, 'required_role' => 'admin', 'is_core' => true],
    'categories' => ['key' => 'categories', 'label' => 'Account Categories', 'order' => 40, 'required_role' => 'admin', 'is_core' => true],
];
$_hookSvc = AppServices::get('hooks');
if ($_hookSvc) {
    $_gathered = $_hookSvc->dispatch_gather('REGISTER_SETTINGS_TABS', ['tabs' => []]);
    foreach (($_gathered['tabs'] ?? []) as $_t) {
        if (!isset($_t['key'], $_t['render_file'], $_t['handle_file'], $_t['handle_fn'])) continue;
        if (isset($allTabs[$_t['key']])) continue;
        if ($_t['key'] === 'aichat' && !saasFeature('ai_settings')) continue;
        $allTabs[$_t['key']] = $_t + ['is_core' => false];
    }
    unset($_gathered, $_t);
}
unset($_hookSvc);

$sortedTabs = array_values($allTabs);
usort($sortedTabs, function ($a, $b) {
    $o = ($a['order'] ?? 50) <=> ($b['order'] ?? 50);
    return $o !== 0 ? $o : strcmp((string)($a['label'] ?? ''), (string)($b['label'] ?? ''));
});

if (!function_exists('settings_tab_allowed')) {
    function settings_tab_allowed(array $tab): bool {
        $key = (string)($tab['key'] ?? '');
        if ($key === 'api' && !saasFeature('rest_api') && !saasFeature('api_keys') && !saasFeature('webhook_ui')) return false;
        if ($key === 'updates' && !saasFeature('update_settings')) return false;
        $rr = $tab['required_role'] ?? 'admin';
        foreach ((array)$rr as $role) { if (hasRole((string)$role)) return true; }
        return false;
    }
}
if (!function_exists('settings_resolve_tab')) {
    function settings_resolve_tab(?string $requested, array $sortedTabs): string {
        if ($requested !== null && $requested !== '') {
            foreach ($sortedTabs as $t) {
                if ($t['key'] === $requested && settings_tab_allowed($t)) return $requested;
            }
        }
        foreach ($sortedTabs as $t) { if (settings_tab_allowed($t)) return $t['key']; }
        return 'api';
    }
}

$currentUserId = (int)($_SESSION['user_id'] ?? 0);
$errors = [];
$isHtmx = !empty($_SERVER['HTTP_HX_REQUEST']);
if ($isHtmx) {
    unset($_SESSION['flash_message'], $_SESSION['error_message'], $_SESSION['flash_api_key']);
}

if (!hasRole('admin')) {
    $anyModuleTab = false;
    foreach ($allTabs as $t) {
        if (!empty($t['is_core'])) continue;
        if (settings_tab_allowed($t)) { $anyModuleTab = true; break; }
    }
    if (!$anyModuleTab) {
        $errors[] = 'Access denied. You do not have permission to view this page.';
    }
    unset($anyModuleTab);
}

if (!$errors && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $_SESSION['error_message'] = 'Security token missing or invalid. Please retry.';
        header('Location: settings.php?tab=' . urlencode((string)($_POST['tab'] ?? 'api')));
        exit;
    }
    $action = (string)($_POST['action'] ?? '');
    $tab = settings_resolve_tab((string)($_POST['tab'] ?? ''), $sortedTabs);
    $redirect = 'settings.php?tab=' . urlencode($tab);

    $saasBlocked = [];
    if (!saasFeature('rest_api')) { $saasBlocked[] = 'enable_api'; }
    if (!saasFeature('api_keys')) { $saasBlocked = array_merge($saasBlocked, ['create_key', 'revoke_key', 'rotate_key', 'delete_key']); }
    if (!saasFeature('webhook_ui')) { $saasBlocked = array_merge($saasBlocked, ['create_webhook', 'toggle_webhook', 'delete_webhook']); }
    if (!saasFeature('update_settings')) { $saasBlocked[] = 'update_settings'; }
    if ($saasBlocked && in_array($action, $saasBlocked, true)) {
        $_SESSION['error_message'] = 'This setting is managed by your KWELIE administrator.';
        header('Location: settings.php?tab=documents');
        exit;
    }

    if (isset($allTabs[$tab]) && empty($allTabs[$tab]['is_core']) && isset($allTabs[$tab]['handle_file'], $allTabs[$tab]['handle_fn'])) {
        require_once $allTabs[$tab]['handle_file'];
        $fn = $allTabs[$tab]['handle_fn'];
        if (function_exists($fn)) {
            $r = call_user_func($fn, $pdo, $currentUserId, $_POST);
            if (!empty($r['error']))     { $_SESSION['error_message'] = (string)$r['error']; }
            elseif (!empty($r['flash'])) { $_SESSION['flash_message'] = (string)$r['flash']; }
        } else {
            $_SESSION['error_message'] = 'Settings handler unavailable.';
        }
        header('Location: ' . $redirect);
        exit;
    }

    switch ($action) {
        case 'enable_api':
            $on = (($_POST['enable_api'] ?? '0') === '1') ? '1' : '0';
            setting_set($pdo, 'api_enabled', $on);
            $_SESSION['flash_message'] = $on === '1' ? 'REST API enabled. Issue keys to grant access.' : 'REST API disabled. All API requests are now refused.';
            break;

        case 'create_key':
            $name = trim((string)($_POST['name'] ?? ''));
            $userId = (int)($_POST['user_id'] ?? 0);
            $scopes = isset($_POST['scopes']) && is_array($_POST['scopes']) ? array_map('strval', $_POST['scopes']) : [];
            $rate = max(1, min(10000, (int)($_POST['rate_limit_per_min'] ?? 60)));
            $expires = trim((string)($_POST['expires_at'] ?? ''));
            $r = api_create_key($pdo, $name, $userId, $scopes, $rate, $expires !== '' ? $expires : null, $currentUserId);
            if (!empty($r['ok'])) {
                $_SESSION['flash_message'] = 'API key created. Copy it now — it will not be shown again.';
                $_SESSION['flash_api_key'] = $r['key'];
                $_SESSION['flash_api_key_name'] = $name;
            } else {
                $_SESSION['error_message'] = $r['message'] ?? 'Failed to create API key.';
            }
            break;

        case 'revoke_key':
            $id = (int)($_POST['id'] ?? 0);
            if (api_revoke_key($pdo, $id)) {
                $_SESSION['flash_message'] = 'API key revoked. It can no longer authenticate.';
            } else {
                $_SESSION['error_message'] = 'Could not revoke that key (it may already be inactive).';
            }
            break;

        case 'rotate_key':
            $id = (int)($_POST['id'] ?? 0);
            $r = api_rotate_key($pdo, $id, $currentUserId);
            if (!empty($r['ok'])) {
                $newRow = api_get_key($pdo, (int)$r['id']);
                $_SESSION['flash_message'] = 'API key rotated. The old key is revoked; copy the new one now.';
                $_SESSION['flash_api_key'] = $r['key'];
                $_SESSION['flash_api_key_name'] = $newRow['name'] ?? '';
            } else {
                $_SESSION['error_message'] = $r['message'] ?? 'Failed to rotate API key.';
            }
            break;

        case 'delete_key':
            $id = (int)($_POST['id'] ?? 0);
            if (api_delete_key($pdo, $id)) {
                $_SESSION['flash_message'] = 'API key deleted.';
            } else {
                $_SESSION['error_message'] = 'Could not delete that key.';
            }
            break;

        case 'create_webhook':
            $name = trim((string)($_POST['name'] ?? ''));
            $url = trim((string)($_POST['url'] ?? ''));
            $eventTypes = trim((string)($_POST['event_types'] ?? ''));
            $secret = trim((string)($_POST['secret'] ?? ''));
            $isActive = (($_POST['is_active'] ?? '0') === '1') ? 1 : 0;
            $wid = api_create_webhook($pdo, $name, $url, $eventTypes, $secret !== '' ? $secret : null, $isActive, $currentUserId);
            if ($wid > 0) {
                $_SESSION['flash_message'] = 'Webhook created.';
            } else {
                $_SESSION['error_message'] = 'Could not create webhook (check the name and a valid http(s) URL).';
            }
            break;

        case 'toggle_webhook':
            $id = (int)($_POST['id'] ?? 0);
            $row = null;
            foreach (api_list_webhooks($pdo) as $w) { if ((int)$w['id'] === $id) { $row = $w; break; } }
            if ($row) {
                $newActive = (int)$row['is_active'] === 1 ? 0 : 1;
                api_update_webhook($pdo, $id, $row['name'], $row['url'], (string)$row['event_types'], null, $newActive);
                $_SESSION['flash_message'] = $newActive === 1 ? 'Webhook activated.' : 'Webhook paused.';
            } else {
                $_SESSION['error_message'] = 'Webhook not found.';
            }
            break;

        case 'delete_webhook':
            $id = (int)($_POST['id'] ?? 0);
            if (api_delete_webhook($pdo, $id)) {
                $_SESSION['flash_message'] = 'Webhook deleted.';
            } else {
                $_SESSION['error_message'] = 'Could not delete that webhook.';
            }
            break;

        case 'update_settings':
            $autoCheck = (($_POST['auto_update_check'] ?? '0') === '1') ? '1' : '0';
            $channel = in_array((string)($_POST['update_channel'] ?? 'stable'), ['stable', 'dev'], true) ? $_POST['update_channel'] : 'stable';
            $autoApply = (($_POST['auto_apply_updates'] ?? '0') === '1') ? '1' : '0';
            if ($channel === 'dev') { $autoApply = '0'; }
            setting_set($pdo, 'auto_update_check', $autoCheck);
            $saasUpdatesManaged = function_exists('saasMode') && saasMode() && !empty(saasPolicy()['updates']);
            if (!$saasUpdatesManaged) {
                setting_set($pdo, 'update_channel', $channel);
            }
            setting_set($pdo, 'auto_apply_updates', $autoApply);
            $_SESSION['flash_message'] = 'Update strategy saved.';
            break;

        case 'save_document_settings':
            $mb = (int)($_POST['max_document_upload_mb'] ?? 10);
            if ($mb < 1) { $mb = 1; }
            if ($mb > 100) { $mb = 100; }
            setting_set($pdo, 'max_document_upload_mb', (string)$mb);
            $_SESSION['flash_message'] = 'Document settings saved.';
            break;

        case 'set_toggle':
            $on = (($_POST['users_can_change_theme'] ?? '0') === '1');
            setUsersCanChangeTheme($pdo, $on);
            $_SESSION['flash_message'] = $on
                ? 'Users may now choose their own theme (Profile → Theme).'
                : 'Per-user theme choice is off. Everyone now sees the global default.';
            break;

        case 'set_categories_toggle':
            $on = (($_POST['users_can_customize_categories'] ?? '0') === '1');
            setUsersCanCustomizeCategories($pdo, $on);
            $_SESSION['flash_message'] = $on
                ? 'Users may now customize their own account categories (Profile → Account Categories).'
                : 'Per-user category customization is off. Everyone now sees the default categories.';
            break;

        case 'delete_category':
            $slug = trim((string)($_POST['slug'] ?? ''));
            if ($slug !== '' && deleteAccountCategory($pdo, null, $slug)) {
                $_SESSION['flash_message'] = 'Category deleted.';
            } else {
                $_SESSION['error_message'] = 'Could not delete that category.';
            }
            break;

        default:
            $_SESSION['error_message'] = 'Unknown action.';
    }
    header('Location: ' . $redirect);
    exit;
}

require_once('components/header.php');
?>
<style>
.settings-page { max-width: 1100px; margin: 0 auto; padding: 0 4px 40px; }

.settings-page .page-header {
    display: flex; justify-content: space-between; align-items: center;
    flex-wrap: wrap; gap: 12px; margin-bottom: 20px; padding-bottom: 16px;
    border-bottom: 1px solid var(--color-table-border);
}
.settings-page .page-header h1 { margin: 0; font-size: 24px; }
.settings-page .tab-nav { display: flex; gap: 6px; }
.settings-page .tab-nav .button {
    margin: 0; padding: 8px 20px; background: var(--color-primary); color: var(--color-surface);
    border: 1px solid var(--color-primary); border-radius: var(--radius-sm);
    font-weight: bold; font-size: 14px; text-decoration: none;
}
.settings-page .tab-nav .button:hover { background: var(--color-primary-dark); color: var(--color-surface); }
.settings-page .tab-nav .button.button-primary {
    background: var(--color-surface); color: var(--color-primary); border-color: var(--color-primary);
}
.settings-page .tab-nav .button.button-primary:hover { background: var(--color-surface); color: var(--color-primary); }

.settings-page section {
    background: var(--color-surface); border: 1px solid var(--color-table-border);
    border-radius: var(--radius-md); padding: 22px 26px; margin-bottom: 22px;
    box-shadow: var(--shadow-sm);
}
.settings-page section > h2 {
    margin: 0 0 10px; font-size: 18px; color: var(--color-text);
    padding-bottom: 10px; border-bottom: 2px solid var(--color-primary);
}
.settings-page section h3 { margin: 24px 0 12px; font-size: 15px; color: var(--color-primary-dark); }
.settings-page .muted { color: var(--color-muted); font-size: 13px; line-height: 1.5; }
.settings-page .hint { color: var(--color-muted); font-size: 12px; margin: 5px 0 0; line-height: 1.5; }
.settings-page code { background: var(--color-bg); padding: 1px 5px; border-radius: 3px; font-size: 0.9em; }

.settings-page .table-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 12px 0; }
.settings-page .settings-table {
    width: 100%; border-collapse: collapse; margin: 0; font-size: 13px; background: var(--color-surface);
}
.settings-page .settings-table th {
    background: var(--color-primary); color: var(--color-surface); text-align: left;
    padding: 10px 12px; font-size: 12px; font-weight: bold; white-space: nowrap; cursor: default;
}
.settings-page .settings-table td { padding: 10px 12px; border-bottom: 1px solid var(--color-table-border); vertical-align: middle; }
.settings-page .settings-table tbody tr:nth-child(even) { background: var(--color-form-tint); }
.settings-page .settings-table tbody tr:hover { background: var(--color-row-hover); }
.settings-page .settings-table tbody tr:last-child td { border-bottom: none; }
.settings-page .empty-row td { text-align: center; color: var(--color-muted); padding: 26px 16px; font-style: italic; }

.settings-page .scope-chip {
    display: inline-block; background: var(--color-form-tint); border: 1px solid var(--color-table-border);
    border-radius: 3px; padding: 1px 6px; margin: 2px 3px 0 0; font-size: 11px; color: var(--color-muted);
    white-space: nowrap;
}
.settings-page .status-badge {
    display: inline-block; padding: 2px 9px; border-radius: 10px; font-size: 11px; font-weight: bold; white-space: nowrap;
}
.settings-page .status-active { background: var(--color-success-bg); color: var(--color-success-text); }
.settings-page .status-revoked { background: var(--color-alert-bg); color: var(--color-alert-text); }
.settings-page .status-expired { background: var(--color-warning); color: #6a4f00; }

.settings-page .action-group { display: flex; gap: 6px; flex-wrap: wrap; }
.settings-page .action-group form { margin: 0; display: inline; }
.settings-page .action-group .button { margin: 0; padding: 5px 11px; font-size: 12px; }
.settings-page .button-warning { background: var(--color-warning); color: #6a4f00; }
.settings-page .button-warning:hover { background: var(--color-warning); filter: brightness(0.93); }

.settings-page .key-reveal {
    border: 2px solid var(--color-warning); background: #fff8e1;
    border-radius: var(--radius-md); padding: 16px 22px; margin-bottom: 22px;
}
.settings-page .key-reveal p { margin: 0 0 10px; }
.settings-page .key-reveal p:last-child { margin-bottom: 0; }
.settings-page .key-reveal code#api-key-reveal {
    display: block; font-family: monospace; font-size: 14px; background: var(--color-bg);
    padding: 12px; border-radius: var(--radius-sm); word-break: break-all; user-select: all;
    border: 1px solid var(--color-table-border);
}

.settings-page .form-container {
    max-width: 640px; margin: 14px 0 0; padding: 0; background: transparent; box-shadow: none; border-radius: 0;
}
.settings-page .form-group { margin-bottom: 16px; }
.settings-page .form-group > label { display: block; font-weight: bold; margin-bottom: 5px; font-size: 13px; }
.settings-page .form-control {
    width: 100%; box-sizing: border-box; padding: 8px 10px;
    border: 1px solid var(--color-border); border-radius: var(--radius-sm);
    background: var(--color-surface); color: var(--color-text);
}
.settings-page .scopes-grid { display: flex; flex-wrap: wrap; gap: 6px 20px; }
.settings-page .scopes-grid label { font-weight: normal; font-size: 13px; display: inline-flex; align-items: center; gap: 5px; }
.settings-page .field-row { display: flex; gap: 18px; flex-wrap: wrap; }
.settings-page .field-row > div { flex: 1; min-width: 170px; }
.settings-page .field-row .form-control { width: 100%; }
.settings-page .field-row input[type="number"] { max-width: 140px; }
.settings-page .field-row input[type="datetime-local"] { max-width: 240px; }

.settings-page .toggle-row { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; margin-top: 12px; }
.settings-page .toggle-row label { font-weight: bold; margin: 0; display: inline-flex; align-items: center; gap: 8px; font-size: 14px; }
.settings-page .check-field label { font-weight: bold; display: inline-flex; align-items: center; gap: 8px; font-size: 14px; }

.settings-page .meta-bar {
    background: var(--color-form-tint); border: 1px solid var(--color-table-border);
    padding: 10px 18px; border-radius: var(--radius-sm); margin: 14px 0;
    display: inline-block; font-size: 13px; color: var(--color-text);
}
.settings-page .warning-panel {
    border-left: 4px solid var(--color-danger); background: var(--color-alert-bg);
    color: var(--color-alert-text); padding: 12px 16px; border-radius: var(--radius-sm); margin: 16px 0;
}
.settings-page .warning-panel p { margin: 0; line-height: 1.5; }

.inline-alert {
    position: static; background: var(--color-alert-bg); color: var(--color-alert-text);
    border: 1px solid var(--color-danger); border-left: 4px solid var(--color-danger);
    border-radius: var(--radius-sm); padding: 12px 16px; margin: 0 0 18px; max-width: 1100px;
}
.inline-alert p { margin: 0; line-height: 1.5; }

@media (max-width: 768px) {
    .settings-page .page-header { flex-direction: column; align-items: stretch; }
    .settings-page .tab-nav .button { flex: 1; text-align: center; }
    .settings-page section { padding: 16px; }
    .settings-page .field-row { flex-direction: column; }
    .settings-page .field-row input[type="number"],
    .settings-page .field-row input[type="datetime-local"] { max-width: 100%; }
    .settings-page .action-group { flex-direction: column; align-items: stretch; }
    .settings-page .action-group .button { width: 100%; }
}
</style>
<?php
echo '<div class="settings-page">';

if ($errors) {
    echo '<div class="inline-alert"><p>' . htmlspecialchars(implode(' ', $errors)) . '</p></div>';
    require_once('components/footer.php');
    exit;
}

if (!empty($_SESSION['error_message'])) {
    echo '<div class="inline-alert"><p>' . htmlspecialchars((string)$_SESSION['error_message']) . '</p></div>';
    unset($_SESSION['error_message']);
}

$tab = settings_resolve_tab((string)($_GET['tab'] ?? ''), $sortedTabs);
$apiEnabled = setting_get($pdo, 'api_enabled', '0') === '1';
$activeKeyCount = api_count_active_keys($pdo);
$keys = api_list_keys($pdo);
$users = api_list_active_users($pdo);
$scopeCatalog = api_available_scopes();
$webhooks = api_list_webhooks($pdo);

$autoCheck = setting_get($pdo, 'auto_update_check', '1') === '1';
$channel = setting_get($pdo, 'update_channel', 'stable');
$updatesManaged = false;
$updateSource = '';
if (function_exists('saasMode') && saasMode()) {
    $p = saasPolicy();
    if (!empty($p['updates'])) {
        $updatesManaged = true;
        $channel = (($p['updates']['channel'] ?? 'stable') === 'dev') ? 'dev' : 'stable';
        $updateSource = (string)($p['updates']['server_url'] ?? '');
    }
}
$autoApply = setting_get($pdo, 'auto_apply_updates', '0') === '1';
$lastCheck = setting_get($pdo, 'last_update_check', '');
$maxDocMb = (int)setting_get($pdo, 'max_document_upload_mb', '10');
$usersCanChangeTheme = getUsersCanChangeTheme($pdo);
$versionFile = PRIVATE_PATH . '/data/version.txt';
$currentVersion = is_readable($versionFile) ? trim((string)file_get_contents($versionFile)) : '0.0.0';
$lastCheckDisp = ($lastCheck !== '' && (int)$lastCheck > 0) ? date('Y-m-d H:i', (int)$lastCheck) : 'never';
?>

<div class="page-header">
    <h1>Settings</h1>
    <nav class="tab-nav">
<?php foreach ($sortedTabs as $t): if (!settings_tab_allowed($t)) continue; ?>
        <a href="settings.php?tab=<?php echo urlencode($t['key']); ?>" class="button<?php echo $tab === $t['key'] ? ' button-primary' : ''; ?>"><?php echo htmlspecialchars((string)$t['label']); ?></a>
<?php endforeach; ?>
    </nav>
</div>

<?php
if (!empty($_SESSION['flash_api_key'])):
    $revealKey = (string)$_SESSION['flash_api_key'];
    $revealName = (string)($_SESSION['flash_api_key_name'] ?? '');
    unset($_SESSION['flash_api_key'], $_SESSION['flash_api_key_name']);
?>
<div class="key-reveal">
    <p><strong>⚠ Copy your new API key now.</strong> It will <strong>not</strong> be shown again.<?php echo $revealName !== '' ? ' (<code>' . htmlspecialchars($revealName) . '</code>)' : ''; ?></p>
    <p><code id="api-key-reveal"><?php echo htmlspecialchars($revealKey); ?></code></p>
    <p>
        <button type="button" class="button" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('api-key-reveal').textContent).then(function(){this.textContent='Copied';}.bind(this))">Copy to clipboard</button>
    </p>
    <p class="hint">Send it as <code>Authorization: Bearer &lt;key&gt;</code> to <code>api.php?path=…</code>. Treat it like a password.</p>
</div>
<?php endif; ?>

<?php if ($tab === 'api'): ?>

<?php ?>

<section>
    <h2>REST API</h2>
    <p class="muted">
        The REST API exposes accounts, journals, transactions, reports, periods, VAT, and module-declared
        actions to external integrations via bearer-token auth. It is <strong>disabled by default</strong>.
        When disabled, <code>public/api.php</code> refuses every request with <code>403</code>.
        Currently <strong><?php echo $activeKeyCount; ?></strong> active key(s).
    </p>
    <form method="post" class="toggle-row">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="enable_api">
        <input type="hidden" name="tab" value="api">
        <label><input type="checkbox" name="enable_api" value="1" <?php echo $apiEnabled ? 'checked' : ''; ?> <?php echo $isHtmx ? 'disabled' : ''; ?>> Enable REST API</label>
        <button type="submit" class="button">Save</button>
    </form>
</section>

<section>
    <h2>API keys</h2>
    <p class="muted">Only the key prefix is shown here. The full key is returned once when created or rotated.</p>

    <div class="table-scroll">
    <table class="settings-table">
        <thead><tr><th>Name</th><th>Prefix</th><th>Mapped user</th><th>Scopes</th><th>Rate/min</th><th>Last used</th><th>Expires</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php if (empty($keys)): ?>
            <tr class="empty-row"><td colspan="9">No API keys yet.</td></tr>
        <?php else: foreach ($keys as $k):
            $kscopes = json_decode((string)($k['scopes'] ?? '[]'), true) ?: [];
            if ((int)$k['is_active'] !== 1) { $st = 'Revoked'; $stBadge = 'status-revoked'; }
            elseif (!empty($k['expires_at']) && strtotime($k['expires_at']) < time()) { $st = 'Expired'; $stBadge = 'status-expired'; }
            else { $st = 'Active'; $stBadge = 'status-active'; }
            $lastUsed = (!empty($k['last_used_at']) && $k['last_used_at'] !== '') ? htmlspecialchars($k['last_used_at']) : '—';
            $expires = (!empty($k['expires_at']) && $k['expires_at'] !== '') ? htmlspecialchars($k['expires_at']) : 'Never';
        ?>
            <tr>
                <td><?php echo htmlspecialchars((string)$k['name']); ?></td>
                <td><code><?php echo htmlspecialchars((string)$k['key_prefix']); ?>…</code></td>
                <td><?php echo htmlspecialchars((string)($k['username'] ?? '—')); ?></td>
                <td>
                    <?php foreach ($kscopes as $sc): ?>
                        <span class="scope-chip"><?php echo htmlspecialchars($sc); ?></span>
                    <?php endforeach; ?>
                </td>
                <td><?php echo (int)$k['rate_limit_per_min']; ?></td>
                <td><?php echo $lastUsed; ?></td>
                <td><?php echo $expires; ?></td>
                <td><span class="status-badge <?php echo $stBadge; ?>"><?php echo $st; ?></span></td>
                <td>
                    <div class="action-group">
                    <form method="post">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="revoke_key">
                        <input type="hidden" name="tab" value="api">
                        <input type="hidden" name="id" value="<?php echo (int)$k['id']; ?>">
                        <button type="submit" class="button button-warning" <?php echo ((int)$k['is_active'] !== 1) ? 'disabled' : ''; ?>>Revoke</button>
                    </form>
                    <form method="post">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="rotate_key">
                        <input type="hidden" name="tab" value="api">
                        <input type="hidden" name="id" value="<?php echo (int)$k['id']; ?>">
                        <button type="submit" class="button">Rotate</button>
                    </form>
                    <form method="post" onsubmit="return confirm('Delete this key? Its audit trail row is removed from the list.');">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete_key">
                        <input type="hidden" name="tab" value="api">
                        <input type="hidden" name="id" value="<?php echo (int)$k['id']; ?>">
                        <button type="submit" class="button delete-button">Delete</button>
                    </form>
                    </div>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
    </div>

    <h3>Create API key</h3>
    <form method="post" class="form-container">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create_key">
        <input type="hidden" name="tab" value="api">
        <div class="form-group">
            <label for="name">Name</label>
            <input type="text" name="name" id="name" class="form-control" maxlength="100" required>
        </div>
        <div class="form-group">
            <label for="user_id">Mapped user</label>
            <select name="user_id" id="user_id" class="form-control" required>
                <option value="">— select —</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?php echo (int)$u['id']; ?>"><?php echo htmlspecialchars((string)$u['username']); ?><?php echo !empty($u['email']) ? ' &lt;' . htmlspecialchars($u['email']) . '&gt;' : ''; ?></option>
                <?php endforeach; ?>
            </select>
            <p class="hint">The key authenticates as this user; the user's role(s) gate every request (admin bypasses all role checks).</p>
        </div>
        <div class="form-group">
            <label>Scopes</label>
            <div class="scopes-grid">
                <?php foreach ($scopeCatalog as $sc): ?>
                    <label><input type="checkbox" name="scopes[]" value="<?php echo htmlspecialchars($sc['name']); ?>"> <?php echo htmlspecialchars($sc['label']); ?></label>
                <?php endforeach; ?>
            </div>
            <p class="hint"><code>admin</code> is a wildcard — it bypasses every scope check.</p>
        </div>
        <div class="form-group field-row">
            <div>
                <label for="rate_limit_per_min">Rate limit (req/min)</label>
                <input type="number" name="rate_limit_per_min" id="rate_limit_per_min" class="form-control" value="60" min="1" max="10000">
            </div>
            <div>
                <label for="expires_at">Expires at <span style="font-weight:normal;color:var(--color-muted);">(optional)</span></label>
                <input type="datetime-local" name="expires_at" id="expires_at" class="form-control">
            </div>
        </div>
        <button type="submit" class="button">Create key</button>
    </form>
</section>

<section>
    <h2>Webhooks</h2>
    <p class="muted">Configure outbound webhook endpoints. (CRUD is ready; event delivery is wired in a follow-up.)</p>

    <div class="table-scroll">
    <table class="settings-table">
        <thead><tr><th>Name</th><th>URL</th><th>Events</th><th>Active</th><th>Actions</th></tr></thead>
        <tbody>
        <?php if (empty($webhooks)): ?>
            <tr class="empty-row"><td colspan="5">No webhooks configured.</td></tr>
        <?php else: foreach ($webhooks as $w): ?>
            <tr>
                <td><?php echo htmlspecialchars((string)$w['name']); ?></td>
                <td><a href="<?php echo htmlspecialchars((string)$w['url']); ?>" target="_blank" rel="noopener noreferrer" style="word-break:break-all;"><?php echo htmlspecialchars((string)$w['url']); ?></a></td>
                <td><?php echo htmlspecialchars((string)($w['event_types'] ?? '')) ?: '—'; ?></td>
                <td><?php if ((int)$w['is_active'] === 1): ?><span class="status-badge status-active">Active</span><?php else: ?><span class="status-badge status-revoked">Paused</span><?php endif; ?></td>
                <td>
                    <div class="action-group">
                    <form method="post">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="toggle_webhook">
                        <input type="hidden" name="tab" value="api">
                        <input type="hidden" name="id" value="<?php echo (int)$w['id']; ?>">
                        <button type="submit" class="button"><?php echo ((int)$w['is_active'] === 1) ? 'Pause' : 'Activate'; ?></button>
                    </form>
                    <form method="post" onsubmit="return confirm('Delete this webhook?');">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete_webhook">
                        <input type="hidden" name="tab" value="api">
                        <input type="hidden" name="id" value="<?php echo (int)$w['id']; ?>">
                        <button type="submit" class="button delete-button">Delete</button>
                    </form>
                    </div>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
    </div>

    <h3>Create webhook</h3>
    <form method="post" class="form-container">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create_webhook">
        <input type="hidden" name="tab" value="api">
        <div class="form-group">
            <label for="wh_name">Name</label>
            <input type="text" name="name" id="wh_name" class="form-control" maxlength="100" required>
        </div>
        <div class="form-group">
            <label for="wh_url">URL</label>
            <input type="url" name="url" id="wh_url" class="form-control" placeholder="https://example.com/hook" required>
        </div>
        <div class="form-group">
            <label for="wh_events">Event types <span style="font-weight:normal;color:var(--color-muted);">(comma-separated, e.g. journal.created,transaction.created)</span></label>
            <input type="text" name="event_types" id="wh_events" class="form-control">
        </div>
        <div class="form-group">
            <label for="wh_secret">Signing secret <span style="font-weight:normal;color:var(--color-muted);">(optional — signs outbound payloads)</span></label>
            <input type="text" name="secret" id="wh_secret" class="form-control" autocomplete="off">
        </div>
        <div class="form-group">
            <label><input type="checkbox" name="is_active" value="1" checked> Active</label>
        </div>
        <button type="submit" class="button">Create webhook</button>
    </form>
</section>

<?php elseif ($tab === 'updates'):?>

<section>
    <h2>Update strategy</h2>
    <p class="muted">
        Controls how KWELIE checks for and applies application updates. The manual Check / Install flow
        lives in the <a href="update_manager.php">Update Manager</a>.
    </p>
    <div class="meta-bar">
        <strong>Current version:</strong> <code><?php echo htmlspecialchars($currentVersion); ?></code>
        &nbsp; <strong>Last check:</strong> <?php echo htmlspecialchars($lastCheckDisp); ?>
    </div>

    <form method="post" class="form-container">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="update_settings">
        <input type="hidden" name="tab" value="updates">

        <div class="form-group check-field">
            <label><input type="checkbox" name="auto_update_check" value="1" <?php echo $autoCheck ? 'checked' : ''; ?>> Auto-check for updates on admin login</label>
            <p class="hint">When ON (default), an admin login checks the update server once per 24h and sets the header notification dot. Turning this OFF preserves the current version indefinitely without contacting the server.</p>
        </div>

        <?php if ($updatesManaged): ?>
        <div class="form-group">
            <label for="update_channel">Update source (managed by KWELIE)</label>
            <input type="text" id="update_channel" class="form-control" style="width:auto;" disabled
                   value="<?php echo htmlspecialchars($updateSource !== '' ? $updateSource . ' (' . $channel . ')' : 'KWELIE default (' . $channel . ')'); ?>">
            <p class="hint">The update source and channel are set centrally by your KWELIE administrator and applied to all tenants. You can still check for and install updates from the <a href="update_manager.php">Update Manager</a>.</p>
        </div>
        <?php else: ?>
        <div class="form-group">
            <label for="update_channel">Update channel</label>
            <select name="update_channel" id="update_channel" class="form-control" style="width:auto;">
                <option value="stable" <?php echo $channel === 'stable' ? 'selected' : ''; ?>>Stable (default)</option>
                <option value="dev" <?php echo $channel === 'dev' ? 'selected' : ''; ?>>Dev (pre-release)</option>
            </select>
            <p class="hint">Dev channel requires server-side support. If the dev manifest is unavailable, checks fall back to stable with no error.</p>
        </div>
        <?php endif; ?>

        <div class="form-group check-field">
            <label><input type="checkbox" name="auto_apply_updates" value="1" <?php echo $autoApply ? 'checked' : ''; ?> id="auto_apply_cb"> Auto-apply updates <span style="color:var(--color-danger);font-weight:bold;">(use with caution)</span></label>
            <p class="hint">When ON and the channel is <strong>stable</strong>, a found update is auto-installed in the background on admin login (a backup is taken first; progress appears in the Update Manager). Restricted to stable — dev never auto-applies. Recommended <strong>OFF</strong> for production accounting systems.</p>
        </div>
        <div class="warning-panel">
            <p><strong>Warning:</strong> auto-apply downloads and installs app updates unattended, overwriting application files and changing <code>version.txt</code> with no human in the loop. A pre-update backup is taken, but review the release notes before enabling.</p>
        </div>

        <button type="submit" class="button">Save update strategy</button>
    </form>
</section>

<?php elseif ($tab === 'documents'):?>

<section>
    <h2>Document attachments</h2>
    <p class="muted">
        Controls the core document-attachment feature (the <a href="documents.php">Document Inbox</a> and the
        per-account / journal-entry / transaction document lists). Files are stored outside the web root and are
        only ever served through the auth-gated <code>document_view.php</code> proxy. Allowed types are fixed to
        PDF, JPEG and PNG.
    </p>

    <form method="post" class="form-container">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save_document_settings">
        <input type="hidden" name="tab" value="documents">

        <div class="form-group">
            <label for="max_document_upload_mb">Maximum upload size (MB)</label>
            <input type="number" name="max_document_upload_mb" id="max_document_upload_mb" class="form-control"
                   min="1" max="100" step="1" value="<?php echo (int)$maxDocMb; ?>">
            <p class="hint">Larger than this is rejected at upload time. Range 1–100 MB (default 10).</p>
        </div>

        <button type="submit" class="button">Save document settings</button>
    </form>
</section>

<?php elseif ($tab === 'theme'):?>

<section>
    <h2>Theme</h2>
    <p class="muted">
        Controls who may pick a personal color theme. The global default theme itself is managed on the
        <a href="theme.php">Themes</a> page (Administrator → Themes).
    </p>

    <form method="post" class="toggle-row">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="set_toggle">
        <input type="hidden" name="tab" value="theme">
        <label><input type="checkbox" name="users_can_change_theme" value="1" <?php echo $usersCanChangeTheme ? 'checked' : ''; ?>> Allow users to change their own theme</label>
        <button type="submit" class="button">Save</button>
    </form>
    <p class="hint">
        When on, a "Theme" item appears under each user's Profile menu (above Logout) and their choice
        overrides the global default for them only. When off, the item is hidden and everyone sees the
        global default.
    </p>
</section>

<?php elseif ($tab === 'categories'):?>
<?php
$categoriesCanCustomize = getUsersCanCustomizeCategories($pdo);
?>
<section>
    <h2>Account Categories</h2>
    <p class="muted">
        These quick-filter categories power the Smart Account Picker (and the Transactions filter).
        “All” is always present and cannot be removed. Add, edit, or delete the rest below. A category
        matches an account when <strong>any</strong> of its rules match.
    </p>

    <form method="post" class="toggle-row">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="set_categories_toggle">
        <input type="hidden" name="tab" value="categories">
        <label><input type="checkbox" name="users_can_customize_categories" value="1" <?php echo $categoriesCanCustomize ? 'checked' : ''; ?>> Allow users to customize their own account categories</label>
        <button type="submit" class="button">Save</button>
    </form>
    <p class="hint">
        When on, an “Account Categories” item appears under each user's Profile menu and their set
        overrides these defaults for them only. When off, the item is hidden and everyone sees the
        defaults above.
    </p>
</section>

<section>
    <div class="page-header" style="margin-top:8px;">
        <h2 style="font-size:18px;">Default categories</h2>
        <button type="button" class="button" onclick="openModal()" hx-get="category_form.php" hx-target="#modal-host" hx-swap="innerHTML">+ Add category</button>
    </div>
    <div id="categories-table-fragment" hx-get="categories_table.php" hx-trigger="refresh">
        <?php include 'categories_table.php'; ?>
    </div>
</section>

<div id="app-modal" class="app-modal">
    <div class="app-modal-content">
        <button type="button" class="app-modal-close" aria-label="Close">&times;</button>
        <div id="modal-host"></div>
    </div>
</div>
<link rel="stylesheet" href="css/modal.css?v=<?php echo filemtime(__DIR__ . '/css/modal.css'); ?>">
<script defer src="js/modal.js?v=<?php echo filemtime(__DIR__ . '/js/modal.js'); ?>"></script>
<script>
function openEditCategoryModal(slug) {
    if (typeof openModal === 'function') { openModal(); }
    if (window.htmx && window.htmx.ajax) {
        window.htmx.ajax('GET', 'category_form.php?edit=' + encodeURIComponent(slug), { target: '#modal-host', swap: 'innerHTML' });
    }
}
</script>

<?php else:?>
<?php
?>
<?php if (isset($allTabs[$tab]['render_file']) && is_file($allTabs[$tab]['render_file'])): ?>
<?php require $allTabs[$tab]['render_file']; ?>
<?php else: ?>
<section><h2>Settings</h2><p class="muted">This settings tab could not be loaded.</p></section>
<?php endif; ?>

<?php endif; ?>

<script>
(function () {
    var ch = document.getElementById('update_channel');
    var cb = document.getElementById('auto_apply_cb');
    if (!ch || !cb) return;
    function sync() {
        if (ch.value === 'dev') { cb.checked = false; cb.disabled = true; }
        else { cb.disabled = false; }
    }
    ch.addEventListener('change', sync);
    sync();
})();
</script>
</div>
<?php
require_once('components/footer.php');