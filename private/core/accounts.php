<?php
require_once(CORE_PATH . 'audit_logs.php');
require_once(CORE_PATH . 'error_handling.php');

function createAccount($pdo,string $code,string $name,string $type,int $userId,string $description = '',?string $parent = null,bool $isSystem = false): bool
{
    try {
        $stmt = $pdo->prepare("INSERT INTO accounts (code, name, description, account_type, parent, is_system) VALUES (?, ?, ?, ?, ?, ?);");
        $stmt->execute([$code, $name, $description, $type, $parent, $isSystem ? 1 : 0]);
        createAuditLog($pdo, $userId, 'create', 'accounts', (int)$code, "Created Account: $name");
        do_action('ACCOUNT_CREATED', ['code' => $code, 'name' => $name, 'type' => $type, 'parent' => $parent]);
        return true;
    } catch (PDOException $e) {
        logError($pdo, 'Create Account Error: ' . $e->getMessage());
        return false;
    }
}

function getAccount($pdo, string $code): array
{
    try {
        $stmt = $pdo->prepare("SELECT * FROM accounts WHERE code = ?;");
        $stmt->execute([$code]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        logError($pdo, 'Get Account Error: ' . $e->getMessage());
        return [];
    }
}
function listAccounts($pdo, array $filters = []): array
{
    try {
        $query = "SELECT * FROM accounts WHERE 1=1";
        $params = [];

        if (isset($filters['account_type'])) {
            $query .= " AND LOWER(account_type) = LOWER(?)";
            $params[] = $filters['account_type'];
        }

        if (isset($filters['is_system'])) {
            $query .= " AND is_system = ?";
            $params[] = $filters['is_system'] ? 1 : 0;
        }

        if (isset($filters['parent'])) {
            $query .= " AND parent = ?";
            $params[] = $filters['parent'];
        }

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        logError($pdo, 'List Accounts Error: ' . $e->getMessage());
        return [];
    }
}

function updateAccount($pdo, string $code, string $name, string $description, int $userId): bool
{
    try {
        $stmt = $pdo->prepare("UPDATE accounts SET name = ?, description = ? WHERE code = ?;");
        $stmt->execute([$name, $description, $code]);

        createAuditLog($pdo, $userId, 'update', 'accounts', (int)$code, "Updated Account: $name");

        return true;
    } catch (PDOException $e) {
        logError($pdo, 'Update Account Error: ' . $e->getMessage());
        return false;
    }
}

function deleteAccount($pdo, string $code, int $userId): bool
{
    try {
        $balance = calculateAccountBalance($pdo, $code);
        if ($balance !== 0.0) {
            return false;
        }
if (do_action('ACCOUNT_BEFORE_DELETE', ['code' => $code]) === false) {
    return false;
}
        $stmt = $pdo->prepare("DELETE FROM accounts WHERE code = ?;");
        $stmt->execute([$code]);
        createAuditLog($pdo, $userId, 'delete', 'accounts', (int)$code, "Deleted Account Code: $code");
        return true;
    } catch (PDOException $e) {
        logError($pdo, 'Delete Account Error: ' . $e->getMessage());
        return false;
    }
}

function calculateAccountBalance($pdo, string $code): float
{
    try {
        $openingExclude = "AND journal_entry_id NOT IN (SELECT id FROM journal_entries WHERE is_opening = 1 AND is_deleted = 0)";
        $stmt = $pdo->prepare("SELECT SUM(amount) as total_debit FROM transactions WHERE debit_account = ? AND is_deleted = 0 " . $openingExclude . ";");
        $stmt->execute([$code]);
        $debits = (float) $stmt->fetchColumn();
        $stmt = $pdo->prepare("SELECT SUM(amount) as total_credit FROM transactions WHERE credit_account = ? AND is_deleted = 0 " . $openingExclude . ";");
        $stmt->execute([$code]);
        $credits = (float) $stmt->fetchColumn();
        $account = getAccount($pdo, $code);
        if ($account) {
            switch (strtolower($account['account_type'])) {
                case 'asset':
                case 'expense':
                    return $debits - $credits;
                case 'liability':
                case 'equity':
                case 'income':
                case 'revenue':
                    return $credits - $debits;
            }
        }
        return 0.0;
    } catch (PDOException $e) {
        logError($pdo, 'Calculate Account Balance Error: ' . $e->getMessage());
        return 0.0;
    }
}


if (!function_exists('account_picker_ensure_schema')) {
    function account_picker_ensure_schema(PDO $pdo): void
    {
        static $ensured = false;
        if ($ensured) {
            return;
        }
        $ensured = true;
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS account_usage (
                user_id INTEGER NOT NULL,
                account_code TEXT NOT NULL,
                last_used_at DATETIME NOT NULL,
                use_count INTEGER NOT NULL DEFAULT 1,
                PRIMARY KEY (user_id, account_code),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (account_code) REFERENCES accounts(code) ON DELETE CASCADE
            );");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_account_usage_user ON account_usage(user_id, last_used_at DESC);");

            $pdo->exec("CREATE TABLE IF NOT EXISTS transaction_templates (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                description TEXT,
                debit_account TEXT,
                credit_account TEXT,
                is_default INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );");

            $count = (int)$pdo->query("SELECT COUNT(*) FROM transaction_templates")->fetchColumn();
            if ($count === 0) {
                $templates = [
                    ['Purchase with Cash', 'Buy something, pay cash', EXPENCE_ACC_CODE, CASH_BANK_ACC_CODE],
                    ['Purchase with Credit', 'Buy something on account', EXPENCE_ACC_CODE, ACCOUNTS_PAYABLE_ACC_CODE],
                    ['Sale with Cash', 'Sell something, receive cash', CASH_BANK_ACC_CODE, INCOME_ACC_CODE],
                    ['Sale with Credit', 'Sell something on account', ACCOUNTS_RECEIVABLE_ACC_CODE, INCOME_ACC_CODE],
                    ['Purchase Return with Cash', 'Return a purchase, get cash back', CASH_BANK_ACC_CODE, EXPENCE_ACC_CODE],
                    ['Purchase Return with Credit', 'Return a purchase on account', ACCOUNTS_PAYABLE_ACC_CODE, EXPENCE_ACC_CODE],
                    ['Sale Return with Cash', 'Customer returns a sale, pay cash', INCOME_ACC_CODE, CASH_BANK_ACC_CODE],
                    ['Sale Return with Credit', 'Customer returns a sale on account', INCOME_ACC_CODE, ACCOUNTS_RECEIVABLE_ACC_CODE],
                ];
                $stmt = $pdo->prepare("INSERT INTO transaction_templates (name, description, debit_account, credit_account) VALUES (?, ?, ?, ?)");
                foreach ($templates as $t) {
                    $stmt->execute($t);
                }
            }
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('recordAccountUsage')) {
    function recordAccountUsage(PDO $pdo, int $userId, string $accountCode): void
    {
        if ($userId <= 0 || $accountCode === '') {
            return;
        }
        try {
            $stmt = $pdo->prepare("
                INSERT INTO account_usage (user_id, account_code, last_used_at, use_count)
                VALUES (?, ?, datetime('now'), 1)
                ON CONFLICT(user_id, account_code)
                DO UPDATE SET use_count = use_count + 1, last_used_at = datetime('now')
            ");
            $stmt->execute([$userId, $accountCode]);
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('getFrequentAccounts')) {
    function getFrequentAccounts(PDO $pdo, int $limit = 5): array
    {
        try {
            $stmt = $pdo->prepare("
                SELECT a.code, a.name, a.account_type, a.description, COUNT(*) AS uses
                FROM (
                    SELECT debit_account AS code FROM transactions WHERE is_deleted = 0
                    UNION ALL
                    SELECT credit_account AS code FROM transactions WHERE is_deleted = 0
                ) u
                JOIN accounts a ON a.code = u.code
                GROUP BY a.code
                ORDER BY uses DESC
                LIMIT ?
            ");
            $stmt->execute([$limit]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('getRecentAccounts')) {
    function getRecentAccounts(PDO $pdo, int $userId, int $limit = 5): array
    {
        if ($userId > 0) {
            try {
                $stmt = $pdo->prepare("
                    SELECT a.code, a.name, a.account_type, a.description
                    FROM account_usage au
                    JOIN accounts a ON a.code = au.account_code
                    WHERE au.user_id = ?
                    ORDER BY au.last_used_at DESC
                    LIMIT ?
                ");
                $stmt->execute([$userId, $limit]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($rows)) {
                    return $rows;
                }
            } catch (Throwable $e) {
            }
        }
        return getFrequentAccounts($pdo, $limit);
    }
}

if (!function_exists('getBrowseAccountsByType')) {
    function getBrowseAccountsByType(PDO $pdo): array
    {
        try {
            $stmt = $pdo->query("
                SELECT a.code, a.name, a.account_type, a.description
                FROM accounts a
                WHERE NOT EXISTS (SELECT 1 FROM accounts c WHERE c.parent = a.code)
                ORDER BY a.account_type, a.code
            ");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $grouped = [];
            foreach ($rows as $r) {
                $type = ucfirst((string)$r['account_type']);
                $grouped[$type][] = $r;
            }
            $order = ['Asset' => 0, 'Liability' => 1, 'Equity' => 2, 'Revenue' => 3, 'Income' => 3, 'Expense' => 4];
            uksort($grouped, function ($a, $b) use ($order) {
                $oa = $order[$a] ?? 99;
                $ob = $order[$b] ?? 99;
                return $oa <=> $ob;
            });
            return $grouped;
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('suggestAccountsByKeyword')) {
    function suggestAccountsByKeyword(PDO $pdo, string $description, int $limit = 5): array
    {
        $desc = trim($description);
        if ($desc === '') {
            return [];
        }
        $suggested = [];

        try {
            $stmt = $pdo->prepare("SELECT client_account_code AS code, client_name AS name FROM clients WHERE is_deleted = 0 AND LOWER(client_name) LIKE ? LIMIT 3");
            $stmt->execute(['%' . mb_strtolower($desc) . '%']);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $acc = getAccount($pdo, (string)$c['code']);
                if ($acc) {
                    $suggested[(string)$acc['code']] = $acc + ['reason' => 'Client: ' . $c['name']];
                }
            }
        } catch (Throwable $e) {
        }

        try {
            $stmt = $pdo->prepare("SELECT supplier_account_code AS code, supplier_name AS name FROM suppliers WHERE is_deleted = 0 AND LOWER(supplier_name) LIKE ? LIMIT 3");
            $stmt->execute(['%' . mb_strtolower($desc) . '%']);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
                $acc = getAccount($pdo, (string)$s['code']);
                if ($acc) {
                    $suggested[(string)$acc['code']] = $acc + ['reason' => 'Supplier: ' . $s['name']];
                }
            }
        } catch (Throwable $e) {
        }

        $keywordGroups = [
            ['types' => ['revenue', 'income'], 'words' => ['sale', 'sales', 'sold', 'invoice', 'income', 'revenue', 'fee', 'commission', 'render', 'payment']],
            ['types' => ['expense'],           'words' => ['purchase', 'purchased', 'buy', 'bought', 'expense', 'cost', 'bill', 'salary', 'wage', 'rent', 'utility', 'electricity', 'water', 'fuel', 'diesel', 'petrol', 'gas', 'office', 'transport', 'travel', 'food', 'phone', 'internet', 'insurance', 'tax', 'interest', 'loan', 'repair', 'maintenance']],
            ['types' => ['asset'],             'words' => ['cash', 'bank', 'deposit', 'withdrawal', 'card', 'received']],
        ];
        foreach ($keywordGroups as $group) {
            $types = $group['types'];
            $words = $group['words'];
            $matched = null;
            foreach ($words as $w) {
                if (preg_match('/\b' . preg_quote($w, '/') . '\b/i', $desc)) {
                    $matched = $w;
                    break;
                }
            }
            if ($matched === null) {
                continue;
            }
            try {
                $placeholders = implode(',', array_fill(0, count($types), '?'));
                $kw = '%' . $matched . '%';
                $stmt = $pdo->prepare("
                    SELECT a.code, a.name, a.account_type, a.description
                    FROM accounts a
                    WHERE LOWER(a.account_type) IN ($placeholders)
                      AND NOT EXISTS (SELECT 1 FROM accounts c WHERE c.parent = a.code)
                    ORDER BY (a.name LIKE ?) DESC, a.code
                    LIMIT 3
                ");
                $stmt->execute(array_merge(array_values($types), [$kw]));
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
                    $code = (string)$a['code'];
                    if (!isset($suggested[$code])) {
                        $suggested[$code] = $a + ['reason' => 'Matches “' . $matched . '”'];
                    }
                }
            } catch (Throwable $e) {
            }
        }

        $rows = array_values($suggested);
        return array_slice($rows, 0, $limit);
    }
}
?>
