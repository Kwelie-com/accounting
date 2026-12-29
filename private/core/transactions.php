<?php
require_once(CORE_PATH . 'journal_entries.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'audit_logs.php');
require_once(CORE_PATH . 'error_handling.php');
require_once(CORE_PATH . 'vat_periods.php');

function transactions_ensure_roles(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;
    $stmt = $pdo->prepare("INSERT OR IGNORE INTO roles (name, is_system) VALUES (?, 1)");
    foreach (['transactions_view', 'transactions_add', 'transactions_delete', 'journal_entry_view'] as $name) {
        $stmt->execute([$name]);
    }
}

function createTransaction(
    $pdo,
    int $journalEntryId,
    string $debitAccount,
    string $creditAccount,
    float $amount,
    string $description,
    string $transactionDate,
    int $periodId,
    int $userId,
    int $moduleId = 0,
    int $vatRatesId = 0,
    string $meta = '',
    bool $systemEntry = false
): int {
    try {
        if (empty($debitAccount) || empty($creditAccount) || empty($transactionDate) || empty($periodId) || empty($userId)) {
            $_SESSION['transaction_error'] = 'Missing required transaction fields.';
            throw new InvalidArgumentException('Missing required transaction fields.');
        }

        if ($debitAccount === $creditAccount) {
            $_SESSION['transaction_error'] = 'Debit and Credit accounts cannot be the same.';
            throw new InvalidArgumentException('Debit and Credit accounts cannot be the same.');
        }

        $debitAccountData = getAccount($pdo, $debitAccount);
        $creditAccountData = getAccount($pdo, $creditAccount);
        if (empty($debitAccountData) || empty($creditAccountData)) {
            $_SESSION['transaction_error'] = 'Invalid debit or credit account.';
            throw new InvalidArgumentException('Invalid debit or credit account.');
        }

        if (empty($journalEntryId)) {
            $journalEntryId = 0;
        }

        if (!$systemEntry) {
            $jeFlagsStmt = $pdo->prepare("SELECT is_closing, is_opening FROM journal_entries WHERE id = ? AND is_deleted = 0");
            $jeFlagsStmt->execute([$journalEntryId]);
            $jeFlags = $jeFlagsStmt->fetch(PDO::FETCH_ASSOC);
            if ($jeFlags) {
                if (!empty($jeFlags['is_closing'])) {
                    $_SESSION['transaction_error'] = 'Cannot add transactions to a system-generated closing journal entry.';
                    throw new InvalidArgumentException('Cannot add transactions to a system-generated closing journal entry.');
                }
                if (!empty($jeFlags['is_opening'])) {
                    $_SESSION['transaction_error'] = 'Cannot add transactions to a system-generated opening journal entry.';
                    throw new InvalidArgumentException('Cannot add transactions to a system-generated opening journal entry.');
                }
            }

            if (isFinancialPeriodClosed($pdo, $periodId)) {
                $_SESSION['transaction_error'] = 'The financial period is closed.';
                throw new InvalidArgumentException('The financial period is closed.');
            }

            if (isDateInClosedVATPeriod($pdo, $transactionDate)) {
                $_SESSION['transaction_error'] = 'Could not add transaction because the VAT period is closed.';
                throw new InvalidArgumentException('Could not add transaction because the VAT period is closed.');
            }

            if ($vatRatesId != 0) {
                if (!isDateInOpenVATPeriod($pdo, $transactionDate)) {
                    $_SESSION['transaction_error'] = 'No open VAT period covers this transaction date.';
                    throw new InvalidArgumentException('Cannot add transaction with VAT to a date not in an open VAT period.');
                }
            }
        }

        $stmt = $pdo->prepare("
            INSERT INTO transactions (
                journal_entry_id,
                debit_account,
                credit_account,
                amount,
                description,
                transaction_date,
                period_id,
                created_by,
                module_id,
                vat_rates_id,
                meta
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
            );
        ");
        $stmt->execute([
            $journalEntryId,
            $debitAccount,
            $creditAccount,
            $amount,
            $description,
            $transactionDate,
            $periodId,
            $userId,
            $moduleId,
            $vatRatesId,
            $meta
        ]);
        $transactionId = (int)$pdo->lastInsertId();

        createAuditLog($pdo, $userId, 'create', 'transactions', $transactionId, "Created Transaction: $description");

        recordAccountUsage($pdo, $userId, $debitAccount);
        recordAccountUsage($pdo, $userId, $creditAccount);

        do_action('TRANSACTION_CREATED', [
            'pdo' => $pdo,
            'id' => $transactionId,
            'journal_entry_id' => $journalEntryId,
            'debit' => $debitAccount,
            'credit' => $creditAccount,
            'amount' => $amount,
            'description' => $description,
            'transaction_date' => $transactionDate,
            'period_id' => $periodId,
            'module_id' => $moduleId,
            'created_by' => $userId,
        ]);

        return $transactionId;
    } catch (InvalidArgumentException $e) {
        logError($pdo, 'Validation Error in Create Transaction: ' . $e->getMessage());
        return 0;
    } catch (PDOException $e) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['transaction_error'] = 'Database error: ' . $e->getMessage();
        }
        logError($pdo, 'Create Transaction Error: ' . $e->getMessage());
        return 0;
    }
}

function getTransaction($pdo, int $transactionId): array {
    try {
        $stmt = $pdo->prepare("SELECT * FROM transactions WHERE id = ? AND is_deleted = 0;");
        $stmt->execute([$transactionId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        logError($pdo, 'Get Transaction Error: ' . $e->getMessage());
        return [];
    }
}

function listTransactions($pdo, array $filters = [], int $page = 1, int $pageSize = 5): array {
    try {
        $offset = ($page - 1) * $pageSize;
        $query = "SELECT * FROM transactions WHERE is_deleted = 0";
        $params = [];

        if (isset($filters['journal_entry_id'])) {
            $query .= " AND journal_entry_id = ?";
            $params[] = $filters['journal_entry_id'];
        }
        if (isset($filters['debit_account'])) {
            $query .= " AND debit_account = ?";
            $params[] = $filters['debit_account'];
        }
        if (isset($filters['credit_account'])) {
            $query .= " AND credit_account = ?";
            $params[] = $filters['credit_account'];
        }
        if (isset($filters['transaction_date'])) {
            $query .= " AND transaction_date = ?";
            $params[] = $filters['transaction_date'];
        }
        if (isset($filters['start_date']) && isset($filters['end_date'])) {
            $query .= " AND transaction_date BETWEEN ? AND ?";
            $params[] = $filters['start_date'];
            $params[] = $filters['end_date'];
        }
        if (isset($filters['description'])) {
            $query .= " AND description LIKE ?";
            $params[] = '%' . $filters['description'] . '%';
        }
        if (isset($filters['amount_min']) && isset($filters['amount_max'])) {
            $query .= " AND amount BETWEEN ? AND ?";
            $params[] = $filters['amount_min'];
            $params[] = $filters['amount_max'];
        }

        $query .= " ORDER BY transaction_date DESC LIMIT ? OFFSET ?";
        $params[] = $pageSize;
        $params[] = $offset;

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);

        $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $countQuery = "SELECT COUNT(*) FROM transactions WHERE is_deleted = 0";
        $countParams = [];

        if (isset($filters['journal_entry_id'])) {
            $countQuery .= " AND journal_entry_id = ?";
            $countParams[] = $filters['journal_entry_id'];
        }
        if (isset($filters['debit_account'])) {
            $countQuery .= " AND debit_account = ?";
            $countParams[] = $filters['debit_account'];
        }
        if (isset($filters['credit_account'])) {
            $countQuery .= " AND credit_account = ?";
            $countParams[] = $filters['credit_account'];
        }
        if (isset($filters['transaction_date'])) {
            $countQuery .= " AND transaction_date = ?";
            $countParams[] = $filters['transaction_date'];
        }
        if (isset($filters['start_date']) && isset($filters['end_date'])) {
            $countQuery .= " AND transaction_date BETWEEN ? AND ?";
            $countParams[] = $filters['start_date'];
            $countParams[] = $filters['end_date'];
        }
        if (isset($filters['description'])) {
            $countQuery .= " AND description LIKE ?";
            $countParams[] = '%' . $filters['description'] . '%';
        }
        if (isset($filters['amount_min']) && isset($filters['amount_max'])) {
            $countQuery .= " AND amount BETWEEN ? AND ?";
            $countParams[] = $filters['amount_min'];
            $countParams[] = $filters['amount_max'];
        }

        $countStmt = $pdo->prepare($countQuery);
        $countStmt->execute($countParams);
        $totalCount = (int)$countStmt->fetchColumn();

        return [
            'transactions' => $transactions,
            'total_count'  => $totalCount,
            'current_page' => $page,
            'page_size'    => $pageSize,
            'total_pages'  => ceil($totalCount / $pageSize)
        ];
    } catch (PDOException $e) {
        logError($pdo, 'List Transactions Error: ' . $e->getMessage());
        return [];
    }
}

function updateTransaction($pdo, int $transactionId, array $data, int $userId): bool {
    try {
        if (empty($transactionId) || empty($data)) {
            throw new InvalidArgumentException('Transaction ID and data are required.');
        }

        $transaction = getTransaction($pdo, $transactionId);
        if (empty($transaction)) {
            throw new InvalidArgumentException('Transaction not found.');
        }

        $jeFlagsStmt = $pdo->prepare("SELECT is_closing, is_opening FROM journal_entries WHERE id = ? AND is_deleted = 0");
        $jeFlagsStmt->execute([(int)$transaction['journal_entry_id']]);
        $jeFlags = $jeFlagsStmt->fetch(PDO::FETCH_ASSOC);
        if ($jeFlags) {
            if (!empty($jeFlags['is_closing'])) {
                $_SESSION['transaction_error'] = 'Cannot update transactions on a system-generated closing journal entry.';
                throw new InvalidArgumentException('Cannot update transactions on a system-generated closing journal entry.');
            }
            if (!empty($jeFlags['is_opening'])) {
                $_SESSION['transaction_error'] = 'Cannot update transactions on a system-generated opening journal entry.';
                throw new InvalidArgumentException('Cannot update transactions on a system-generated opening journal entry.');
            }
        }
        if (isFinancialPeriodClosed($pdo, (int)$transaction['period_id'])) {
            $_SESSION['transaction_error'] = 'Cannot update transaction in a closed financial period.';
            throw new InvalidArgumentException('Cannot update transaction in a closed financial period.');
        }
        if (isset($data['transaction_date']) && isDateInClosedVATPeriod($pdo, $data['transaction_date'])) {
            $_SESSION['transaction_error'] = 'Cannot update transaction to a date in a closed VAT period.';
            throw new InvalidArgumentException('Cannot update transaction to a date in a closed VAT period.');
        }

        $fields = [];
        $params = [];

        if (isset($data['description'])) {
            $fields[] = 'description = ?';
            $params[] = $data['description'];
        }
        if (isset($data['amount'])) {
            $fields[] = 'amount = ?';
            $params[] = $data['amount'];
        }
        if (isset($data['transaction_date'])) {
            $fields[] = 'transaction_date = ?';
            $params[] = $data['transaction_date'];
        }

        if (empty($fields)) {
            throw new InvalidArgumentException('No valid fields to update.');
        }

        $params[] = $transactionId;

        $stmt = $pdo->prepare("UPDATE transactions SET " . implode(', ', $fields) . " WHERE id = ?;");
        $stmt->execute($params);

        createAuditLog($pdo, $userId, 'update', 'transactions', $transactionId, "Updated Transaction ID: $transactionId");

        do_action('TRANSACTION_UPDATED', [
            'pdo' => $pdo,
            'id' => $transactionId,
            'data' => $data,
            'transaction' => $transaction,
        ]);

        return true;
    } catch (InvalidArgumentException $e) {
        logError($pdo, 'Validation Error in Update Transaction: ' . $e->getMessage());
        return false;
    } catch (PDOException $e) {
        logError($pdo, 'Update Transaction Error: ' . $e->getMessage());
        return false;
    }
}

function deleteTransaction($pdo, int $transactionId, int $userId): bool {
    try {
        $transaction = getTransaction($pdo, $transactionId);
        if (empty($transaction)) {
            throw new InvalidArgumentException('Transaction not found.');
        }

        $jeFlagsStmt = $pdo->prepare("SELECT is_closing, is_opening FROM journal_entries WHERE id = ? AND is_deleted = 0");
        $jeFlagsStmt->execute([(int)$transaction['journal_entry_id']]);
        $jeFlags = $jeFlagsStmt->fetch(PDO::FETCH_ASSOC);
        if ($jeFlags) {
            if (!empty($jeFlags['is_closing'])) {
                throw new InvalidArgumentException('Cannot delete transactions from a system-generated closing journal entry.');
            }
            if (!empty($jeFlags['is_opening'])) {
                throw new InvalidArgumentException('Cannot delete transactions from a system-generated opening journal entry.');
            }
        }

        if (isFinancialPeriodClosed($pdo, $transaction['period_id'])) {
            throw new InvalidArgumentException('Cannot delete transaction in a closed financial period.');
        }

        if (isDateInClosedVATPeriod($pdo, $transaction['transaction_date'])) {
            throw new InvalidArgumentException('Cannot delete transaction in a closed VAT period.');
        }
        $stmt = $pdo->prepare("UPDATE transactions SET is_deleted = 1 WHERE id = ?;");
        $stmt->execute([$transactionId]);

        createAuditLog($pdo, $userId, 'delete', 'transactions', $transactionId, "Deleted Transaction ID: $transactionId");

        do_action('TRANSACTION_DELETED', [
            'pdo' => $pdo,
            'id' => $transactionId,
            'transaction' => $transaction,
        ]);

        return true;
    } catch (InvalidArgumentException $e) {
        logError($pdo, 'Validation Error in Delete Transaction: ' . $e->getMessage());
        return false;
    } catch (PDOException $e) {
        logError($pdo, 'Delete Transaction Error: ' . $e->getMessage());
        return false;
    }
}

function isDateInClosedVATPeriod(PDO $pdo, string $date): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM vat_periods
        WHERE is_deleted = 0
          AND status = 'closed'
          AND start_date <= ?
          AND end_date >= ?
        LIMIT 1
    ");
    $stmt->execute([$date, $date]);
    return ((int)$stmt->fetchColumn() > 0);
}

function isDateInOpenVATPeriod(PDO $pdo, string $date): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM vat_periods
        WHERE is_deleted = 0
          AND status = 'open'
          AND start_date <= ?
          AND end_date >= ?
        LIMIT 1
    ");
    $stmt->execute([$date, $date]);
    return ((int)$stmt->fetchColumn() > 0);
}

function getAllowedTransactionDateRanges(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT start_date, end_date FROM financial_periods
                         WHERE is_deleted = 0 AND is_closed = 0
                         ORDER BY start_date ASC;");
    $openFinPeriods = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt2 = $pdo->query("SELECT start_date, end_date FROM vat_periods
                          WHERE is_deleted = 0 AND status = 'closed'
                          ORDER BY start_date ASC;");
    $closedVatPeriods = $stmt2->fetchAll(PDO::FETCH_ASSOC);

    $allowed = [];
    foreach ($openFinPeriods as $f) {
        $allowed[] = [
            'start' => $f['start_date'],
            'end'   => $f['end_date']
        ];
    }

    foreach ($closedVatPeriods as $cvat) {
        $closedStart = $cvat['start_date'];
        $closedEnd   = $cvat['end_date'];

        $newAllowed = [];
        foreach ($allowed as $r) {
            $rStart = $r['start'];
            $rEnd   = $r['end'];

            if ($closedEnd < $rStart || $closedStart > $rEnd) {
                $newAllowed[] = $r;
                continue;
            }

            if ($closedStart > $rStart) {
                $leftEnd = date('Y-m-d', strtotime($closedStart . ' -1 day'));
                if (strtotime($leftEnd) >= strtotime($rStart)) {
                    $newAllowed[] = [
                        'start' => $rStart,
                        'end'   => $leftEnd
                    ];
                }
            }
            if ($closedEnd < $rEnd) {
                $rightStart = date('Y-m-d', strtotime($closedEnd . ' +1 day'));
                if (strtotime($rightStart) <= strtotime($rEnd)) {
                    $newAllowed[] = [
                        'start' => $rightStart,
                        'end'   => $rEnd
                    ];
                }
            }
        }
        $allowed = $newAllowed;
    }

    return $allowed;
}
