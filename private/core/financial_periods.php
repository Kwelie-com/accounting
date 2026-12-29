<?php
require_once(CORE_PATH . 'audit_logs.php');
require_once(CORE_PATH . 'error_handling.php');
require_once(CORE_PATH . 'financial_reports.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'journal_entries.php');
require_once(CORE_PATH . 'transactions.php');

const OPENING_BALANCE_EQUITY_CODE = '3290';

function getRetainedEarningsAccountCode(PDO $pdo): string
{
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'retained_earnings_account_code';");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($result && !empty($result['setting_value'])) {
            return $result['setting_value'];
        }
    } catch (PDOException $e) {
        logError($pdo, 'Get Retained Earnings Code Error: ' . $e->getMessage());
    }
    return RETAINED_EARNINGS_ACC_CODE;
}

function isFinancialPeriodClosed(PDO $pdo, int $financialPeriodId): bool
{
    try {
        $stmt = $pdo->prepare("SELECT is_closed, closed_at FROM financial_periods WHERE id = ? AND is_deleted = 0;");
        $stmt->execute([$financialPeriodId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$result) {
            return false;
        }
        return !empty($result['closed_at']) || (bool)$result['is_closed'];
    } catch (PDOException $e) {
        logError($pdo, 'Check Financial Period Closed Error: ' . $e->getMessage());
        return false;
    }
}

function canPostToPeriod(PDO $pdo, int $financialPeriodId): bool
{
    return !isFinancialPeriodClosed($pdo, $financialPeriodId);
}

function createFinancialPeriod($pdo, string $name, string $startDate, string $endDate, int $userId): array
{
    try {
        if (empty($name) || empty($startDate) || empty($endDate)) {
            throw new InvalidArgumentException('Cannot create financial period: Name, start date, and end date are required.');
        }

        if (strtotime($endDate) < strtotime($startDate)) {
            throw new InvalidArgumentException('Cannot create financial period: End date must be after the start date.');
        }

        if (checkFinancialPeriodOverlap($pdo, $startDate, $endDate)) {
            throw new InvalidArgumentException('Cannot create financial period: The specified date range overlaps with an existing financial period.');
        }

        $stmt = $pdo->prepare("INSERT INTO financial_periods (name, start_date, end_date) VALUES (?, ?, ?);");
        $stmt->execute([$name, $startDate, $endDate]);
        $financialPeriodId = (int)$pdo->lastInsertId();

        createAuditLog($pdo, $userId, 'create', 'financial_periods', $financialPeriodId, "Created Financial Period: $name");

        return ['success' => true, 'message' => 'Financial period created successfully.'];
    } catch (InvalidArgumentException $e) {
        logError($pdo, 'Create Financial Period Validation Error: ' . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    } catch (PDOException $e) {
        logError($pdo, 'Create Financial Period Database Error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'A database error occurred while creating the financial period.'];
    } catch (Exception $e) {
        logError($pdo, 'Create Financial Period Unexpected Error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'An unexpected error occurred while creating the financial period.'];
    }
}

function checkFinancialPeriodOverlap($pdo, string $startDate, string $endDate): bool
{
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM financial_periods
            WHERE is_deleted = 0 AND (
                (start_date <= ? AND end_date >= ?)
                OR (start_date <= ? AND end_date >= ?)
                OR (start_date >= ? AND end_date <= ?)
            );
        ");
        $stmt->execute([$startDate, $startDate, $endDate, $endDate, $startDate, $endDate]);
        return ((int)$stmt->fetchColumn()) > 0;
    } catch (PDOException $e) {
        logError($pdo, 'Check Financial Period Overlap Error: ' . $e->getMessage());
        return true;
    }
}

function getFinancialPeriod($pdo, int $financialPeriodId): array
{
    try {
        $stmt = $pdo->prepare("SELECT * FROM financial_periods WHERE id = ? AND is_deleted = 0;");
        $stmt->execute([$financialPeriodId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        logError($pdo, 'Get Financial Period Error: ' . $e->getMessage());
        return [];
    }
}

function getFinancialPeriodIdByDate($pdo, string $date): ?int
{
    try {
        $stmt = $pdo->prepare("SELECT id FROM financial_periods WHERE start_date <= ? AND end_date >= ? AND is_deleted = 0 LIMIT 1;");
        $stmt->execute([$date, $date]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? (int)$result['id'] : null;
    } catch (PDOException $e) {
        logError($pdo, 'Get Financial Period ID by Date Error: ' . $e->getMessage());
        return null;
    }
}

function listFinancialPeriods($pdo, array $filters = []): array
{
    try {
        $query = "SELECT * FROM financial_periods WHERE is_deleted = 0";
        $params = [];

        if (isset($filters['is_closed'])) {
            $query .= " AND is_closed = ?";
            $params[] = $filters['is_closed'] ? 1 : 0;
        }
        if (isset($filters['start_date'])) {
            $query .= " AND start_date >= ?";
            $params[] = $filters['start_date'];
        }
        if (isset($filters['end_date'])) {
            $query .= " AND end_date <= ?";
            $params[] = $filters['end_date'];
        }
        if (isset($filters['name'])) {
            $query .= " AND name LIKE ?";
            $params[] = '%' . $filters['name'] . '%';
        }

        $query .= " ORDER BY start_date ASC";
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        logError($pdo, 'List Financial Periods Error: ' . $e->getMessage());
        return [];
    }
}

function getCurrentOpenPeriod(PDO $pdo): ?array
{
    $today = date('Y-m-d');
    foreach (listFinancialPeriods($pdo, ['is_closed' => 0]) as $period) {
        if (!empty($period['start_date']) && !empty($period['end_date'])
            && $period['start_date'] <= $today && $today <= $period['end_date']) {
            return $period;
        }
    }
    return null;
}

function updateFinancialPeriod($pdo, int $financialPeriodId, string $name, string $startDate, string $endDate, int $userId): array
{
    try {
        if (empty($name) || empty($startDate) || empty($endDate)) {
            throw new InvalidArgumentException('Cannot update financial period: Name, start date, and end date are required.');
        }

        if (strtotime($endDate) < strtotime($startDate)) {
            throw new InvalidArgumentException('Cannot update financial period: End date must be after start date.');
        }

        $currentPeriod = getFinancialPeriod($pdo, $financialPeriodId);
        if (empty($currentPeriod)) {
            throw new InvalidArgumentException('Cannot update: Financial period not found.');
        }

        if ($currentPeriod['is_closed']) {
            throw new InvalidArgumentException('Cannot update a closed financial period.');
        }

        $overlaps = checkFinancialPeriodOverlapExcluding($pdo, $startDate, $endDate, $financialPeriodId);
        if ($overlaps) {
            throw new InvalidArgumentException('Cannot update financial period: The date range overlaps with another period.');
        }

        $stmt = $pdo->prepare("UPDATE financial_periods SET name = ?, start_date = ?, end_date = ? WHERE id = ?;");
        $stmt->execute([$name, $startDate, $endDate, $financialPeriodId]);

        createAuditLog($pdo, $userId, 'update', 'financial_periods', $financialPeriodId, "Updated Financial Period: $name");

        return ['success' => true, 'message' => 'Financial period updated successfully.'];
    } catch (InvalidArgumentException $e) {
        logError($pdo, 'Update Financial Period Validation Error: ' . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    } catch (PDOException $e) {
        logError($pdo, 'Update Financial Period DB Error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'A database error occurred while updating the financial period.'];
    } catch (Exception $e) {
        logError($pdo, 'Update Financial Period Unexpected Error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'An unexpected error occurred while updating the financial period.'];
    }
}

function checkFinancialPeriodOverlapExcluding($pdo, string $startDate, string $endDate, int $excludeId): bool
{
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM financial_periods
            WHERE is_deleted = 0 AND id != ?
              AND (
                (start_date <= ? AND end_date >= ?)
                OR (start_date <= ? AND end_date >= ?)
                OR (start_date >= ? AND end_date <= ?)
              );
        ");
        $stmt->execute([$excludeId, $startDate, $startDate, $endDate, $endDate, $startDate, $endDate]);
        return ((int)$stmt->fetchColumn()) > 0;
    } catch (PDOException $e) {
        logError($pdo, 'Check Overlap Excluding Error: ' . $e->getMessage());
        return true;
    }
}

function isUnallocatedAccountZero($pdo, int $financialPeriodId): array
{
    try {
        $period = getFinancialPeriod($pdo, $financialPeriodId);
        if (empty($period)) {
            return ['success' => false, 'message' => 'Unable to check M13 balance: Financial period not found.'];
        }
        $asOfDate = $period['end_date'];

        $stmt = $pdo->prepare("
            SELECT
                COALESCE(d.total_debit, 0) as total_debit,
                COALESCE(c.total_credit, 0) as total_credit
            FROM accounts a
            LEFT JOIN (
                SELECT debit_account, SUM(amount) as total_debit
                FROM transactions
                WHERE transaction_date <= ? AND is_deleted = 0
                GROUP BY debit_account
            ) d ON a.code = d.debit_account
            LEFT JOIN (
                SELECT credit_account, SUM(amount) as total_credit
                FROM transactions
                WHERE transaction_date <= ? AND is_deleted = 0
                GROUP BY credit_account
            ) c ON a.code = c.credit_account
            WHERE a.code = '" . UNALLOCATED_ACC_CODE . "';
        ");
        $stmt->execute([$asOfDate, $asOfDate]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result) {
            $balance = $result['total_debit'] - $result['total_credit'];
            if (abs($balance) < 0.0001) {
                return ['success' => true, 'message' => 'M13 is zero.'];
            } else {
                return ['success' => false, 'message' => 'Cannot close financial period: Unallocated Account (' . UNALLOCATED_ACC_CODE . ') is not zero. Balance: ' . number_format($balance, 2)];
            }
        }

        return ['success' => false, 'message' => 'M13 account could not be found or calculated.'];
    } catch (PDOException $e) {
        logError($pdo, 'Check M13 Zero Error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Database error occurred while checking M13 balance.'];
    }
}

function closeFinancialPeriod($pdo, int $financialPeriodId, int $userId): array
{
    try {
        $currentPeriod = getFinancialPeriod($pdo, $financialPeriodId);
        if (empty($currentPeriod)) {
            throw new InvalidArgumentException('Cannot close period: Financial period not found.');
        }

        if ($currentPeriod['is_closed']) {
            throw new InvalidArgumentException('Cannot close period: Financial period is already closed.');
        }
        if (hasOpenVATPeriodInRange($pdo, $currentPeriod['start_date'], $currentPeriod['end_date'])) {
            throw new InvalidArgumentException('Cannot close this financial period: At least one overlapping VAT period is still open. Please close all relevant VAT periods first.');
        }
        $m13Check = isUnallocatedAccountZero($pdo, $financialPeriodId);
        if (!$m13Check['success']) {
            throw new InvalidArgumentException($m13Check['message']);
        }

        $pdo->beginTransaction();

        $startDate = $currentPeriod['start_date'];
        $endDate = $currentPeriod['end_date'];
        $incomeStmt = generateIncomeStatement($pdo, $startDate, $endDate);

        $jeDescription = "Period Close - Financial Period ID: $financialPeriodId";
        $journalEntryId = createJournalEntry($pdo, $jeDescription, $endDate, $financialPeriodId, $userId);
        if (!$journalEntryId) {
            throw new Exception('Failed to create closing journal entry.');
        }

        $stmt = $pdo->prepare("UPDATE journal_entries SET module_id = -1, is_closing = 1 WHERE id = ?");
        $stmt->execute([$journalEntryId]);

        $netIncomeAccount = NET_INCOME_ACC_CODE;
        $retainedEarningsAccount = getRetainedEarningsAccountCode($pdo);

        $totalRevenue = 0;
        $totalExpense = 0;

        foreach ($incomeStmt as $acct) {
            $type = strtolower($acct['account_type']);
            $amount = (float)$acct['total_amount'];
            if (abs($amount) < 0.0001) {
                continue;
            }

            if (in_array($type, ['revenue', 'income'])) {
                $tid = createTransaction($pdo, $journalEntryId, $acct['code'], $netIncomeAccount, $amount, "Close Revenue: {$acct['name']}", $endDate, $financialPeriodId, $userId, systemEntry: true);
                $stmt = $pdo->prepare("UPDATE transactions SET module_id = -1 WHERE id = ?");
                $stmt->execute([$tid]);
                $totalRevenue += $amount;
            } elseif ($type === 'expense') {
                $tid = createTransaction($pdo, $journalEntryId, $netIncomeAccount, $acct['code'], $amount, "Close Expense: {$acct['name']}", $endDate, $financialPeriodId, $userId, systemEntry: true);
                $stmt = $pdo->prepare("UPDATE transactions SET module_id = -1 WHERE id = ?");
                $stmt->execute([$tid]);
                $totalExpense += $amount;
            }
        }

        $netIncome = $totalRevenue - $totalExpense;

        if (abs($netIncome) > 0.0001) {
            if ($netIncome > 0) {
                $tid = createTransaction($pdo, $journalEntryId, $netIncomeAccount, $retainedEarningsAccount, $netIncome, "Transfer Net Income to Retained Earnings", $endDate, $financialPeriodId, $userId, systemEntry: true);
                $stmt = $pdo->prepare("UPDATE transactions SET module_id = -1 WHERE id = ?");
                $stmt->execute([$tid]);
            } else {
                $lossAmount = abs($netIncome);
                $tid = createTransaction($pdo, $journalEntryId, $retainedEarningsAccount, $netIncomeAccount, $lossAmount, "Transfer Net Loss to Retained Earnings", $endDate, $financialPeriodId, $userId, systemEntry: true);
                $stmt = $pdo->prepare("UPDATE transactions SET module_id = -1 WHERE id = ?");
                $stmt->execute([$tid]);
            }
        }

        $stmt = $pdo->prepare("UPDATE financial_periods SET is_closed = 1, closed_at = datetime('now'), closed_by = ? WHERE id = ?;");
        $stmt->execute([$userId, $financialPeriodId]);

        createAuditLog($pdo, $userId, 'close', 'financial_periods', $financialPeriodId, "Closed Financial Period ID: $financialPeriodId");

        $pdo->commit();
        return ['success' => true, 'message' => 'Financial period closed successfully.'];
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logError($pdo, 'Close Financial Period Validation Error: ' . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logError($pdo, 'Close Financial Period DB Error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'A database error occurred while closing the financial period.'];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logError($pdo, 'Close Financial Period Unexpected Error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'An unexpected error occurred while closing the financial period.'];
    }
}

function reopenFinancialPeriod($pdo, int $financialPeriodId, int $userId): array
{
    try {
        $currentPeriod = getFinancialPeriod($pdo, $financialPeriodId);
        if (empty($currentPeriod)) {
            throw new InvalidArgumentException('Cannot reopen period: Financial period not found.');
        }

        if (!$currentPeriod['is_closed']) {
            throw new InvalidArgumentException('Cannot reopen period: This financial period is already open.');
        }

        $stmt = $pdo->prepare("SELECT * FROM journal_entries WHERE financial_period_id = ? AND is_deleted = 0 AND (is_closing = 1 OR module_id = -1) ORDER BY is_closing DESC LIMIT 1");
        $stmt->execute([$financialPeriodId]);
        $closingJE = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($closingJE) {
            $closingJEId = (int)$closingJE['id'];

            $pdo->beginTransaction();
            $delTrans = $pdo->prepare("DELETE FROM transactions WHERE journal_entry_id = ?");
            $delTrans->execute([$closingJEId]);

            $delJE = $pdo->prepare("DELETE FROM journal_entries WHERE id = ?");
            $delJE->execute([$closingJEId]);

            $nextStart = date('Y-m-d', strtotime($currentPeriod['end_date'] . ' +1 day'));
            $nextPeriodStmt = $pdo->prepare("SELECT id FROM financial_periods WHERE start_date = ? AND is_deleted = 0 AND is_closed = 0 LIMIT 1");
            $nextPeriodStmt->execute([$nextStart]);
            $nextPeriod = $nextPeriodStmt->fetch(PDO::FETCH_ASSOC);
            if ($nextPeriod) {
                $nextPid = (int)$nextPeriod['id'];
                $oldOpeningStmt = $pdo->prepare("SELECT id FROM journal_entries WHERE financial_period_id = ? AND is_opening = 1 AND is_deleted = 0");
                $oldOpeningStmt->execute([$nextPid]);
                while ($oldOpeningJE = $oldOpeningStmt->fetch(PDO::FETCH_ASSOC)) {
                    $oldJeId = (int)$oldOpeningJE['id'];
                    $pdo->prepare("DELETE FROM transactions WHERE journal_entry_id = ?")->execute([$oldJeId]);
                    $pdo->prepare("DELETE FROM journal_entries WHERE id = ?")->execute([$oldJeId]);
                }
                createAuditLog($pdo, $userId, 'reopen', 'financial_periods', $nextPid,
                    "Deleted opening balances for period ID: $nextPid (derived from reopened period ID: $financialPeriodId)");
            }

            $stmt = $pdo->prepare("UPDATE financial_periods SET is_closed = 0, closed_at = NULL, closed_by = NULL WHERE id = ?;");
            $stmt->execute([$financialPeriodId]);

            createAuditLog($pdo, $userId, 'reopen', 'financial_periods', $financialPeriodId, "Reopened Financial Period ID: $financialPeriodId");

            $pdo->commit();
        } else {
            $pdo->beginTransaction();

            $nextStart = date('Y-m-d', strtotime($currentPeriod['end_date'] . ' +1 day'));
            $nextPeriodStmt = $pdo->prepare("SELECT id FROM financial_periods WHERE start_date = ? AND is_deleted = 0 AND is_closed = 0 LIMIT 1");
            $nextPeriodStmt->execute([$nextStart]);
            $nextPeriod = $nextPeriodStmt->fetch(PDO::FETCH_ASSOC);
            if ($nextPeriod) {
                $nextPid = (int)$nextPeriod['id'];
                $oldOpeningStmt = $pdo->prepare("SELECT id FROM journal_entries WHERE financial_period_id = ? AND is_opening = 1 AND is_deleted = 0");
                $oldOpeningStmt->execute([$nextPid]);
                while ($oldOpeningJE = $oldOpeningStmt->fetch(PDO::FETCH_ASSOC)) {
                    $oldJeId = (int)$oldOpeningJE['id'];
                    $pdo->prepare("DELETE FROM transactions WHERE journal_entry_id = ?")->execute([$oldJeId]);
                    $pdo->prepare("DELETE FROM journal_entries WHERE id = ?")->execute([$oldJeId]);
                }
                createAuditLog($pdo, $userId, 'reopen', 'financial_periods', $nextPid,
                    "Deleted opening balances for period ID: $nextPid (derived from reopened period ID: $financialPeriodId)");
            }

            $stmt = $pdo->prepare("UPDATE financial_periods SET is_closed = 0, closed_at = NULL, closed_by = NULL WHERE id = ?;");
            $stmt->execute([$financialPeriodId]);
            createAuditLog($pdo, $userId, 'reopen', 'financial_periods', $financialPeriodId, "Reopened Financial Period ID: $financialPeriodId");

            $pdo->commit();
        }

        return ['success' => true, 'message' => 'Financial period reopened successfully.'];
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logError($pdo, 'Reopen Financial Period Validation Error: ' . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logError($pdo, 'Reopen Financial Period DB Error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'A database error occurred while reopening the financial period.'];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logError($pdo, 'Reopen Financial Period Unexpected Error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'An unexpected error occurred while reopening the financial period.'];
    }
}

function createOpeningBalancesJournal(PDO $pdo, int $closedPeriodId, int $userId): array
{
    try {
        $closedPeriod = getFinancialPeriod($pdo, $closedPeriodId);
        if (empty($closedPeriod)) {
            throw new InvalidArgumentException('Cannot open new period: Closed period not found.');
        }
        if (!$closedPeriod['is_closed'] && empty($closedPeriod['closed_at'])) {
            throw new InvalidArgumentException('Cannot open new period: Source period is not closed.');
        }

        $endDate   = $closedPeriod['end_date'];
        $nextStart = date('Y-m-d', strtotime($endDate . ' +1 day'));
        $nextEnd   = date('Y-m-d', strtotime($nextStart . ' +1 year -1 day'));
        $nextName  = date('Y', strtotime($nextStart)) . ' Financial Year';

        $pdo->beginTransaction();

        $existingPeriodStmt = $pdo->prepare("SELECT * FROM financial_periods WHERE start_date = ? AND is_deleted = 0 LIMIT 1");
        $existingPeriodStmt->execute([$nextStart]);
        $existingPeriod = $existingPeriodStmt->fetch(PDO::FETCH_ASSOC);

        if ($existingPeriod) {
            $newPeriodId = (int)$existingPeriod['id'];
            $nextName    = $existingPeriod['name'];

            $oldOpeningStmt = $pdo->prepare("SELECT id FROM journal_entries WHERE financial_period_id = ? AND is_opening = 1 AND is_deleted = 0");
            $oldOpeningStmt->execute([$newPeriodId]);
            while ($oldOpeningJE = $oldOpeningStmt->fetch(PDO::FETCH_ASSOC)) {
                $oldJeId = (int)$oldOpeningJE['id'];
                $pdo->prepare("DELETE FROM transactions WHERE journal_entry_id = ?")->execute([$oldJeId]);
                $pdo->prepare("DELETE FROM journal_entries WHERE id = ?")->execute([$oldJeId]);
            }
        } else {
            if (checkFinancialPeriodOverlap($pdo, $nextStart, $nextEnd)) {
                throw new InvalidArgumentException('Cannot open new period: The next date range overlaps with an existing period.');
            }
            $stmt = $pdo->prepare("INSERT INTO financial_periods (name, start_date, end_date) VALUES (?, ?, ?);");
            $stmt->execute([$nextName, $nextStart, $nextEnd]);
            $newPeriodId = (int)$pdo->lastInsertId();
        }

        $obe = getAccount($pdo, OPENING_BALANCE_EQUITY_CODE);
        if (empty($obe)) {
            createAccount(
                $pdo,
                OPENING_BALANCE_EQUITY_CODE,
                'Opening Balance Equity',
                'Equity',
                $userId,
                'Clearing account used to balance opening journals. Should net to zero after each opening entry.',
                '3000',
                true
            );
        }

        $tb = calculateTrialBalanceForDateRange($pdo, '1900-01-01', $endDate);

        $jeDesc = "Opening Balances - {$nextName}";
        $jeId = createJournalEntry($pdo, $jeDesc, $nextStart, $newPeriodId, $userId);
        if (!$jeId) {
            throw new Exception('Failed to create opening journal entry.');
        }
        $stmt = $pdo->prepare("UPDATE journal_entries SET is_opening = 1 WHERE id = ?");
        $stmt->execute([$jeId]);

        $openingEquityDebit  = 0.0;
        $openingEquityCredit = 0.0;

        foreach ($tb as $acct) {
            $net = (float)$acct['total_debit'] - (float)$acct['total_credit'];
            if (abs($net) < 0.0001) {
                continue;
            }

            if ($net > 0) {
                $tid = createTransaction(
                    $pdo, $jeId,
                    $acct['code'], OPENING_BALANCE_EQUITY_CODE,
                    $net,
                    "Opening balance forward: {$acct['name']}",
                    $nextStart, $newPeriodId, $userId,
                    systemEntry: true
                );
                if (!$tid) {
                    throw new Exception("Failed to create opening transaction for {$acct['code']}");
                }
                $openingEquityCredit += $net;
            } else {
                $amt = abs($net);
                $tid = createTransaction(
                    $pdo, $jeId,
                    OPENING_BALANCE_EQUITY_CODE, $acct['code'],
                    $amt,
                    "Opening balance forward: {$acct['name']}",
                    $nextStart, $newPeriodId, $userId,
                    systemEntry: true
                );
                if (!$tid) {
                    throw new Exception("Failed to create opening transaction for {$acct['code']}");
                }
                $openingEquityDebit += $amt;
            }
        }

        $obeDiff = abs($openingEquityDebit - $openingEquityCredit);
        if ($obeDiff > 0.01) {
            throw new Exception("Opening balance journal does not balance. OBE diff = {$obeDiff}");
        }

        createAuditLog($pdo, $userId, 'create', 'financial_periods', $newPeriodId, "Updated opening balances for period {$nextName} (ID: {$newPeriodId}) from closed period ID: {$closedPeriodId}");

        $pdo->commit();
        return ['success' => true, 'message' => "Period '{$nextName}' updated with fresh opening balances.", 'new_period_id' => $newPeriodId];
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logError($pdo, 'Create Opening Balances Validation Error: ' . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logError($pdo, 'Create Opening Balances DB Error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'A database error occurred while creating the opening period.'];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logError($pdo, 'Create Opening Balances Unexpected Error: ' . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

function deleteFinancialPeriod($pdo, int $financialPeriodId, int $userId): array
{
    try {
        $currentPeriod = getFinancialPeriod($pdo, $financialPeriodId);
        if (empty($currentPeriod)) {
            throw new InvalidArgumentException('Cannot delete: Financial period not found.');
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE period_id = ? AND is_deleted = 0;");
        $stmt->execute([$financialPeriodId]);
        $transactionCount = (int)$stmt->fetchColumn();
        if ($transactionCount > 0) {
            throw new InvalidArgumentException('Cannot delete financial period: There are existing transactions associated with this period.');
        }

        $stmt = $pdo->prepare("UPDATE financial_periods SET is_deleted = 1 WHERE id = ?;");
        $stmt->execute([$financialPeriodId]);

        createAuditLog($pdo, $userId, 'delete', 'financial_periods', $financialPeriodId, "Deleted Financial Period ID: $financialPeriodId");

        return ['success' => true, 'message' => 'Financial period deleted successfully.'];
    } catch (InvalidArgumentException $e) {
        logError($pdo, 'Delete Financial Period Validation Error: ' . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    } catch (PDOException $e) {
        logError($pdo, 'Delete Financial Period DB Error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'A database error occurred while deleting the financial period.'];
    } catch (Exception $e) {
        logError($pdo, 'Delete Financial Period Unexpected Error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'An unexpected error occurred while deleting the financial period.'];
    }
}

function hasOpenVATPeriodInRange(PDO $pdo, string $startDate, string $endDate): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM vat_periods
        WHERE is_deleted = 0
          AND status = 'open'
          AND (
              (start_date <= :endDate AND end_date >= :startDate)
           )
        LIMIT 1
    ");
    $stmt->execute([':startDate' => $startDate, ':endDate' => $endDate]);
    return ((int)$stmt->fetchColumn() > 0);
}

