<?php

require_once CORE_PATH . 'system_settings.php';

if (!function_exists('documents_ensure_schema')) {
    function documents_ensure_schema(PDO $pdo): void
    {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS documents (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                file_name TEXT NOT NULL,
                original_name TEXT NOT NULL,
                mime_type TEXT NOT NULL,
                file_size INTEGER NOT NULL DEFAULT 0,
                entity_type TEXT,
                entity_id TEXT,
                notes TEXT,
                uploaded_by INTEGER,
                is_deleted INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (uploaded_by) REFERENCES users(id)
            );");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_documents_entity ON documents(entity_type, entity_id);");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_documents_unassigned ON documents(is_deleted, entity_type);");

            $pdo->exec("INSERT INTO roles (name, is_system) SELECT 'documents_view', 1 WHERE NOT EXISTS (SELECT 1 FROM roles WHERE name = 'documents_view');");
            $pdo->exec("INSERT INTO roles (name, is_system) SELECT 'documents_add', 1 WHERE NOT EXISTS (SELECT 1 FROM roles WHERE name = 'documents_add');");
            $pdo->exec("INSERT INTO roles (name, is_system) SELECT 'documents_delete', 1 WHERE NOT EXISTS (SELECT 1 FROM roles WHERE name = 'documents_delete');");

            $pdo->exec("INSERT INTO menu_items (name, url, parent_id, order_num, is_dropdown, is_visible, is_system, required_role)
                SELECT 'Documents', 'documents.php', 2, 6, 0, 1, 1, 'documents_view'
                WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE url = 'documents.php' AND parent_id = 2);");

            $pdo->exec("INSERT OR IGNORE INTO system_settings (setting_key, setting_value) VALUES ('max_document_upload_mb', '10');");
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('document_entity_registry')) {
    function document_entity_registry(): array
    {
        static $registry = null;
        static $hadHooks = false;
        if ($registry !== null && $hadHooks) {
            return $registry;
        }
        $core = [
            'transaction'   => ['label' => 'Transaction', 'core' => true],
            'journal_entry' => ['label' => 'Journal Entry', 'core' => true],
            'account'       => ['label' => 'Account', 'core' => true],
        ];
        $hs = class_exists('AppServices') ? AppServices::get('hooks') : null;
        if (!$hs) {
            return $core;
        }
        $hadHooks = true;
        try {
            $ctx = $hs->dispatch_gather('DOCUMENT_ENTITY_TYPES', ['types' => []]);
            foreach (($ctx['types'] ?? []) as $desc) {
                if (is_array($desc) && !empty($desc['type'])) {
                    $core[$desc['type']] = $desc;
                }
            }
        } catch (Throwable $e) {
        }
        $registry = $core;
        return $registry;
    }
}

if (!function_exists('document_allowed_entity_types')) {
    function document_allowed_entity_types(): array
    {
        return array_keys(document_entity_registry());
    }
}

if (!function_exists('document_module_handler')) {
    function document_module_handler(string $entityType): ?array
    {
        $reg = document_entity_registry();
        return $reg[$entityType] ?? null;
    }
}

if (!function_exists('document_entity_type_for_je')) {
    function document_entity_type_for_je(PDO $pdo, array $je): string
    {
        $moduleId = (int)($je['module_id'] ?? 0);
        if ($moduleId <= 0) {
            return 'journal_entry';
        }
        $path = null;
        try {
            $stmt = $pdo->prepare("SELECT path FROM modules WHERE id = ?");
            $stmt->execute([$moduleId]);
            $fetched = $stmt->fetchColumn();
            $path = ($fetched === false) ? null : (string)$fetched;
        } catch (Throwable $e) {
            $path = null;
        }
        if ($path === null) {
            return 'journal_entry';
        }
        foreach (document_entity_registry() as $type => $def) {
            if (!empty($def['module_path']) && $def['module_path'] === $path) {
                return $type;
            }
        }
        return 'journal_entry';
    }
}

if (!function_exists('document_allowed_mimes')) {
    function document_allowed_mimes(): array
    {
        return ['application/pdf', 'image/jpeg', 'image/png'];
    }
}

if (!function_exists('document_mime_to_ext')) {
    function document_mime_to_ext(string $mime): string
    {
        switch ($mime) {
            case 'application/pdf': return 'pdf';
            case 'image/jpeg':      return 'jpg';
            case 'image/png':       return 'png';
            default:                return '';
        }
    }
}

if (!function_exists('document_max_upload_bytes')) {
    function document_max_upload_bytes(PDO $pdo): int
    {
        $mb = (int)setting_get($pdo, 'max_document_upload_mb', '10');
        if ($mb < 1) {
            $mb = 1;
        }
        if ($mb > 100) {
            $mb = 100;
        }
        return $mb * 1048576;
    }
}

if (!function_exists('documents_ensure_upload_dir')) {
    function documents_ensure_upload_dir(): ?string
    {
        $dir = UPLOADS_PATH;
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
                return null;
            }
        }
        return is_writable($dir) ? $dir : null;
    }
}

if (!function_exists('document_generate_name')) {
    function document_generate_name(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $h = bin2hex($b);
        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20, 12);
    }
}

if (!function_exists('document_validate_upload')) {
    function document_validate_upload(array $file, int $maxBytes): array
    {
        $tmp = $file['tmp_name'] ?? '';
        $size = (int)($file['size'] ?? 0);
        $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;

        if ($err !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'err' => 'Upload failed (error code ' . (int)$err . ').', 'mime' => '', 'ext' => ''];
        }
        if ($size <= 0) {
            return ['ok' => false, 'err' => 'Empty file.', 'mime' => '', 'ext' => ''];
        }
        if ($size > $maxBytes) {
            return ['ok' => false, 'err' => 'File exceeds the ' . round($maxBytes / 1048576, 1) . ' MB limit.', 'mime' => '', 'ext' => ''];
        }
        if (!is_string($tmp) || $tmp === '' || !file_exists($tmp)) {
            return ['ok' => false, 'err' => 'Upload lost.', 'mime' => '', 'ext' => ''];
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string)finfo_file($finfo, $tmp) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        if (!in_array($mime, document_allowed_mimes(), true)) {
            return ['ok' => false, 'err' => 'File type not allowed (PDF, JPEG, PNG only).', 'mime' => $mime, 'ext' => ''];
        }
        return ['ok' => true, 'err' => '', 'mime' => $mime, 'ext' => document_mime_to_ext($mime)];
    }
}

if (!function_exists('document_entity_exists')) {
    function document_entity_exists(PDO $pdo, string $entityType, string $entityId): bool
    {
        if ($entityId === '') {
            return false;
        }
        try {
            switch ($entityType) {
                case 'transaction':
                    $stmt = $pdo->prepare("SELECT id FROM transactions WHERE id = ? AND is_deleted = 0");
                    $stmt->execute([(int)$entityId]);
                    return (bool)$stmt->fetchColumn();
                case 'journal_entry':
                    $stmt = $pdo->prepare("SELECT id FROM journal_entries WHERE id = ? AND is_deleted = 0");
                    $stmt->execute([(int)$entityId]);
                    return (bool)$stmt->fetchColumn();
                case 'account':
                    $stmt = $pdo->prepare("SELECT code FROM accounts WHERE code = ?");
                    $stmt->execute([$entityId]);
                    return (bool)$stmt->fetchColumn();
                default:
                    $h = document_module_handler($entityType);
                    if ($h && !empty($h['handler_file']) && file_exists($h['handler_file'])) {
                        require_once $h['handler_file'];
                        $fn = $h['exists_fn'] ?? null;
                        if ($fn && function_exists($fn)) {
                            return (bool)$fn($pdo, $entityId);
                        }
                    }
                    return false;
            }
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('document_entity_label')) {
    function document_entity_label(PDO $pdo, string $entityType, string $entityId): string
    {
        try {
            switch ($entityType) {
                case 'transaction':
                    $stmt = $pdo->prepare("SELECT description FROM transactions WHERE id = ?");
                    $stmt->execute([(int)$entityId]);
                    $d = $stmt->fetchColumn();
                    return 'Transaction #' . $entityId . (($d !== false && $d !== '') ? ' — ' . $d : '');
                case 'journal_entry':
                    $stmt = $pdo->prepare("SELECT description FROM journal_entries WHERE id = ?");
                    $stmt->execute([(int)$entityId]);
                    $d = $stmt->fetchColumn();
                    return 'Journal Entry #' . $entityId . (($d !== false && $d !== '') ? ' — ' . $d : '');
                case 'account':
                    $stmt = $pdo->prepare("SELECT name FROM accounts WHERE code = ?");
                    $stmt->execute([$entityId]);
                    $n = $stmt->fetchColumn();
                    return 'Account ' . $entityId . (($n !== false && $n !== '') ? ' — ' . $n : '');
                default:
                    $h = document_module_handler($entityType);
                    if ($h && !empty($h['handler_file']) && file_exists($h['handler_file'])) {
                        require_once $h['handler_file'];
                        $fn = $h['label_fn'] ?? null;
                        if ($fn && function_exists($fn)) {
                            return (string)$fn($pdo, $entityId);
                        }
                    }
                    return $entityType . ' ' . $entityId;
            }
        } catch (Throwable $e) {
            return $entityType . ' ' . $entityId;
        }
    }
}

if (!function_exists('document_entity_options')) {
    function document_entity_options(PDO $pdo, string $type, string $search, string $startDate, string $endDate, int $limit = 200): array
    {
        $rows = [];
        $search = trim($search);
        $limit = max(1, min(500, $limit));
        try {
            switch ($type) {
                case 'transaction':
                    $where = ['t.is_deleted = 0'];
                    $params = [];
                    if ($search !== '') {
                        $where[] = '(t.description LIKE :s1 OR CAST(t.id AS TEXT) LIKE :s2)';
                        $params[':s1'] = '%' . $search . '%';
                        $params[':s2'] = '%' . $search . '%';
                    }
                    if ($startDate !== '' && $endDate !== '') {
                        $where[] = 'date(t.transaction_date) BETWEEN :d1 AND :d2';
                        $params[':d1'] = $startDate;
                        $params[':d2'] = $endDate;
                    } elseif ($startDate !== '') {
                        $where[] = 'date(t.transaction_date) >= :d1';
                        $params[':d1'] = $startDate;
                    } elseif ($endDate !== '') {
                        $where[] = 'date(t.transaction_date) <= :d2';
                        $params[':d2'] = $endDate;
                    }
                    $sql = "SELECT t.id, t.description, t.transaction_date, t.amount
                            FROM transactions t
                            WHERE " . implode(' AND ', $where) . "
                            ORDER BY t.transaction_date DESC, t.id DESC
                            LIMIT " . $limit;
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                        $desc = trim((string)$r['description']);
                        $rows[] = [
                            'id' => (string)$r['id'],
                            'label' => 'Transaction #' . $r['id'] . ($desc !== '' ? ' — ' . $desc : ''),
                            'meta' => $r['transaction_date'] . ' · ' . number_format((float)$r['amount'], 2),
                        ];
                    }
                    break;

                case 'journal_entry':
                    $where = ['je.is_deleted = 0'];
                    $params = [];
                    if ($search !== '') {
                        $where[] = '(je.description LIKE :s1 OR CAST(je.id AS TEXT) LIKE :s2)';
                        $params[':s1'] = '%' . $search . '%';
                        $params[':s2'] = '%' . $search . '%';
                    }
                    if ($startDate !== '' && $endDate !== '') {
                        $where[] = 'date(je.date) BETWEEN :d1 AND :d2';
                        $params[':d1'] = $startDate;
                        $params[':d2'] = $endDate;
                    } elseif ($startDate !== '') {
                        $where[] = 'date(je.date) >= :d1';
                        $params[':d1'] = $startDate;
                    } elseif ($endDate !== '') {
                        $where[] = 'date(je.date) <= :d2';
                        $params[':d2'] = $endDate;
                    }
                    $sql = "SELECT je.id, je.description, je.date
                            FROM journal_entries je
                            WHERE " . implode(' AND ', $where) . "
                            ORDER BY je.date DESC, je.id DESC
                            LIMIT " . $limit;
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                        $desc = trim((string)$r['description']);
                        $rows[] = [
                            'id' => (string)$r['id'],
                            'label' => 'Journal Entry #' . $r['id'] . ($desc !== '' ? ' — ' . $desc : ''),
                            'meta' => (string)$r['date'],
                        ];
                    }
                    break;

                case 'account':
                    $where = ['1=1'];
                    $params = [];
                    if ($search !== '') {
                        $where[] = '(a.name LIKE :s1 OR a.code LIKE :s2)';
                        $params[':s1'] = '%' . $search . '%';
                        $params[':s2'] = '%' . $search . '%';
                    }
                    $sql = "SELECT a.code, a.name, a.account_type
                            FROM accounts a
                            WHERE " . implode(' AND ', $where) . "
                            ORDER BY a.code
                            LIMIT " . $limit;
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                        $rows[] = [
                            'id' => (string)$r['code'],
                            'label' => $r['code'] . ' — ' . $r['name'],
                            'meta' => (string)$r['account_type'],
                        ];
                    }
                    break;

                default:
                    $h = document_module_handler($type);
                    if ($h && !empty($h['handler_file']) && file_exists($h['handler_file'])) {
                        require_once $h['handler_file'];
                        $fn = $h['options_fn'] ?? null;
                        if ($fn && function_exists($fn)) {
                            $moduleRows = $fn($pdo, $search, $startDate, $endDate, $limit);
                            if (is_array($moduleRows)) {
                                $rows = $moduleRows;
                            }
                        }
                    }
                    break;
            }
        } catch (Throwable $e) {
        }
        return $rows;
    }
}

if (!function_exists('document_entity_options_html')) {
    function document_entity_options_html(array $options, string $selectedId, string $type = ''): string
    {
        if (empty($options)) {
            $reg = document_entity_registry();
            if ($type !== '' && isset($reg[$type]) && empty($reg[$type]['core'])) {
                $label = strtolower($reg[$type]['label'] ?? $type) . 's';
            } else {
                $label = ($type === 'journal_entry') ? 'journal entries' : (($type !== '' ? $type . 's' : 'matches'));
            }
            return '<div class="entity-list-empty">No ' . htmlspecialchars($label) . ' match your filters.</div>';
        }
        $html = '<ul class="entity-list">';
        foreach ($options as $o) {
            $sel = ($o['id'] === $selectedId && $selectedId !== '') ? ' selected' : '';
            $html .= '<li class="entity-option' . $sel . '" data-id="' . htmlspecialchars($o['id']) . '" tabindex="0" role="option" aria-selected="' . ($sel !== '' ? 'true' : 'false') . '">';
            $html .= '<span class="entity-option-label">' . htmlspecialchars($o['label']) . '</span>';
            if (!empty($o['meta'])) {
                $html .= '<span class="entity-option-meta">' . htmlspecialchars($o['meta']) . '</span>';
            }
            $html .= '</li>';
        }
        $html .= '</ul>';
        return $html;
    }
}

if (!function_exists('document_entity_picker_html')) {
    function document_entity_picker_html(PDO $pdo, string $selectedType, string $selectedId, string $search = '', string $start = '', string $end = ''): string
    {
        $types = document_allowed_entity_types();
        if ($selectedType !== '' && !in_array($selectedType, $types, true)) {
            $selectedType = '';
        }
        $options = ($selectedType !== '') ? document_entity_options($pdo, $selectedType, $search, $start, $end) : [];

        $html = '<div class="entity-picker">';
        $html .= '<div class="picker-controls" id="picker-controls">';
        $html .= '<input type="hidden" name="entity_id" id="picker-entity-id" value="' . htmlspecialchars($selectedId) . '">';

        $html .= '<div class="picker-field">';
        $html .= '<label for="picker-type">Entity type</label>';
        $html .= '<select name="entity_type" id="picker-type" hx-get="entity_options.php" hx-include="#picker-controls" hx-trigger="change" hx-target="#picker-list" hx-swap="innerHTML">';
        $html .= '<option value=""' . ($selectedType === '' ? ' selected' : '') . '>— None —</option>';
        $reg = document_entity_registry();
        foreach ($types as $t) {
            $sel = ($t === $selectedType) ? ' selected' : '';
            $label = $reg[$t]['label'] ?? ucfirst($t);
            $html .= '<option value="' . htmlspecialchars($t) . '"' . $sel . '>' . htmlspecialchars($label) . '</option>';
        }
        $html .= '</select>';
        $html .= '</div>';

        $html .= '<div class="picker-field">';
        $html .= '<label for="picker-search">Search</label>';
        $html .= '<input type="text" name="picker_search" id="picker-search" value="' . htmlspecialchars($search) . '" placeholder="Search name or #…">';
        $html .= '</div>';

        $html .= '<div class="picker-field picker-date-field">';
        $html .= '<label for="picker-start">From</label>';
        $html .= '<input type="date" name="picker_start" id="picker-start" value="' . htmlspecialchars($start) . '">';
        $html .= '</div>';
        $html .= '<div class="picker-field picker-date-field">';
        $html .= '<label for="picker-end">To</label>';
        $html .= '<input type="date" name="picker_end" id="picker-end" value="' . htmlspecialchars($end) . '">';
        $html .= '</div>';

        $html .= '<div class="picker-field picker-search-btn">';
        $html .= '<button type="button" class="button-sm" id="picker-search-btn" hx-get="entity_options.php" hx-include="#picker-controls" hx-target="#picker-list" hx-swap="innerHTML">Search</button>';
        $html .= '</div>';

        $html .= '</div>';
        $html .= '<div id="picker-list" class="entity-list-wrap" role="listbox" aria-label="Choose an entity">';
        if ($selectedType === '') {
            $html .= '<div class="entity-list-empty">Select an entity type to browse its list, or leave as None.</div>';
        } else {
            $html .= document_entity_options_html($options, $selectedId, $selectedType);
        }
        $html .= '</div>';
        $html .= '</div>';
        return $html;
    }
}

if (!function_exists('document_upload')) {
    function document_upload(PDO $pdo, int $userId, array $file, ?string $entityType, ?string $entityId, ?string $notes): array
    {
        $dir = documents_ensure_upload_dir();
        if ($dir === null) {
            return ['ok' => false, 'id' => 0, 'error' => 'The upload directory is not writable.'];
        }

        $v = document_validate_upload($file, document_max_upload_bytes($pdo));
        if (!$v['ok']) {
            return ['ok' => false, 'id' => 0, 'error' => $v['err']];
        }

        $quota = function_exists('saasQuota') ? saasQuota() : null;
        if ($quota !== null) {
            $quotaBytes = (int)($quota['space_mb'] ?? 0) * 1048576;
            if ($quotaBytes > 0) {
                $usedBytes = function_exists('saasDataDirBytes') ? saasDataDirBytes() : 0;
                $newSize = (int)($file['size'] ?? 0);
                if ($usedBytes + $newSize > $quotaBytes) {
                    return ['ok' => false, 'id' => 0, 'error' => 'Storage quota exceeded. Contact your KWELIE administrator to upgrade.'];
                }
            }
        }

        if ($entityType !== null && $entityType !== '') {
            if (!in_array($entityType, document_allowed_entity_types(), true)) {
                return ['ok' => false, 'id' => 0, 'error' => 'Invalid entity type.'];
            }
            if ($entityId === null || $entityId === '') {
                return ['ok' => false, 'id' => 0, 'error' => 'Please select an entity from the list.'];
            }
            if (!document_entity_exists($pdo, $entityType, $entityId)) {
                return ['ok' => false, 'id' => 0, 'error' => 'That entity does not exist (it may have been deleted).'];
            }
        } else {
            $entityType = null;
            $entityId = null;
        }

        $storedName = document_generate_name() . '.' . $v['ext'];
        $abs = $dir . $storedName;
        $tmp = (string)($file['tmp_name'] ?? '');

        if (is_uploaded_file($tmp)) {
            if (!move_uploaded_file($tmp, $abs)) {
                return ['ok' => false, 'id' => 0, 'error' => 'Could not store the file.'];
            }
        } elseif (!@copy($tmp, $abs)) {
            return ['ok' => false, 'id' => 0, 'error' => 'Could not store the file.'];
        }

        try {
            $stmt = $pdo->prepare("INSERT INTO documents (file_name, original_name, mime_type, file_size, entity_type, entity_id, notes, uploaded_by, is_deleted, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, CURRENT_TIMESTAMP)");
            $stmt->execute([
                $storedName,
                (string)($file['name'] ?? 'upload'),
                $v['mime'],
                (int)($file['size'] ?? 0),
                $entityType,
                $entityId,
                ($notes !== null && trim($notes) !== '') ? trim($notes) : null,
                $userId,
            ]);
            return ['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'error' => ''];
        } catch (Throwable $e) {
            @unlink($abs);
            return ['ok' => false, 'id' => 0, 'error' => 'Could not save the document record.'];
        }
    }
}

if (!function_exists('document_get')) {
    function document_get(PDO $pdo, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $stmt = $pdo->prepare("SELECT * FROM documents WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('document_list_for_entity')) {
    function document_list_for_entity(PDO $pdo, string $entityType, string $entityId): array
    {
        $stmt = $pdo->prepare("SELECT * FROM documents WHERE entity_type = ? AND entity_id = ? AND is_deleted = 0 ORDER BY created_at DESC, id DESC");
        $stmt->execute([$entityType, $entityId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('document_list_unassigned')) {
    function document_list_unassigned(PDO $pdo): array
    {
        $stmt = $pdo->query("SELECT * FROM documents WHERE entity_type IS NULL AND is_deleted = 0 ORDER BY created_at DESC, id DESC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('document_assign')) {
    function document_assign(PDO $pdo, int $id, string $entityType, string $entityId): array
    {
        $doc = document_get($pdo, $id);
        if (!$doc) {
            return ['ok' => false, 'error' => 'Document not found.'];
        }
        if (!in_array($entityType, document_allowed_entity_types(), true)) {
            return ['ok' => false, 'error' => 'Invalid entity type.'];
        }
        if ($entityId === '') {
            return ['ok' => false, 'error' => 'Please select an entity from the list.'];
        }
        if (!document_entity_exists($pdo, $entityType, $entityId)) {
            return ['ok' => false, 'error' => 'That entity does not exist (it may have been deleted).'];
        }
        $stmt = $pdo->prepare("UPDATE documents SET entity_type = ?, entity_id = ? WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$entityType, $entityId, $id]);
        return ['ok' => true, 'error' => ''];
    }
}

if (!function_exists('document_unassign')) {
    function document_unassign(PDO $pdo, int $id): bool
    {
        $stmt = $pdo->prepare("UPDATE documents SET entity_type = NULL, entity_id = NULL WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }
}

if (!function_exists('document_delete')) {
    function document_delete(PDO $pdo, int $id): bool
    {
        $stmt = $pdo->prepare("UPDATE documents SET is_deleted = 1 WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }
}

if (!function_exists('document_abs_path')) {
    function document_abs_path(array $doc): string
    {
        return UPLOADS_PATH . (string)$doc['file_name'];
    }
}

if (!function_exists('document_stream')) {
    function document_stream(PDO $pdo, int $id): bool
    {
        $doc = document_get($pdo, $id);
        if (!$doc) {
            return false;
        }
        $abs = document_abs_path($doc);
        if (!is_file($abs)) {
            return false;
        }
        $base = realpath(UPLOADS_PATH);
        $real = realpath($abs);
        if ($base === false || $real === false) {
            return false;
        }
        if (strpos($real, $base . DIRECTORY_SEPARATOR) !== 0) {
            return false;
        }
        $safeName = preg_replace('/[^\w.\-]/', '_', (string)$doc['original_name']);
        header('Content-Type: ' . $doc['mime_type']);
        header('Content-Length: ' . (int)$doc['file_size']);
        header('Content-Disposition: inline; filename="' . $safeName . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=0, no-store');
        readfile($real);
        return true;
    }
}

if (!function_exists('document_format_size')) {
    function document_format_size(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return round($bytes / 1048576, 1) . ' MB';
    }
}