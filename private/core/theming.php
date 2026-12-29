<?php

require_once(CORE_PATH . 'error_handling.php');
require_once(CORE_PATH . 'audit_logs.php');

const DEFAULT_THEME_KEY = 'default';

const THEME_TOKEN_SCHEMA = [
    '--color-bg' => 'color', '--color-text' => 'color', '--color-surface' => 'color',
    '--color-border' => 'color', '--color-table-border' => 'color', '--color-muted' => 'color',
    '--color-primary' => 'color', '--color-primary-hover' => 'color',
    '--color-primary-dark' => 'color', '--color-primary-darker' => 'color',
    '--color-footer-bg' => 'color', '--color-footer-text' => 'color',
    '--color-success' => 'color', '--color-success-hover' => 'color',
    '--color-success-bg' => 'color', '--color-success-text' => 'color',
    '--color-danger' => 'color', '--color-danger-hover' => 'color',
    '--color-alert-bg' => 'color', '--color-alert-text' => 'color', '--color-warning' => 'color',
    '--color-accent' => 'color', '--color-error' => 'color',
    '--color-status-closed' => 'color', '--color-status-open' => 'color',
    '--color-info' => 'color', '--color-grey' => 'color',
    '--color-row-hover' => 'color', '--color-th-tint' => 'color',
    '--color-form-tint' => 'color', '--color-filter-chip' => 'color',
    '--color-account-asset' => 'color', '--color-account-liability' => 'color',
    '--color-account-equity' => 'color', '--color-account-revenue' => 'color',
    '--color-account-expense' => 'color', '--color-account-default' => 'color',
    '--font-family-base' => 'font',
    '--shadow-sm' => 'shadow', '--shadow-md' => 'shadow', '--shadow-modal' => 'shadow',
];

const DEFAULT_THEME_TOKENS = [
    '--color-bg' => '#FAF7F0', '--color-text' => '#1C2321', '--color-surface' => '#fff',
    '--color-border' => '#ccc', '--color-table-border' => '#ddd', '--color-muted' => '#555',
    '--color-primary' => '#0F5C46', '--color-primary-hover' => '#0B4636',
    '--color-primary-dark' => '#0B4636', '--color-primary-darker' => '#083A2C',
    '--color-footer-bg' => '#0F5C46', '--color-footer-text' => '#FAF7F0',
    '--color-success' => '#1E7E34', '--color-success-hover' => '#237A47',
    '--color-success-bg' => '#E6F4EA', '--color-success-text' => '#1E5B3C',
    '--color-danger' => '#c0392b', '--color-danger-hover' => '#a93226',
    '--color-alert-bg' => '#f8d7da', '--color-alert-text' => '#721c24', '--color-warning' => '#ffc107',
    '--color-accent' => '#8A5A00', '--color-error' => '#C00000',
    '--color-status-closed' => '#dc3545', '--color-status-open' => '#0F7A5C',
    '--color-info' => '#0B5ED7', '--color-grey' => '#595959',
    '--color-row-hover' => '#f1f1f1', '--color-th-tint' => '#f2f2f2',
    '--color-form-tint' => '#fafafa', '--color-filter-chip' => '#e2e3e5',
    '--color-account-asset' => '#1E90FF', '--color-account-liability' => '#FF4500',
    '--color-account-equity' => '#32CD32', '--color-account-revenue' => '#FFD700',
    '--color-account-expense' => '#FF6347', '--color-account-default' => '#000000',
    '--font-family-base' => "'Inter', system-ui, -apple-system, 'Segoe UI', Arial, sans-serif",
    '--shadow-sm' => '0 2px 5px rgba(0,0,0,0.1)',
    '--shadow-md' => '0 4px 8px rgba(0,0,0,0.2)',
    '--shadow-modal' => '0 4px 8px 0 rgba(0,0,0,0.2), 0 6px 20px 0 rgba(0,0,0,0.19)',
];

function theming_ensure_schema(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS themes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            theme_key TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL,
            token_set TEXT NOT NULL DEFAULT '{}',
            is_protected INTEGER NOT NULL DEFAULT 0,
            created_by INTEGER DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );");
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_settings (
            user_id INTEGER NOT NULL,
            setting_key TEXT NOT NULL,
            setting_value TEXT,
            PRIMARY KEY (user_id, setting_key),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );");
        $seedThemes = [
            ['key' => 'default',  'name' => 'Default',       'protected' => 1, 'tokens' => []],
            ['key' => 'dark',     'name' => 'Dark',          'protected' => 0, 'tokens' => [
                '--color-bg' => '#1e242c', '--color-text' => '#e6e6e6', '--color-surface' => '#2a313a',
                '--color-border' => '#3a4150', '--color-table-border' => '#3a4150', '--color-muted' => '#b0b8c1',
                '--color-primary' => '#4dabf7', '--color-primary-hover' => '#3a9be8',
                '--color-primary-dark' => '#34495e', '--color-primary-darker' => '#4d6275',
                '--color-footer-bg' => '#232a31', '--color-footer-text' => '#ecf0f1',
                '--color-success' => '#51cf66', '--color-success-hover' => '#37b24d',
                '--color-success-bg' => '#1b3a24', '--color-success-text' => '#51cf66',
                '--color-danger' => '#ff6b6b', '--color-danger-hover' => '#e03131',
                '--color-alert-bg' => '#3a2222', '--color-alert-text' => '#ff9c9c',
                '--color-warning' => '#ffd43b',
                '--color-accent' => '#ffa94d', '--color-error' => '#ff6b6b',
                '--color-status-closed' => '#ff6b6b', '--color-status-open' => '#51cf66',
                '--color-info' => '#4dabf7', '--color-grey' => '#b0b8c1',
                '--color-row-hover' => '#2f3742', '--color-th-tint' => '#232a31',
                '--color-form-tint' => '#232a31', '--color-filter-chip' => '#3a4150',
                '--color-account-asset' => '#4dabf7', '--color-account-liability' => '#ff7a59',
                '--color-account-equity' => '#69db7c', '--color-account-revenue' => '#ffd43b',
                '--color-account-expense' => '#ff8787',
            ]],
            ['key' => 'contrast', 'name' => 'High contrast', 'protected' => 0, 'tokens' => [
                '--color-text' => '#000000', '--color-border' => '#000000', '--color-table-border' => '#000000',
                '--color-muted' => '#222222',
                '--color-primary' => '#003a70', '--color-primary-hover' => '#001f3f',
                '--color-primary-dark' => '#333333', '--color-primary-darker' => '#555555',
                '--color-footer-bg' => '#000000', '--color-footer-text' => '#ffffff',
                '--color-accent' => '#cc8400', '--color-error' => '#cc0000',
                '--color-status-closed' => '#aa0000', '--color-status-open' => '#006600',
                '--color-info' => '#0000aa', '--color-grey' => '#222222',
                '--color-account-asset' => '#0000aa', '--color-account-liability' => '#aa0000',
                '--color-account-equity' => '#006600', '--color-account-revenue' => '#996600',
                '--color-account-expense' => '#aa4400',
            ]],
            ['key' => 'sepia',    'name' => 'Sepia',         'protected' => 0, 'tokens' => [
                '--color-bg' => '#f4ecd8', '--color-text' => '#5b4636', '--color-surface' => '#faf3e0',
                '--color-border' => '#d9c9a8', '--color-table-border' => '#d9c9a8', '--color-muted' => '#8a7350',
                '--color-primary' => '#a0522d', '--color-primary-hover' => '#8b4513',
                '--color-primary-dark' => '#6b4423', '--color-primary-darker' => '#8a6a45',
                '--color-footer-bg' => '#5b4636', '--color-footer-text' => '#f4ecd8',
                '--color-accent' => '#b87333', '--color-error' => '#b22222',
                '--color-status-closed' => '#a0392b', '--color-status-open' => '#4a7c2f',
                '--color-info' => '#1e5f8b', '--color-grey' => '#8a7350',
                '--color-row-hover' => '#ede2c8', '--color-th-tint' => '#f0e8d2',
                '--color-form-tint' => '#f7f0dc', '--color-filter-chip' => '#e8dcbe',
                '--color-account-asset' => '#1e5f8b', '--color-account-liability' => '#b34700',
                '--color-account-equity' => '#4a7c2f', '--color-account-revenue' => '#b8860b',
                '--color-account-expense' => '#a0392b',
            ]],
            ['key' => 'ocean',    'name' => 'Ocean',         'protected' => 0, 'tokens' => [
                '--color-bg' => '#0f1e2e', '--color-text' => '#d6e8f0', '--color-surface' => '#16293d',
                '--color-border' => '#2a4a66', '--color-table-border' => '#2a4a66', '--color-muted' => '#8aa6bd',
                '--color-primary' => '#2db4c4', '--color-primary-hover' => '#1f9caf',
                '--color-primary-dark' => '#1a3a4a', '--color-primary-darker' => '#2a5570',
                '--color-footer-bg' => '#0a1726', '--color-footer-text' => '#d6e8f0',
                '--color-success' => '#4dd07a', '--color-success-hover' => '#38b866',
                '--color-success-bg' => '#143a24', '--color-success-text' => '#4dd07a',
                '--color-danger' => '#ff6b6b', '--color-danger-hover' => '#e04a4a',
                '--color-alert-bg' => '#3a2230', '--color-alert-text' => '#ff9c9c',
                '--color-warning' => '#ffd54f',
                '--color-accent' => '#ff9f1c', '--color-error' => '#ff6b6b',
                '--color-status-closed' => '#ff6b6b', '--color-status-open' => '#4dd07a',
                '--color-info' => '#4dd0e1', '--color-grey' => '#8aa6bd',
                '--color-row-hover' => '#1d3247', '--color-th-tint' => '#14283c',
                '--color-form-tint' => '#14283c', '--color-filter-chip' => '#2a4a66',
                '--color-account-asset' => '#4dd0e1', '--color-account-liability' => '#ff8a65',
                '--color-account-equity' => '#66bb6a', '--color-account-revenue' => '#ffd54f',
                '--color-account-expense' => '#ef5a5a',
            ]],
        ];
        $seedStmt = $pdo->prepare("INSERT OR IGNORE INTO themes (theme_key, name, token_set, is_protected, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
        foreach ($seedThemes as $st) {
            $json = empty($st['tokens']) ? '{}' : json_encode($st['tokens'], JSON_UNESCAPED_SLASHES);
            $seedStmt->execute([$st['key'], $st['name'], $json, (int)$st['protected']]);
        }
        $pdo->exec("INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES ('active_theme', 'default');");
        $pdo->exec("INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES ('users_can_change_theme', '0');");
        $pdo->exec("INSERT INTO menu_items (name, url, parent_id, order_num, is_dropdown, is_visible, is_system, required_role)
            SELECT 'Theme', 'my_theme.php', 22, 2, 0, 1, 1, NULL
            WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE url = 'my_theme.php');");
    } catch (Throwable $e) {
    }
}

function getActiveTheme(PDO $pdo): string
{
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'active_theme';");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result && isset($result['setting_value'])) {
            $key = $result['setting_value'];
            if ($key === DEFAULT_THEME_KEY || themeExists($pdo, $key)) {
                return $key;
            }
        }
    } catch (PDOException $e) {
        logError($pdo, 'Get Active Theme Error: ' . $e->getMessage());
    }
    return DEFAULT_THEME_KEY;
}

function setActiveTheme(PDO $pdo, string $key): bool
{
    theming_ensure_schema($pdo);
    if ($key !== DEFAULT_THEME_KEY && !themeExists($pdo, $key)) {
        return false;
    }
    try {
        $stmt = $pdo->prepare("INSERT OR REPLACE INTO system_settings (setting_key, setting_value) VALUES ('active_theme', ?);");
        $stmt->execute([$key]);
        $auditId = (int)(getTheme($pdo, $key)['id'] ?? 0);
        if ($auditId <= 0) {
            $auditId = 1;
        }
        createAuditLog($pdo, (int)($_SESSION['user_id'] ?? 0), 'set_default', 'themes', $auditId, 'Set default theme: ' . $key);
        return true;
    } catch (PDOException $e) {
        logError($pdo, 'Set Active Theme Error: ' . $e->getMessage());
        return false;
    }
}

function themeExists(PDO $pdo, string $key): bool
{
    try {
        $stmt = $pdo->prepare("SELECT 1 FROM themes WHERE theme_key = ? LIMIT 1;");
        $stmt->execute([$key]);
        return (bool)$stmt->fetchColumn();
    } catch (PDOException $e) {
        return false;
    }
}

function listThemes(PDO $pdo): array
{
    theming_ensure_schema($pdo);
    $out = [];
    try {
        $stmt = $pdo->query("SELECT id, theme_key, name, token_set, is_protected FROM themes ORDER BY id ASC;");
        foreach ($stmt as $row) {
            $out[] = [
                'id' => (int)$row['id'],
                'key' => (string)$row['theme_key'],
                'name' => (string)$row['name'],
                'is_protected' => (int)$row['is_protected'],
                'token_set' => decodeThemeTokenSet((string)$row['token_set']),
            ];
        }
    } catch (PDOException $e) {
        logError($pdo, 'List Themes Error: ' . $e->getMessage());
    }
    return $out;
}

function getTheme(PDO $pdo, string $key): ?array
{
    theming_ensure_schema($pdo);
    if ($key === DEFAULT_THEME_KEY) {
        try {
            $stmt = $pdo->prepare("SELECT id, theme_key, name, token_set, is_protected FROM themes WHERE theme_key = ? LIMIT 1;");
            $stmt->execute([$key]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return ['id' => (int)$row['id'], 'key' => $key, 'name' => (string)$row['name'],
                    'is_protected' => (int)$row['is_protected'], 'token_set' => decodeThemeTokenSet((string)$row['token_set'])];
            }
        } catch (PDOException $e) { }
        return ['id' => 0, 'key' => DEFAULT_THEME_KEY, 'name' => 'Default', 'is_protected' => 1, 'token_set' => []];
    }
    try {
        $stmt = $pdo->prepare("SELECT id, theme_key, name, token_set, is_protected FROM themes WHERE theme_key = ? LIMIT 1;");
        $stmt->execute([$key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return ['id' => (int)$row['id'], 'key' => $key, 'name' => (string)$row['name'],
                'is_protected' => (int)$row['is_protected'], 'token_set' => decodeThemeTokenSet((string)$row['token_set'])];
        }
    } catch (PDOException $e) {
        logError($pdo, 'Get Theme Error: ' . $e->getMessage());
    }
    return null;
}

function themeLabel(PDO $pdo, string $key): string
{
    $t = getTheme($pdo, $key);
    return $t ? $t['name'] : $key;
}

function createTheme(PDO $pdo, string $name, array $tokenSet, int $isProtected = 0, ?int $createdBy = null): array
{
    theming_ensure_schema($pdo);
    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'message' => 'A theme name is required.'];
    }
    $v = validateThemeTokenSet($tokenSet);
    if (!$v['ok']) {
        return ['ok' => false, 'message' => 'Invalid token set: ' . implode('; ', $v['errors'])];
    }
    $key = themeSlug($name);
    if ($key === '' || $key === DEFAULT_THEME_KEY) {
        return ['ok' => false, 'message' => 'That name resolves to the reserved "default" theme. Choose a different name.'];
    }
    $base = $key;
    $i = 2;
    while (themeExists($pdo, $key)) {
        $key = $base . '-' . $i;
        $i++;
        if ($i > 999) {
            return ['ok' => false, 'message' => 'A theme with that name already exists. Choose a different name.'];
        }
    }
    try {
        $stmt = $pdo->prepare("INSERT INTO themes (theme_key, name, token_set, is_protected, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP);");
        $stmt->execute([$key, $name, encodeThemeTokenSet($v['sanitized']), (int)$isProtected, $createdBy]);
        $auditUserId = (int)$createdBy;
        if ($auditUserId <= 0) {
            $auditUserId = (int)($_SESSION['user_id'] ?? 0);
        }
        createAuditLog($pdo, $auditUserId, 'create', 'themes', (int)$pdo->lastInsertId(), 'Created theme: ' . $name);
        return ['ok' => true, 'key' => $key, 'message' => 'Theme "' . $name . '" created.'];
    } catch (PDOException $e) {
        logError($pdo, 'Create Theme Error: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Failed to create the theme (a duplicate key or a DB error).'];
    }
}

function updateTheme(PDO $pdo, string $key, array $tokenSetPartial, ?string $name = null): array
{
    theming_ensure_schema($pdo);
    $existing = getTheme($pdo, $key);
    if (!$existing) {
        return ['ok' => false, 'message' => 'Theme "' . $key . '" was not found.'];
    }
    if ($key === DEFAULT_THEME_KEY && !empty($tokenSetPartial)) {
        return ['ok' => false, 'message' => 'The built-in "default" theme is the :root baseline and cannot have its tokens changed. Edit a copy instead.'];
    }
    $merged = array_merge($existing['token_set'], $tokenSetPartial);
    $v = validateThemeTokenSet($merged);
    if (!$v['ok']) {
        return ['ok' => false, 'message' => 'Invalid token set: ' . implode('; ', $v['errors'])];
    }
    $newName = $name !== null ? trim($name) : $existing['name'];
    if ($newName === '') {
        return ['ok' => false, 'message' => 'A theme name is required.'];
    }
    try {
        $stmt = $pdo->prepare("UPDATE themes SET name = ?, token_set = ?, updated_at = CURRENT_TIMESTAMP WHERE theme_key = ?;");
        $stmt->execute([$newName, encodeThemeTokenSet($v['sanitized']), $key]);
        createAuditLog($pdo, (int)($_SESSION['user_id'] ?? 0), 'update', 'themes', (int)$existing['id'], 'Updated theme: ' . $newName);
        return ['ok' => true, 'message' => 'Theme "' . $newName . '" updated.'];
    } catch (PDOException $e) {
        logError($pdo, 'Update Theme Error: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Failed to update the theme.'];
    }
}

function deleteTheme(PDO $pdo, string $key): array
{
    theming_ensure_schema($pdo);
    if ($key === DEFAULT_THEME_KEY) {
        return ['ok' => false, 'message' => 'The built-in "default" theme cannot be deleted.'];
    }
    $existing = getTheme($pdo, $key);
    if (!$existing) {
        return ['ok' => false, 'message' => 'Theme "' . $key . '" was not found.'];
    }
    if ((int)$existing['is_protected'] === 1) {
        return ['ok' => false, 'message' => 'Theme "' . $existing['name'] . '" is protected and cannot be deleted.'];
    }
    if (getActiveTheme($pdo) === $key) {
        return ['ok' => false, 'message' => 'Theme "' . $existing['name'] . '" is the active default. Set another theme as default first.'];
    }
    try {
        $stmt = $pdo->prepare("DELETE FROM themes WHERE theme_key = ?;");
        $stmt->execute([$key]);
        $pdo->prepare("DELETE FROM user_settings WHERE setting_key = 'theme' AND setting_value = ?;")->execute([$key]);
        createAuditLog($pdo, (int)($_SESSION['user_id'] ?? 0), 'delete', 'themes', (int)$existing['id'], 'Deleted theme: ' . $existing['name']);
        return ['ok' => true, 'message' => 'Theme "' . $existing['name'] . '" deleted.'];
    } catch (PDOException $e) {
        logError($pdo, 'Delete Theme Error: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Failed to delete the theme.'];
    }
}

function setDefaultTheme(PDO $pdo, string $key): bool
{
    return setActiveTheme($pdo, $key);
}


function getEffectiveTheme(PDO $pdo, ?int $userId): string
{
    if ($userId !== null && getUsersCanChangeTheme($pdo)) {
        $override = getUserTheme($pdo, $userId);
        if ($override !== null && ($override === DEFAULT_THEME_KEY || themeExists($pdo, $override))) {
            return $override;
        }
    }
    return getActiveTheme($pdo);
}

function getUserTheme(PDO $pdo, int $userId): ?string
{
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM user_settings WHERE user_id = ? AND setting_key = 'theme' LIMIT 1;");
        $stmt->execute([$userId]);
        $v = $stmt->fetchColumn();
        return $v === false ? null : (string)$v;
    } catch (PDOException $e) {
        return null;
    }
}

function setUserTheme(PDO $pdo, int $userId, string $key): bool
{
    theming_ensure_schema($pdo);
    if ($key !== DEFAULT_THEME_KEY && !themeExists($pdo, $key)) {
        return false;
    }
    try {
        $stmt = $pdo->prepare("INSERT OR REPLACE INTO user_settings (user_id, setting_key, setting_value) VALUES (?, 'theme', ?);");
        $stmt->execute([$userId, $key]);
        return true;
    } catch (PDOException $e) {
        logError($pdo, 'Set User Theme Error: ' . $e->getMessage());
        return false;
    }
}

function clearUserTheme(PDO $pdo, int $userId): bool
{
    theming_ensure_schema($pdo);
    try {
        $pdo->prepare("DELETE FROM user_settings WHERE user_id = ? AND setting_key = 'theme';")->execute([$userId]);
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

function getUsersCanChangeTheme(PDO $pdo): bool
{
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'users_can_change_theme';");
        $stmt->execute();
        $v = $stmt->fetchColumn();
        return $v === '1';
    } catch (PDOException $e) {
        return false;
    }
}

function setUsersCanChangeTheme(PDO $pdo, bool $on): bool
{
    theming_ensure_schema($pdo);
    try {
        $stmt = $pdo->prepare("INSERT OR REPLACE INTO system_settings (setting_key, setting_value) VALUES ('users_can_change_theme', ?);");
        $stmt->execute([$on ? '1' : '0']);
        return true;
    } catch (PDOException $e) {
        logError($pdo, 'Set Users Can Change Theme Error: ' . $e->getMessage());
        return false;
    }
}


function validateThemeTokenSet(array $tokens): array
{
    $errors = [];
    $sanitized = [];
    foreach ($tokens as $name => $value) {
        $name = (string)$name;
        $value = is_string($value) ? $value : (string)$value;
        if (!isset(THEME_TOKEN_SCHEMA[$name])) {
            $errors[] = 'unknown token "' . $name . '"';
            continue;
        }
        $clean = sanitizeThemeValue($value);
        if ($clean === '') {
            continue;
        }
        $type = THEME_TOKEN_SCHEMA[$name];
        if ($type === 'color' && !isValidColor($clean)) {
            $errors[] = '"' . $name . '" is not a valid color (use #hex or rgb())';
            continue;
        }
        $sanitized[$name] = $clean;
    }
    return ['ok' => empty($errors), 'errors' => $errors, 'sanitized' => $sanitized];
}

function sanitizeThemeValue(string $value): string
{
    return trim(preg_replace('/[\x00-\x1F\x7F;{}<>\\\\"\']/', '', $value));
}

function isValidColor(string $value): bool
{
    if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $value)) {
        return true;
    }
    if (preg_match('/^(rgba?|hsla?)\([^()]*\)$/i', $value)) {
        return true;
    }
    return false;
}

function themeVarsString(array $tokenSet): string
{
    $pairs = [];
    foreach (THEME_TOKEN_SCHEMA as $name => $type) {
        if (array_key_exists($name, $tokenSet) && $tokenSet[$name] !== '' && $tokenSet[$name] !== null) {
            $pairs[] = $name . ':' . $tokenSet[$name];
        }
    }
    return implode(';', $pairs);
}

function themeTokenCss(PDO $pdo, string $key): string
{
    if ($key === DEFAULT_THEME_KEY) {
        return '';
    }
    $t = getTheme($pdo, $key);
    if (!$t || empty($t['token_set'])) {
        return '';
    }
    $vars = themeVarsString($t['token_set']);
    if ($vars === '') {
        return '';
    }
    return ':root[data-theme="' . $key . '"]{' . $vars . '}';
}

function themeInlineVars(PDO $pdo, string $key): string
{
    if ($key === DEFAULT_THEME_KEY) {
        return themeVarsString(DEFAULT_THEME_TOKENS);
    }
    $t = getTheme($pdo, $key);
    if (!$t) {
        return themeVarsString(DEFAULT_THEME_TOKENS);
    }
    return themeVarsString($t['token_set']);
}

function renderThemeMockup(string $vars, string $label, string $size = 'card', string $id = '', string $dataDefault = ''): void
{
    $cls = $size === 'large' ? 'theme-mockup theme-mockup-lg' : 'theme-mockup';
    $idAttr = $id !== '' ? ' id="' . $id . '"' : '';
    $dataAttr = $dataDefault !== '' ? ' data-default="' . $dataDefault . '"' : '';
    ?>
    <div class="<?php echo $cls; ?>"<?php echo $idAttr; ?><?php echo $dataAttr; ?> style="<?php echo $vars; ?>">
        <div class="tm-nav">
            <span class="tm-navlink">Dashboard</span>
            <span class="tm-navlink">Accounting</span>
            <span class="tm-navlink">VAT</span>
            <span class="tm-navlink">Reports</span>
        </div>
        <div class="tm-body">
            <div class="tm-heading"><?php echo htmlspecialchars($label); ?></div>
            <table class="tm-table">
                <tr class="tm-th"><td>Account</td><td>Debit</td><td>Credit</td></tr>
                <tr class="tm-td"><td>Cash &amp; Bank</td><td>1,250.00</td><td>&mdash;</td></tr>
                <tr class="tm-td tm-alt"><td>Service Revenue</td><td>&mdash;</td><td>3,400.00</td></tr>
            </table>
            <div class="tm-accounts">
                <span class="tm-acct"><i class="tm-dot" style="background: var(--color-account-asset);"></i>Asset</span>
                <span class="tm-acct"><i class="tm-dot" style="background: var(--color-account-liability);"></i>Liability</span>
                <span class="tm-acct"><i class="tm-dot" style="background: var(--color-account-equity);"></i>Equity</span>
                <span class="tm-acct"><i class="tm-dot" style="background: var(--color-account-revenue);"></i>Revenue</span>
                <span class="tm-acct"><i class="tm-dot" style="background: var(--color-account-expense);"></i>Expense</span>
                <span class="tm-acct"><i class="tm-dot" style="background: var(--color-account-default);"></i>Default</span>
            </div>
            <div class="tm-status">
                <span class="tm-status-badge" style="background: var(--color-status-open);">Open</span>
                <span class="tm-status-badge" style="background: var(--color-status-closed);">Closed</span>
                <span class="tm-status-badge" style="background: var(--color-accent);">Accent</span>
                <span class="tm-status-badge" style="background: var(--color-info);">Info</span>
            </div>
            <div class="tm-buttons">
                <span class="tm-btn tm-btn-primary">Save</span>
                <span class="tm-btn tm-btn-success">Edit</span>
                <span class="tm-btn tm-btn-danger">Delete</span>
            </div>
            <div class="tm-alert">Warning: this period closes soon.</div>
            <div class="tm-field">
                <span class="tm-field-label">Description</span>
                <span class="tm-field-input">Monthly services</span>
            </div>
            <div class="tm-chips">
                <span class="tm-chip">This month</span>
                <span class="tm-chip">Q1</span>
            </div>
        </div>
        <div class="tm-footer">KWELIE Accounting</div>
    </div>
    <?php
}


function decodeThemeTokenSet(string $json): array
{
    if ($json === '') {
        return [];
    }
    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : [];
}

function encodeThemeTokenSet(array $tokenSet): string
{
    $obj = empty($tokenSet) ? (object)[] : (object)$tokenSet;
    return json_encode($obj, JSON_UNESCAPED_SLASHES);
}

function themeSlug(string $name): string
{
    $slug = strtolower(trim($name));
    $slug = preg_replace('/[^a-z0-9]+/', '_', $slug);
    $slug = trim($slug, '_');
    return $slug;
}