<?php
require_once(CORE_PATH . 'audit_logs.php');
require_once(CORE_PATH . 'error_handling.php');

function budgets_ensure_schema(PDO $pdo): void {
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS budgets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_code TEXT NOT NULL,
            period_id INTEGER NOT NULL,
            amount REAL NOT NULL DEFAULT 0,
            created_by INTEGER NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            is_deleted INTEGER NOT NULL DEFAULT 0,
            FOREIGN KEY (account_code) REFERENCES accounts(code),
            FOREIGN KEY (period_id) REFERENCES financial_periods(id),
            FOREIGN KEY (created_by) REFERENCES users(id)
        );");

        $stmt = $pdo->prepare("INSERT OR IGNORE INTO roles (name, is_system) VALUES (?, ?)");
        foreach ([
            ['budgets', 1],
            ['budgets_add', 1],
            ['budgets_edit', 1],
            ['budgets_delete', 1],
            ['budget_vs_actual', 1],
            ['cash_flow_forecast', 1],
        ] as $role) {
            $stmt->execute($role);
        }

        $pdo->exec("INSERT INTO menu_items (name, url, parent_id, order_num, is_dropdown, is_visible, is_system, required_role)
            SELECT 'Budgets', 'manage_budgets.php', 2, 5, 0, 1, 1, 'budgets'
            WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE url = 'manage_budgets.php' AND parent_id = 2);");
        $pdo->exec("INSERT INTO menu_items (name, url, parent_id, order_num, is_dropdown, is_visible, is_system, required_role)
            SELECT 'Budget vs Actual', 'budgetvsactual.php', 10, 6, 0, 1, 1, 'budget_vs_actual'
            WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE url = 'budgetvsactual.php' AND parent_id = 10);");
        $pdo->exec("INSERT INTO menu_items (name, url, parent_id, order_num, is_dropdown, is_visible, is_system, required_role)
            SELECT 'Cash Flow Forecast', 'cashflowforecast.php', 10, 7, 0, 1, 1, 'cash_flow_forecast'
            WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE url = 'cashflowforecast.php' AND parent_id = 10);");
    } catch (Throwable $e) {
    }
}

function createBudget($pdo, $accountCode, $periodId, $amount, $userId) {
    $errors = [];
    if (empty($accountCode)) {
        $errors[] = "Account is required.";
    }
    $periodId = (int)$periodId;
    $userId = (int)$userId;
    $amountOk = is_numeric($amount);
    $amountVal = $amountOk ? (float)$amount : null;

    if ($periodId <= 0) {
        $errors[] = "Financial period is required.";
    }
    if (!$amountOk) {
        $errors[] = "Budget amount must be a numeric value.";
    } elseif ($amountVal < 0) {
        $errors[] = "Budget amount cannot be negative.";
    }
    if ($userId <= 0) {
        $errors[] = "Invalid User ID.";
    }

    if (!empty($errors)) {
        $errorMessage = implode(" ", $errors);
        logError($pdo, 'Create Budget Validation Error: ' . $errorMessage);
        $_SESSION['budget_error'] = $errorMessage;
        return false;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT 1 FROM accounts WHERE code = ?");
        $stmt->execute([$accountCode]);
        if (!$stmt->fetchColumn()) {
            $errorMessage = "Account [$accountCode] does not exist.";
            logError($pdo, 'Create Budget Error: ' . $errorMessage);
            $_SESSION['budget_error'] = $errorMessage;
            $pdo->rollBack();
            return false;
        }

        $stmt = $pdo->prepare("SELECT closed_at, is_closed FROM financial_periods WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$periodId]);
        $period = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$period) {
            $errorMessage = "Financial period [$periodId] does not exist.";
            logError($pdo, 'Create Budget Error: ' . $errorMessage);
            $_SESSION['budget_error'] = $errorMessage;
            $pdo->rollBack();
            return false;
        }
        if (!empty($period['closed_at']) || (bool)$period['is_closed']) {
            $errorMessage = "Cannot set a budget for a closed financial period.";
            logError($pdo, 'Create Budget Error: ' . $errorMessage);
            $_SESSION['budget_error'] = $errorMessage;
            $pdo->rollBack();
            return false;
        }

        $stmt = $pdo->prepare("SELECT id, is_deleted FROM budgets WHERE account_code = ? AND period_id = ?");
        $stmt->execute([$accountCode, $periodId]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing && (int)$existing['is_deleted'] === 0) {
            $errorMessage = "A budget already exists for account [$accountCode] in this period.";
            logError($pdo, 'Create Budget Error: ' . $errorMessage);
            $_SESSION['budget_error'] = $errorMessage;
            $pdo->rollBack();
            return false;
        } elseif ($existing && (int)$existing['is_deleted'] === 1) {
            $budgetId = (int)$existing['id'];
            $stmt = $pdo->prepare("UPDATE budgets SET is_deleted = 0, amount = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt->execute([$amountVal, $budgetId]);
            createAuditLog($pdo, $userId, 'undelete', 'budgets', $budgetId, "Undeleted/Updated Budget: $amountVal for account $accountCode, period $periodId");
            $pdo->commit();
            return $budgetId;
        }

        $stmt = $pdo->prepare("INSERT INTO budgets (account_code, period_id, amount, created_by, is_deleted) VALUES (?, ?, ?, ?, 0)");
        $stmt->execute([$accountCode, $periodId, $amountVal, $userId]);
        $budgetId = (int)$pdo->lastInsertId();
        createAuditLog($pdo, $userId, 'create', 'budgets', $budgetId, "Created Budget: $amountVal for account $accountCode, period $periodId");
        $pdo->commit();
        return $budgetId;
    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['budget_error'] = $e->getMessage();
        logError($pdo, 'Create Budget Error: ' . $e->getMessage());
        return false;
    }
}

function getBudget($pdo, $budgetId) {
    $budgetId = (int)$budgetId;
    if ($budgetId <= 0) {
        logError($pdo, 'Get Budget Error: Invalid Budget ID.');
        return false;
    }
    try {
        $stmt = $pdo->prepare("SELECT b.*, a.name AS account_name, a.account_type,
                    p.name AS period_name, p.start_date, p.end_date, p.is_closed, p.closed_at
                FROM budgets b
                LEFT JOIN accounts a ON a.code = b.account_code
                LEFT JOIN financial_periods p ON p.id = b.period_id
                WHERE b.id = ? AND b.is_deleted = 0");
        $stmt->execute([$budgetId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$result) {
            logError($pdo, 'Get Budget Error: Budget not found for ID ' . $budgetId);
            return false;
        }
        return $result;
    } catch (PDOException $e) {
        logError($pdo, 'Get Budget Error: ' . $e->getMessage());
        return false;
    }
}

function listBudgets($pdo, $filters = []) {
    try {
        $sql = "SELECT b.id, b.account_code, b.period_id, b.amount, b.created_at, b.updated_at,
                   a.name AS account_name, a.account_type,
                   p.name AS period_name, p.start_date, p.end_date, p.is_closed, p.closed_at
                FROM budgets b
                LEFT JOIN accounts a ON a.code = b.account_code
                LEFT JOIN financial_periods p ON p.id = b.period_id
                WHERE b.is_deleted = 0";
        $params = [];
        if (!empty($filters['period_id'])) {
            $sql .= " AND b.period_id = ?";
            $params[] = (int)$filters['period_id'];
        }
        if (!empty($filters['account_code'])) {
            $sql .= " AND b.account_code = ?";
            $params[] = $filters['account_code'];
        }
        $sql .= " ORDER BY p.start_date DESC, a.account_type, b.account_code";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$results) {
            return [];
        }
        return $results;
    } catch (PDOException $e) {
        logError($pdo, 'List Budgets Error: ' . $e->getMessage());
        return [];
    }
}

function updateBudget($pdo, $budgetId, $accountCode, $periodId, $amount, $userId) {
    $budgetId = (int)$budgetId;
    $periodId = (int)$periodId;
    $userId = (int)$userId;
    $amountOk = is_numeric($amount);
    $amountVal = $amountOk ? (float)$amount : null;

    $errors = [];
    if ($budgetId <= 0) {
        $errors[] = "Invalid Budget ID.";
    }
    if (empty($accountCode)) {
        $errors[] = "Account is required.";
    }
    if ($periodId <= 0) {
        $errors[] = "Financial period is required.";
    }
    if (!$amountOk) {
        $errors[] = "Budget amount must be a numeric value.";
    } elseif ($amountVal < 0) {
        $errors[] = "Budget amount cannot be negative.";
    }
    if ($userId <= 0) {
        $errors[] = "Invalid User ID.";
    }
    if (!empty($errors)) {
        $errorMessage = implode(" ", $errors);
        logError($pdo, 'Update Budget Validation Error: ' . $errorMessage);
        $_SESSION['budget_error'] = $errorMessage;
        return false;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT id FROM budgets WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$budgetId]);
        if (!$stmt->fetchColumn()) {
            $errorMessage = "Budget not found.";
            logError($pdo, 'Update Budget Error: ' . $errorMessage);
            $_SESSION['budget_error'] = $errorMessage;
            $pdo->rollBack();
            return false;
        }

        $stmt = $pdo->prepare("SELECT 1 FROM accounts WHERE code = ?");
        $stmt->execute([$accountCode]);
        if (!$stmt->fetchColumn()) {
            $errorMessage = "Account [$accountCode] does not exist.";
            logError($pdo, 'Update Budget Error: ' . $errorMessage);
            $_SESSION['budget_error'] = $errorMessage;
            $pdo->rollBack();
            return false;
        }

        $stmt = $pdo->prepare("SELECT closed_at, is_closed FROM financial_periods WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$periodId]);
        $period = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$period) {
            $errorMessage = "Financial period [$periodId] does not exist.";
            logError($pdo, 'Update Budget Error: ' . $errorMessage);
            $_SESSION['budget_error'] = $errorMessage;
            $pdo->rollBack();
            return false;
        }
        if (!empty($period['closed_at']) || (bool)$period['is_closed']) {
            $errorMessage = "Cannot update a budget for a closed financial period.";
            logError($pdo, 'Update Budget Error: ' . $errorMessage);
            $_SESSION['budget_error'] = $errorMessage;
            $pdo->rollBack();
            return false;
        }

        $stmt = $pdo->prepare("SELECT id FROM budgets WHERE account_code = ? AND period_id = ? AND is_deleted = 0 AND id != ?");
        $stmt->execute([$accountCode, $periodId, $budgetId]);
        if ($stmt->fetchColumn()) {
            $errorMessage = "A budget already exists for account [$accountCode] in this period.";
            logError($pdo, 'Update Budget Error: ' . $errorMessage);
            $_SESSION['budget_error'] = $errorMessage;
            $pdo->rollBack();
            return false;
        }

        $stmt = $pdo->prepare("UPDATE budgets SET account_code = ?, period_id = ?, amount = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$accountCode, $periodId, $amountVal, $budgetId]);
        createAuditLog($pdo, $userId, 'update', 'budgets', $budgetId, "Updated Budget ID: $budgetId (account $accountCode, period $periodId, amount $amountVal)");
        $pdo->commit();
        return true;
    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['budget_error'] = $e->getMessage();
        logError($pdo, 'Update Budget Error: ' . $e->getMessage());
        return false;
    }
}

function deleteBudget($pdo, $budgetId, $userId) {
    $budgetId = (int)$budgetId;
    $userId = (int)$userId;
    if ($budgetId <= 0 || $userId <= 0) {
        logError($pdo, 'Delete Budget Error: Invalid Budget ID or User ID.');
        return false;
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT id FROM budgets WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$budgetId]);
        if (!$stmt->fetchColumn()) {
            $errorMessage = "Budget not found.";
            logError($pdo, 'Delete Budget Error: ' . $errorMessage);
            $_SESSION['budget_error'] = $errorMessage;
            $pdo->rollBack();
            return false;
        }
        $stmt = $pdo->prepare("UPDATE budgets SET is_deleted = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$budgetId]);
        createAuditLog($pdo, $userId, 'delete', 'budgets', $budgetId, "Deleted Budget ID: $budgetId");
        $pdo->commit();
        return true;
    } catch (PDOException $e) {
        $pdo->rollBack();
        logError($pdo, 'Delete Budget Error: ' . $e->getMessage());
        return false;
    }
}