<?php
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'transactions.php');
require_once(CORE_PATH . 'audit_logs.php');
require_once(CORE_PATH . 'error_handling.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'vat_periods.php');

function createJournalEntry($pdo, string $description, string $date, int $financialPeriodId, int $userId): int
{
    try {
        if (isFinancialPeriodClosed($pdo, $financialPeriodId)) {
            throw new InvalidArgumentException('Cannot create journal entry in a closed financial period.');
        }

        $stmt = $pdo->prepare("INSERT INTO journal_entries (description, date, financial_period_id, created_by) VALUES (?, ?, ?, ?);");
        $stmt->execute([$description, $date, $financialPeriodId, $userId]);
        $journalEntryId = (int)$pdo->lastInsertId();

        createAuditLog($pdo, $userId, 'create', 'journal_entries', $journalEntryId, "Created Journal Entry: $description");

        do_action('JOURNAL_ENTRY_CREATED', [
            'pdo' => $pdo,
            'id' => $journalEntryId,
            'description' => $description,
            'date' => $date,
            'financial_period_id' => $financialPeriodId,
            'created_by' => $userId,
        ]);

        return $journalEntryId;
    } catch (InvalidArgumentException $e) {
        logError($pdo, 'Validation Error in Create Journal Entry: ' . $e->getMessage());
        return 0;
    } catch (PDOException $e) {
        logError($pdo, 'Create Journal Entry Error: ' . $e->getMessage());
        return 0;
    }
}

function getJournalEntry($pdo, int $journalEntryId): array
{
    try {
        $stmt = $pdo->prepare("SELECT * FROM journal_entries WHERE id = ?;");
        $stmt->execute([$journalEntryId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        logError($pdo, 'Get Journal Entry Error: ' . $e->getMessage());
        return [];
    }
}

function listJournalEntries($pdo, array $filters = []): array
{
    try {
        $query = "SELECT * FROM journal_entries WHERE is_deleted = 0";
        $params = [];
        if (isset($filters['financial_period_id'])) {
            $query .= " AND financial_period_id = ?";
            $params[] = $filters['financial_period_id'];
        }
        if (isset($filters['date_from'])) {
            $query .= " AND date >= ?";
            $params[] = $filters['date_from'];
        }
        if (isset($filters['date_to'])) {
            $query .= " AND date <= ?";
            $params[] = $filters['date_to'];
        }
        $query .= " ORDER BY date DESC";
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        logError($pdo, 'List Journal Entries Error: ' . $e->getMessage());
        return [];
    }
}

function updateJournalEntry($pdo, int $journalEntryId, string $description, string $date, int $userId): bool
{
    try {
        $entry = getJournalEntry($pdo, $journalEntryId);
        if (empty($entry)) {
            throw new InvalidArgumentException('Journal entry not found.');
        }
        $periodId = (int)$entry['financial_period_id'];
        if (isFinancialPeriodClosed($pdo, $periodId)) {
            throw new InvalidArgumentException('Cannot update a journal entry in a closed financial period.');
        }

        if (!empty($entry['is_closing'])) {
            throw new InvalidArgumentException('Cannot edit a system-generated closing journal entry.');
        }
        if (!empty($entry['is_opening'])) {
            throw new InvalidArgumentException('Cannot edit a system-generated opening journal entry.');
        }

        if (isDateInClosedVATPeriod($pdo, $date)) {
            throw new InvalidArgumentException('Cannot update a journal entry to a date in a closed VAT period.');
        }

        $stmt = $pdo->prepare("UPDATE journal_entries SET description = ?, date = ? WHERE id = ?;");
        $stmt->execute([$description, $date, $journalEntryId]);

        createAuditLog($pdo, $userId, 'update', 'journal_entries', $journalEntryId, "Updated Journal Entry: $description");

        do_action('JOURNAL_ENTRY_UPDATED', [
            'pdo' => $pdo,
            'id' => $journalEntryId,
            'description' => $description,
            'date' => $date,
            'old' => $entry,
        ]);

        return true;
    } catch (InvalidArgumentException $e) {
        logError($pdo, 'Validation Error in Update Journal Entry: ' . $e->getMessage());
        return false;
    } catch (PDOException $e) {
        logError($pdo, 'Update Journal Entry Error: ' . $e->getMessage());
        return false;
    }
}

function deleteJournalEntry($pdo, int $journalEntryId, int $userId): bool
{
    try {
        $result = listTransactions($pdo, ['journal_entry_id' => $journalEntryId]);
        $activeTransactions = $result['transactions'] ?? [];

        $activeTransactions = array_filter($activeTransactions, function($transaction) {
            return isset($transaction['is_deleted']) && $transaction['is_deleted'] == 0;
        });

        if (count($activeTransactions) > 0) {
            return false;
        }

        $entry = getJournalEntry($pdo, $journalEntryId);
        if (empty($entry)) {
            throw new InvalidArgumentException('Journal entry not found.');
        }
        $periodId = (int)$entry['financial_period_id'];
        if (isFinancialPeriodClosed($pdo, $periodId)) {
            throw new InvalidArgumentException('Cannot delete a journal entry in a closed financial period.');
        }
        if (isDateInClosedVATPeriod($pdo, $entry['date'])) {
            throw new InvalidArgumentException('Cannot delete a journal entry whose date is in a closed VAT period.');
        }

        if (!empty($entry['is_closing'])) {
            throw new InvalidArgumentException('Cannot delete a system-generated closing journal entry.');
        }
        if (!empty($entry['is_opening'])) {
            throw new InvalidArgumentException('Cannot delete a system-generated opening journal entry.');
        }

        $stmt = $pdo->prepare("UPDATE journal_entries SET is_deleted = 1 WHERE id = ?;");
        $stmt->execute([$journalEntryId]);

        createAuditLog($pdo, $userId, 'delete', 'journal_entries', $journalEntryId, "Deleted Journal Entry ID: $journalEntryId");

        do_action('JOURNAL_ENTRY_DELETED', [
            'pdo' => $pdo,
            'id' => $journalEntryId,
            'entry' => $entry,
        ]);

        return true;
    } catch (InvalidArgumentException $e) {
        logError($pdo, 'Validation Error in Delete Journal Entry: ' . $e->getMessage());
        return false;
    } catch (PDOException $e) {
        logError($pdo, 'Delete Journal Entry Error: ' . $e->getMessage());
        return false;
    }
}
