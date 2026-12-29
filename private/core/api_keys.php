<?php

require_once CORE_PATH . 'api_auth.php';

function api_available_scopes(): array {
    return [
        ['name' => 'accounts:read',     'label' => 'Accounts — read'],
        ['name' => 'accounts:write',    'label' => 'Accounts — write'],
        ['name' => 'journal:read',      'label' => 'Journal entries — read'],
        ['name' => 'journal:write',     'label' => 'Journal entries — write'],
        ['name' => 'transactions:read', 'label' => 'Transactions — read'],
        ['name' => 'transactions:write','label' => 'Transactions — write'],
        ['name' => 'reports:read',      'label' => 'Financial reports — read'],
        ['name' => 'vat:read',          'label' => 'VAT periods & rates — read'],
        ['name' => 'vat:write',         'label' => 'VAT periods & rates — write'],
        ['name' => 'periods:read',      'label' => 'Financial periods — read'],
        ['name' => 'periods:write',     'label' => 'Financial periods — write'],
        ['name' => 'modules:read',      'label' => 'Module actions — read (discovery + read actions)'],
        ['name' => 'modules:write',     'label' => 'Module actions — write (destructive actions)'],
        ['name' => 'admin',             'label' => 'Admin (wildcard — bypasses all scope checks)'],
    ];
}

function api_normalize_scopes(array $scopes): array {
    $valid = array_column(api_available_scopes(), 'name');
    $out = [];
    foreach ($scopes as $s) {
        if (is_string($s) && in_array($s, $valid, true) && !in_array($s, $out, true)) {
            $out[] = $s;
        }
    }
    return $out;
}

function api_create_key(PDO $pdo, string $name, int $userId, array $scopes, int $rateLimitPerMin = 60, ?string $expiresAt = null, ?int $createdBy = null): array {
    $name = trim($name);
    if ($name === '' || strlen($name) > 100) {
        return ['ok' => false, 'message' => 'A key name (1–100 chars) is required.'];
    }
    if ($userId <= 0) {
        return ['ok' => false, 'message' => 'A mapped user is required.'];
    }
    $user = getUser($pdo, $userId);
    if (!$user || (int)($user['is_deleted'] ?? 1) === 1 || (int)($user['is_auth'] ?? 0) !== 1) {
        return ['ok' => false, 'message' => 'Mapped user is invalid, deleted, or not auth-eligible.'];
    }
    $scopes = api_normalize_scopes($scopes);
    if (empty($scopes)) {
        return ['ok' => false, 'message' => 'At least one scope is required.'];
    }
    if ($rateLimitPerMin < 1 || $rateLimitPerMin > 10000) {
        return ['ok' => false, 'message' => 'Rate limit must be between 1 and 10000 requests/minute.'];
    }
    if ($expiresAt !== null && $expiresAt !== '') {
        $expiresAt = trim($expiresAt);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $expiresAt)) {
            return ['ok' => false, 'message' => 'Expires-at must be a date (YYYY-MM-DD) or datetime.'];
        }
        if (strtotime($expiresAt) <= time()) {
            return ['ok' => false, 'message' => 'Expires-at must be in the future.'];
        }
    } else {
        $expiresAt = null;
    }

    $key = bin2hex(random_bytes(32));
    $prefix = substr($key, 0, 8);
    $hash = hash('sha256', $key);

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO api_keys
                (name, key_prefix, key_hash, user_id, scopes, is_active, is_deleted, rate_limit_per_min, expires_at, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, 0, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)"
        );
        $stmt->execute([
            $name, $prefix, $hash, $userId, json_encode($scopes, JSON_UNESCAPED_SLASHES),
            $rateLimitPerMin, $expiresAt, $createdBy ?? $userId,
        ]);
        return ['ok' => true, 'key' => $key, 'id' => (int)$pdo->lastInsertId(), 'prefix' => $prefix];
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => 'Failed to create key: ' . $e->getMessage()];
    }
}

function api_list_keys(PDO $pdo): array {
    try {
        $stmt = $pdo->query(
            "SELECT k.id, k.name, k.key_prefix, k.user_id, u.username, k.scopes, k.is_active,
                    k.rate_limit_per_min, k.last_used_at, k.expires_at, k.revoked_at, k.created_at, k.created_by
               FROM api_keys k
               LEFT JOIN users u ON k.user_id = u.id
              WHERE k.is_deleted = 0
              ORDER BY k.id DESC"
        );
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function api_get_key(PDO $pdo, int $id): ?array {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, name, key_prefix, user_id, scopes, is_active, rate_limit_per_min,
                    last_used_at, expires_at, revoked_at, created_at, created_by
               FROM api_keys WHERE id = ? AND is_deleted = 0"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function api_revoke_key(PDO $pdo, int $id): bool {
    try {
        $stmt = $pdo->prepare(
            "UPDATE api_keys SET is_active = 0, revoked_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
              WHERE id = ? AND is_deleted = 0 AND is_active = 1"
        );
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function api_rotate_key(PDO $pdo, int $id, ?int $createdBy = null): array {
    try {
        $stmt = $pdo->prepare("SELECT name, user_id, scopes, rate_limit_per_min, expires_at FROM api_keys WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$id]);
        $old = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$old) {
            return ['ok' => false, 'message' => 'Key not found.'];
        }
        $pdo->prepare("UPDATE api_keys SET is_active = 0, revoked_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$id]);
        $scopes = json_decode((string)($old['scopes'] ?? '[]'), true);
        if (!is_array($scopes)) {
            $scopes = [];
        }
        return api_create_key(
            $pdo,
            (string)$old['name'],
            (int)$old['user_id'],
            $scopes,
            (int)$old['rate_limit_per_min'],
            ($old['expires_at'] !== null && $old['expires_at'] !== '') ? (string)$old['expires_at'] : null,
            $createdBy
        );
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => 'Failed to rotate key: ' . $e->getMessage()];
    }
}

function api_delete_key(PDO $pdo, int $id): bool {
    try {
        $stmt = $pdo->prepare("UPDATE api_keys SET is_deleted = 1, is_active = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function api_list_active_users(PDO $pdo): array {
    try {
        $stmt = $pdo->query("SELECT id, username, email FROM users WHERE is_deleted = 0 AND is_auth = 1 ORDER BY username ASC");
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function api_count_active_keys(PDO $pdo): int {
    try {
        return (int)$pdo->query("SELECT COUNT(*) FROM api_keys WHERE is_active = 1 AND is_deleted = 0")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}


function api_create_webhook(PDO $pdo, string $name, string $url, string $eventTypes = '', ?string $secret = null, int $isActive = 1, ?int $createdBy = null): int {
    $name = trim($name);
    $url = trim($url);
    if ($name === '' || strlen($name) > 100) {
        return 0;
    }
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) {
        return 0;
    }
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO webhooks (name, url, event_types, secret, is_active, is_deleted, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 0, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)"
        );
        $stmt->execute([$name, $url, $eventTypes, $secret, $isActive ? 1 : 0, $createdBy]);
        return (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        return 0;
    }
}

function api_list_webhooks(PDO $pdo): array {
    try {
        $stmt = $pdo->query("SELECT * FROM webhooks WHERE is_deleted = 0 ORDER BY id DESC");
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function api_update_webhook(PDO $pdo, int $id, string $name, string $url, string $eventTypes, ?string $secret, int $isActive): bool {
    $name = trim($name);
    $url = trim($url);
    if ($name === '' || $url === '' || !filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) {
        return false;
    }
    try {
        $keepSecret = ($secret === null);
        if ($keepSecret) {
            $stmt = $pdo->prepare(
                "UPDATE webhooks SET name = ?, url = ?, event_types = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP
                  WHERE id = ? AND is_deleted = 0"
            );
            $stmt->execute([$name, $url, $eventTypes, $isActive ? 1 : 0, $id]);
        } else {
            $stmt = $pdo->prepare(
                "UPDATE webhooks SET name = ?, url = ?, event_types = ?, secret = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP
                  WHERE id = ? AND is_deleted = 0"
            );
            $stmt->execute([$name, $url, $eventTypes, $secret, $isActive ? 1 : 0, $id]);
        }
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function api_delete_webhook(PDO $pdo, int $id): bool {
    try {
        $stmt = $pdo->prepare("UPDATE webhooks SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}