<?php
require_once(CORE_PATH . 'audit_logs.php');
require_once(CORE_PATH . 'error_handling.php');
require_once(CORE_PATH . 'journal_entries.php');
require_once(CORE_PATH . 'transactions.php');
require_once(CORE_PATH . 'financial_periods.php');
if (!defined('VAT_PAYABLE_ACC_CODE')) {
    define('VAT_PAYABLE_ACC_CODE', 'B75');
}
if (!defined('VAT_RECEIVABLE_ACC_CODE')) {
    define('VAT_RECEIVABLE_ACC_CODE', 'B76');
}
if (!defined('VAT_CONTROL_ACC_CODE')) {
    define('VAT_CONTROL_ACC_CODE', 'B76');
}

function createVATPeriod($pdo, string $name, string $startDate, string $endDate, int $userId): int
{
    try {
        if (empty($name)) {
            throw new Exception('VAT Period name cannot be empty.');
        }

        $startDateObj = DateTime::createFromFormat('Y-m-d', $startDate);
        $endDateObj   = DateTime::createFromFormat('Y-m-d', $endDate);
        if (!$startDateObj || !$endDateObj) {
            throw new Exception('Invalid date format. Must be YYYY-MM-DD.');
        }
        if ($startDateObj > $endDateObj) {
            throw new Exception('Start date cannot be after end date.');
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM vat_periods
            WHERE is_deleted = 0
              AND (
                (start_date BETWEEN ? AND ?)
                OR (end_date BETWEEN ? AND ?)
                OR (? BETWEEN start_date AND end_date)
                OR (? BETWEEN start_date AND end_date)
              )");
        $stmt->execute([$startDate, $endDate, $startDate, $endDate, $startDate, $endDate]);
        $overlapCount = (int)$stmt->fetchColumn();
        if ($overlapCount > 0) {
            throw new Exception('VAT Period overlaps with existing VAT Periods.');
        }

        $stmt = $pdo->prepare("INSERT INTO vat_periods (name, start_date, end_date, status) VALUES (?, ?, ?, 'open');");
        $stmt->execute([$name, $startDate, $endDate]);
        $vatPeriodId = (int)$pdo->lastInsertId();

        createAuditLog($pdo, $userId, 'create', 'vat_periods', $vatPeriodId, "Created VAT Period: $name");
        return $vatPeriodId;
    } catch (Exception $e) {
        logError($pdo, 'Create VAT Period Error: ' . $e->getMessage());
        return 0;
    } catch (PDOException $e) {
        logError($pdo, 'Create VAT Period Database Error: ' . $e->getMessage());
        return 0;
    }
}

function getVATPeriod($pdo, int $vatPeriodId): array
{
    try {
        $stmt = $pdo->prepare("SELECT * FROM vat_periods WHERE id = ? AND is_deleted = 0;");
        $stmt->execute([$vatPeriodId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        logError($pdo, 'Get VAT Period Error: ' . $e->getMessage());
        return [];
    }
}

function listVATPeriods($pdo, array $filters = []): array
{
    try {
        $query  = "SELECT * FROM vat_periods WHERE is_deleted = 0";
        $params = [];
        if (isset($filters['status'])) {
            $query .= " AND status = ?";
            $params[] = $filters['status'];
        }
        if (isset($filters['start_date'])) {
            $query .= " AND start_date >= ?";
            $params[] = $filters['start_date'];
        }
        if (isset($filters['end_date'])) {
            $query .= " AND end_date <= ?";
            $params[] = $filters['end_date'];
        }
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        logError($pdo, 'List VAT Periods Error: ' . $e->getMessage());
        return [];
    }
}

function updateVATPeriod($pdo, int $vatPeriodId, string $name, string $startDate, string $endDate, int $userId): bool
{
    try {
        $vatPeriod = getVATPeriod($pdo, $vatPeriodId);
        if (empty($vatPeriod)) {
            throw new Exception('VAT Period not found.');
        }
        if (empty($name)) {
            throw new Exception('VAT Period name cannot be empty.');
        }

        $startDateObj = DateTime::createFromFormat('Y-m-d', $startDate);
        $endDateObj   = DateTime::createFromFormat('Y-m-d', $endDate);
        if (!$startDateObj || !$endDateObj) {
            throw new Exception('Invalid date format. Must be YYYY-MM-DD.');
        }
        if ($startDateObj > $endDateObj) {
            throw new Exception('Start date cannot be after end date.');
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM vat_periods
            WHERE is_deleted = 0 AND id != ?
              AND (
                (start_date BETWEEN ? AND ?)
                OR (end_date BETWEEN ? AND ?)
                OR (? BETWEEN start_date AND end_date)
                OR (? BETWEEN start_date AND end_date)
              )");
        $stmt->execute([$vatPeriodId, $startDate, $endDate, $startDate, $endDate, $startDate, $endDate]);
        $overlapCount = (int)$stmt->fetchColumn();
        if ($overlapCount > 0) {
            throw new Exception('VAT Period overlaps with existing VAT Periods.');
        }

        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM transactions
            WHERE is_deleted=0
              AND vat_rates_id != 0
              AND (transaction_date < ? OR transaction_date > ?)
              AND transaction_date >= ?
              AND transaction_date <= ?
        ");
        $stmt->execute([
            $startDate,
            $endDate,
            $vatPeriod['start_date'],
            $vatPeriod['end_date']
        ]);
        $invalidCount = (int)$stmt->fetchColumn();
        if ($invalidCount > 0) {
            throw new Exception('Cannot update VAT Period dates; some VAT transactions fall outside the new range.');
        }

        $stmt = $pdo->prepare("UPDATE vat_periods SET name=?, start_date=?, end_date=? WHERE id=?;");
        $stmt->execute([$name, $startDate, $endDate, $vatPeriodId]);

        createAuditLog($pdo, $userId, 'update', 'vat_periods', $vatPeriodId, "Updated VAT Period: $name");
        return true;
    } catch (Exception $e) {
        logError($pdo, 'Update VAT Period Error: ' . $e->getMessage());
        return false;
    } catch (PDOException $e) {
        logError($pdo, 'Update VAT Period DB Error: ' . $e->getMessage());
        return false;
    }
}

function calculateVatAccountNet(PDO $pdo, string $accountCode, string $startDate, string $endDate): float
{
    $sql = "
        SELECT
          COALESCE(SUM(CASE WHEN debit_account = :acct THEN amount ELSE 0 END),0)
          - COALESCE(SUM(CASE WHEN credit_account = :acct THEN amount ELSE 0 END),0)
          AS net
        FROM transactions
        WHERE is_deleted = 0
          AND transaction_date >= :startDate
          AND transaction_date <= :endDate
    ";
    $st = $pdo->prepare($sql);
    $st->execute([
        ':acct'      => $accountCode,
        ':startDate' => $startDate,
        ':endDate'   => $endDate
    ]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return isset($row['net']) ? (float)$row['net'] : 0.0;
}

function closeVATPeriod($pdo, int $vatPeriodId, int $userId): array
{
    try {
        $vatPeriod = getVATPeriod($pdo, $vatPeriodId);
        if (empty($vatPeriod)) {
            throw new Exception('VAT Period not found.');
        }
        if ($vatPeriod['status'] === 'closed') {
            throw new Exception('VAT Period is already closed.');
        }

        $payableNet    = calculateVatAccountNet($pdo, VAT_PAYABLE_ACC_CODE,     $vatPeriod['start_date'], $vatPeriod['end_date']);
        $receivableNet = calculateVatAccountNet($pdo, VAT_RECEIVABLE_ACC_CODE, $vatPeriod['start_date'], $vatPeriod['end_date']);

        $description = "VAT Settlement for Period [{$vatPeriodId}] ({$vatPeriod['name']})";
        $periodId = getFinancialPeriodIdByDate($pdo, $vatPeriod['end_date']);
        if (!$periodId) {
            throw new Exception('No financial period matches the VAT Period end date.');
        }
        $journalEntryId = createJournalEntry($pdo, $description, $vatPeriod['end_date'], $periodId, $userId);
        if (!$journalEntryId) {
            throw new Exception('Failed to create a journal entry for VAT settlement.');
        }

        $vatControl = defined('VAT_CONTROL_ACC_CODE') ? VAT_CONTROL_ACC_CODE : 'B76';

        if (abs($payableNet) > 0.00001) {
            if ($payableNet > 0) {
                $amt = $payableNet;
                createTransaction(
                    $pdo,
                    $journalEntryId,
                    $vatControl,
                    VAT_PAYABLE_ACC_CODE,
                    $amt,
                    $description,
                    $vatPeriod['end_date'],
                    $periodId,
                    $userId,
                    0,
                    0,
                    json_encode(['vat_period_id' => $vatPeriodId])
                );
            } else {
                $amt = abs($payableNet);
                createTransaction(
                    $pdo,
                    $journalEntryId,
                    VAT_PAYABLE_ACC_CODE,
                    $vatControl,
                    $amt,
                    $description,
                    $vatPeriod['end_date'],
                    $periodId,
                    $userId,
                    0,
                    0,
                    json_encode(['vat_period_id' => $vatPeriodId])
                );
            }
        }

        if (abs($receivableNet) > 0.00001) {
            if ($receivableNet > 0) {
                $amt = $receivableNet;
                createTransaction(
                    $pdo,
                    $journalEntryId,
                    $vatControl,
                    VAT_RECEIVABLE_ACC_CODE,
                    $amt,
                    $description,
                    $vatPeriod['end_date'],
                    $periodId,
                    $userId,
                    0,
                    0,
                    json_encode(['vat_period_id' => $vatPeriodId])
                );
            } else {
                $amt = abs($receivableNet);
                createTransaction(
                    $pdo,
                    $journalEntryId,
                    VAT_RECEIVABLE_ACC_CODE,
                    $vatControl,
                    $amt,
                    $description,
                    $vatPeriod['end_date'],
                    $periodId,
                    $userId,
                    0,
                    0,
                    json_encode(['vat_period_id' => $vatPeriodId])
                );
            }
        }

        $stmt = $pdo->prepare("UPDATE vat_periods SET status = 'closed' WHERE id = ?;");
        $stmt->execute([$vatPeriodId]);

        createAuditLog($pdo, $userId, 'update', 'vat_periods', $vatPeriodId, "Closed VAT Period ID: $vatPeriodId");
        return ['success' => true, 'message' => "VAT Period [$vatPeriodId] closed successfully."];
    } catch (Exception $e) {
        logError($pdo, 'Close VAT Period Error: ' . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    } catch (PDOException $e) {
        logError($pdo, 'Close VAT Period DB Error: ' . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

function reopenVATPeriod($pdo, int $vatPeriodId, int $userId): array
{
    try {
        $vatPeriod = getVATPeriod($pdo, $vatPeriodId);
        if (empty($vatPeriod)) {
            throw new Exception('VAT Period not found.');
        }
        if ($vatPeriod['status'] === 'open') {
            throw new Exception('VAT Period is already open.');
        }

        $stmt = $pdo->prepare("UPDATE vat_periods SET status = 'open' WHERE id = ?;");
        $stmt->execute([$vatPeriodId]);

        $stmt2 = $pdo->prepare("
            SELECT id FROM transactions
            WHERE is_deleted = 0
              AND meta LIKE :search
        ");
        $stmt2->execute([
            ':search' => '%"vat_period_id":' . $vatPeriodId . '%'
        ]);
        $settlementTxs = $stmt2->fetchAll(PDO::FETCH_ASSOC);
        foreach ($settlementTxs as $txRow) {
            deleteTransaction($pdo, (int)$txRow['id'], $userId);
        }

        createAuditLog($pdo, $userId, 'update', 'vat_periods', $vatPeriodId, "Reopened VAT Period ID: $vatPeriodId");
        return ['success' => true, 'message' => "VAT Period [$vatPeriodId] reopened successfully."];
    } catch (Exception $e) {
        logError($pdo, 'Reopen VAT Period Error: ' . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    } catch (PDOException $e) {
        logError($pdo, 'Reopen VAT Period DB Error: ' . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

function deleteVATPeriod($pdo, int $vatPeriodId, int $userId): array
{
    try {
        $vatPeriod = getVATPeriod($pdo, $vatPeriodId);
        if (empty($vatPeriod)) {
            throw new Exception('VAT Period not found.');
        }

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM transactions
            WHERE is_deleted = 0
              AND vat_rates_id != 0
              AND transaction_date >= ?
              AND transaction_date <= ?
        ");
        $stmt->execute([$vatPeriod['start_date'], $vatPeriod['end_date']]);
        $count = (int)$stmt->fetchColumn();

        if ($count > 0) {
            throw new Exception('Cannot delete VAT Period - existing VAT transactions in that date range.');
        }

        $stmt = $pdo->prepare("UPDATE vat_periods SET is_deleted = 1 WHERE id = ?;");
        $stmt->execute([$vatPeriodId]);

        createAuditLog($pdo, $userId, 'delete', 'vat_periods', $vatPeriodId, "Deleted VAT Period ID: $vatPeriodId");
        return ['success' => true, 'message' => "VAT Period [$vatPeriodId] deleted successfully."];
    } catch (Exception $e) {
        logError($pdo, 'Delete VAT Period Error: ' . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    } catch (PDOException $e) {
        logError($pdo, 'Delete VAT Period DB Error: ' . $e->getMessage());
        return ['success' => false, 'message' => $e->getMessage()];
    }
}
