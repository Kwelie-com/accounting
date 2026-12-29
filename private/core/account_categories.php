<?php

require_once CORE_PATH . 'system_settings.php';

if (!function_exists('account_categories_ensure_schema')) {
    function account_categories_ensure_schema(PDO $pdo): void
    {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS account_categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT NOT NULL,
                label TEXT NOT NULL,
                sort_order INTEGER NOT NULL DEFAULT 0,
                rules_json TEXT NOT NULL DEFAULT '[]',
                user_id INTEGER,
                is_system INTEGER NOT NULL DEFAULT 0
            )");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_account_categories_scope
                ON account_categories (user_id, slug)");

            $count = (int)$pdo->query("SELECT COUNT(*) FROM account_categories")->fetchColumn();
            if ($count === 0) {
                $defaults = [
                    ['slug' => 'bank', 'label' => 'Bank', 'sort_order' => 10, 'rules' => [
                        ['match_type' => 'code_prefix', 'match_value' => '113'],
                        ['match_type' => 'name_like', 'match_value' => 'bank'],
                        ['match_type' => 'name_like', 'match_value' => 'cash'],
                    ]],
                    ['slug' => 'client', 'label' => 'Client', 'sort_order' => 20, 'rules' => [
                        ['match_type' => 'account', 'match_value' => '1120'],
                    ]],
                    ['slug' => 'supplier', 'label' => 'Supplier', 'sort_order' => 30, 'rules' => [
                        ['match_type' => 'account', 'match_value' => '2110'],
                    ]],
                    ['slug' => 'income', 'label' => 'Income', 'sort_order' => 40, 'rules' => [
                        ['match_type' => 'type', 'match_value' => 'revenue'],
                        ['match_type' => 'type', 'match_value' => 'income'],
                    ]],
                    ['slug' => 'expense', 'label' => 'Expenses', 'sort_order' => 50, 'rules' => [
                        ['match_type' => 'type', 'match_value' => 'expense'],
                    ]],
                    ['slug' => 'vat', 'label' => 'VAT', 'sort_order' => 60, 'rules' => [
                        ['match_type' => 'code_prefix', 'match_value' => '212'],
                        ['match_type' => 'name_like', 'match_value' => 'vat'],
                        ['match_type' => 'name_like', 'match_value' => 'tax'],
                    ]],
                ];
                $stmt = $pdo->prepare(
                    "INSERT INTO account_categories (slug, label, sort_order, rules_json, user_id, is_system)
                     VALUES (?, ?, ?, ?, NULL, 1)"
                );
                foreach ($defaults as $d) {
                    $stmt->execute([$d['slug'], $d['label'], $d['sort_order'], json_encode($d['rules'])]);
                }
            }

            $pdo->exec("INSERT INTO menu_items (name, url, parent_id, order_num, is_dropdown, is_visible, is_system, required_role)
                SELECT 'Account Categories', 'my_categories.php', 22, 2, 0, 1, 1, NULL
                WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE url = 'my_categories.php');");
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('getUsersCanCustomizeCategories')) {
    function getUsersCanCustomizeCategories(PDO $pdo): bool
    {
        return setting_get($pdo, 'users_can_customize_categories', '0') === '1';
    }
}

if (!function_exists('categories_rules_summary')) {
    function categories_rules_summary(array $rules): string
    {
        $parts = [];
        foreach ($rules as $r) {
            $t = (string)($r['match_type'] ?? '');
            $v = (string)($r['match_value'] ?? '');
            if ($t === '' || $v === '') { continue; }
            $parts[] = match ($t) {
                'type'        => 'type=' . htmlspecialchars($v),
                'code_prefix' => 'code ' . htmlspecialchars($v) . '…',
                'account'     => 'acct ' . htmlspecialchars($v),
                'name_like'   => 'name ~ ' . htmlspecialchars($v),
                default       => htmlspecialchars($t) . '=' . htmlspecialchars($v),
            };
        }
        return $parts !== [] ? implode('  OR  ', $parts) : '<span class="muted">(no rules — matches nothing)</span>';
    }
}

if (!function_exists('setUsersCanCustomizeCategories')) {
    function setUsersCanCustomizeCategories(PDO $pdo, bool $on): bool
    {
        return setting_set($pdo, 'users_can_customize_categories', $on ? '1' : '0');
    }
}

if (!function_exists('account_subtree_codes')) {
    function account_subtree_codes(PDO $pdo, string $root): array
    {
        if ($root === '') {
            return [];
        }
        try {
            $children = [];
            foreach ($pdo->query("SELECT code, parent FROM accounts")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $p = (string)($row['parent'] ?? '');
                if ($p !== '') {
                    $children[$p][] = (string)$row['code'];
                }
            }
            $codes = [$root];
            $queue = [$root];
            $visited = [$root => true];
            while (!empty($queue)) {
                $cur = array_shift($queue);
                foreach ($children[$cur] ?? [] as $child) {
                    if (!isset($visited[$child])) {
                        $visited[$child] = true;
                        $codes[] = $child;
                        $queue[] = $child;
                    }
                }
            }
            return $codes;
        } catch (Throwable $e) {
            return [$root];
        }
    }
}

if (!function_exists('category_rule_sql')) {
    function category_rule_sql(PDO $pdo, string $type, string $value): string
    {
        switch ($type) {
            case 'type':
                $allowed = ['asset', 'liability', 'equity', 'revenue', 'income', 'expense'];
                $v = strtolower($value);
                if (!in_array($v, $allowed, true)) {
                    return '';
                }
                return "LOWER(a.account_type) = '" . $v . "'";

            case 'code_prefix':
                if (!preg_match('/^[A-Za-z0-9]+$/', $value)) {
                    return '';
                }
                return "a.code LIKE '" . $value . "%'";

            case 'account':
                if (!preg_match('/^[A-Za-z0-9]+$/', $value)) {
                    return '';
                }
                $codes = account_subtree_codes($pdo, $value);
                if (empty($codes)) {
                    return '';
                }
                $quoted = array_map(static function (string $c): string {
                    return "'" . $c . "'";
                }, $codes);
                return 'a.code IN (' . implode(', ', $quoted) . ')';

            case 'name_like':
                $escaped = str_replace(['\\', '%', '_', "'"], ['\\\\', '\\%', '\\_', "''"], $value);
                if ($escaped === '') {
                    return '';
                }
                return "LOWER(a.name) LIKE '%" . $escaped . "%' ESCAPE '\\'";

            default:
                return '';
        }
    }
}

if (!function_exists('category_filter_sql')) {
    function category_filter_sql(PDO $pdo, array $rules): string
    {
        $clauses = [];
        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                continue;
            }
            $clause = category_rule_sql(
                $pdo,
                (string)($rule['match_type'] ?? ''),
                (string)($rule['match_value'] ?? '')
            );
            if ($clause !== '') {
                $clauses[] = $clause;
            }
        }
        if (empty($clauses)) {
            return '';
        }
        return '(' . implode(' OR ', $clauses) . ')';
    }
}

if (!function_exists('listAccountCategories')) {
    function listAccountCategories(PDO $pdo, ?int $userId): array
    {
        account_categories_ensure_schema($pdo);
        try {
            if ($userId === null) {
                $stmt = $pdo->query(
                    "SELECT id, slug, label, sort_order, rules_json, is_system
                     FROM account_categories WHERE user_id IS NULL
                     ORDER BY sort_order, label"
                );
            } else {
                $stmt = $pdo->prepare(
                    "SELECT id, slug, label, sort_order, rules_json, is_system
                     FROM account_categories WHERE user_id = ?
                     ORDER BY sort_order, label"
                );
                $stmt->execute([$userId]);
            }
            $cats = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $row['rules'] = json_decode((string)$row['rules_json'], true);
                if (!is_array($row['rules'])) {
                    $row['rules'] = [];
                }
                $cats[] = $row;
            }
            return $cats;
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('getEffectiveCategories')) {
    function getEffectiveCategories(PDO $pdo, ?int $userId): array
    {
        account_categories_ensure_schema($pdo);
        $useUser = false;
        if ($userId !== null && getUsersCanCustomizeCategories($pdo)) {
            try {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM account_categories WHERE user_id = ?");
                $stmt->execute([$userId]);
                $useUser = ((int)$stmt->fetchColumn()) > 0;
            } catch (Throwable $e) {
                $useUser = false;
            }
        }
        $rows = $useUser
            ? listAccountCategories($pdo, $userId)
            : listAccountCategories($pdo, null);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'slug' => (string)$r['slug'],
                'label' => (string)$r['label'],
                'sort_order' => (int)$r['sort_order'],
                'rules' => $r['rules'],
            ];
        }
        return $out;
    }
}

if (!function_exists('saveAccountCategory')) {
    function saveAccountCategory(PDO $pdo, ?int $userId, string $slug, string $label, int $sortOrder, array $rules, bool $isSystem = false): bool
    {
        account_categories_ensure_schema($pdo);
        $slug = trim($slug);
        $label = trim($label);
        if ($slug === '' || $label === '') {
            return false;
        }
        $rulesJson = json_encode(array_values($rules));
        try {
            if ($userId === null) {
                $stmt = $pdo->prepare("SELECT id FROM account_categories WHERE user_id IS NULL AND slug = ?");
                $stmt->execute([$slug]);
                $existing = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    $upd = $pdo->prepare(
                        "UPDATE account_categories SET label = ?, sort_order = ?, rules_json = ?, is_system = ? WHERE id = ?"
                    );
                    return $upd->execute([$label, $sortOrder, $rulesJson, $isSystem ? 1 : 0, (int)$existing['id']]);
                }
                $ins = $pdo->prepare(
                    "INSERT INTO account_categories (slug, label, sort_order, rules_json, user_id, is_system)
                     VALUES (?, ?, ?, ?, NULL, ?)"
                );
                return $ins->execute([$slug, $label, $sortOrder, $rulesJson, $isSystem ? 1 : 0]);
            }
            $stmt = $pdo->prepare("SELECT id FROM account_categories WHERE user_id = ? AND slug = ?");
            $stmt->execute([$userId, $slug]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $upd = $pdo->prepare(
                    "UPDATE account_categories SET label = ?, sort_order = ?, rules_json = ? WHERE id = ?"
                );
                return $upd->execute([$label, $sortOrder, $rulesJson, (int)$existing['id']]);
            }
            $ins = $pdo->prepare(
                "INSERT INTO account_categories (slug, label, sort_order, rules_json, user_id, is_system)
                 VALUES (?, ?, ?, ?, ?, 0)"
            );
            return $ins->execute([$slug, $label, $sortOrder, $rulesJson, $userId]);
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('deleteAccountCategory')) {
    function deleteAccountCategory(PDO $pdo, ?int $userId, string $slug): bool
    {
        account_categories_ensure_schema($pdo);
        try {
            if ($userId === null) {
                $stmt = $pdo->prepare("DELETE FROM account_categories WHERE user_id IS NULL AND slug = ?");
                $stmt->execute([$slug]);
            } else {
                $stmt = $pdo->prepare("DELETE FROM account_categories WHERE user_id = ? AND slug = ?");
                $stmt->execute([$userId, $slug]);
            }
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('copyDefaultCategoriesToUser')) {
    function copyDefaultCategoriesToUser(PDO $pdo, int $userId): int
    {
        account_categories_ensure_schema($pdo);
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM account_categories WHERE user_id = ?");
            $stmt->execute([$userId]);
            if ((int)$stmt->fetchColumn() > 0) {
                return 0;
            }
            $copied = 0;
            foreach (listAccountCategories($pdo, null) as $cat) {
                if (saveAccountCategory($pdo, $userId, (string)$cat['slug'], (string)$cat['label'], (int)$cat['sort_order'], $cat['rules'])) {
                    $copied++;
                }
            }
            return $copied;
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('resetUserCategoriesToDefaults')) {
    function resetUserCategoriesToDefaults(PDO $pdo, int $userId): bool
    {
        account_categories_ensure_schema($pdo);
        try {
            $stmt = $pdo->prepare("DELETE FROM account_categories WHERE user_id = ?");
            return $stmt->execute([$userId]);
        } catch (Throwable $e) {
            return false;
        }
    }
}