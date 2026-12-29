<?php
require_once(CORE_PATH . 'error_handling.php');

function validateAccountData(array $data): bool
{
    if (empty($data['code']) || empty($data['name']) || empty($data['account_type'])) {
        return false;
    }
    return true;
}

function validateJournalEntryData(array $data): bool
{
    if (empty($data['description']) || empty($data['date']) || empty($data['financial_period_id'])) {
        return false;
    }
    return true;
}

function validateTransactionData(array $data): bool
{
    if (empty($data['journal_entry_id']) || empty($data['debit_account']) || empty($data['credit_account']) || empty($data['amount']) || empty($data['transaction_date'])) {
        return false;
    }
    return true;
}

function validateUserData(array $data): bool
{
    if (empty($data['username']) || empty($data['email']) || empty($data['password'])) {
        return false;
    }
    return true;
}

function formatCurrency(float $amount): string
{
    return number_format($amount, 2, '.', ',');
}

function hashPassword(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT);
}

function verifyPassword(string $password, string $hash): bool
{
    return password_verify($password, $hash);
}

function generateAuthToken(int $userId): string
{
    return base64_encode(random_bytes(32)) . '.' . $userId;
}

function verifyAuthToken(string $token): bool
{
    return !empty($token);
}


function isVATPeriodSubmitted($pdo, int $vatPeriodId): bool
{
    try {
        $stmt = $pdo->prepare("SELECT status FROM vat_periods WHERE id = ?;");
        $stmt->execute([$vatPeriodId]);
        $status = $stmt->fetchColumn();
        return $status === 'closed';
    } catch (PDOException $e) {
        logError($pdo, 'Is VAT Period Submitted Error: ' . $e->getMessage());
        return false;
    }
}

function getCurrentFinancialPeriod($pdo): array
{
    try {
        $stmt = $pdo->prepare("SELECT * FROM financial_periods WHERE is_closed = 0 ORDER BY start_date DESC LIMIT 1;");
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        logError($pdo, 'Get Current Financial Period Error: ' . $e->getMessage());
        return [];
    }
}

function getCurrentVATPeriod($pdo): array
{
    try {
        $stmt = $pdo->prepare("SELECT * FROM vat_periods WHERE status = 'open' ORDER BY start_date DESC LIMIT 1;");
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        logError($pdo, 'Get Current VAT Period Error: ' . $e->getMessage());
        return [];
    }
}

function ensureUnallocatedJournalBucket($pdo): bool
{
    try {
        $pdo->exec(
            "INSERT OR IGNORE INTO journal_entries
                (id, description, date, financial_period_id, created_by, is_deleted, module_id, is_closing, is_opening)
             SELECT 0, 'System — Unallocated Transactions Bucket', fp.start_date, fp.id, u.id, 1, 0, 0, 0
             FROM (SELECT id, start_date FROM financial_periods ORDER BY id LIMIT 1) fp,
                  (SELECT id FROM users ORDER BY id LIMIT 1) u"
        );
        return true;
    } catch (PDOException $e) {
        logError($pdo, 'Ensure Unallocated Bucket Error: ' . $e->getMessage());
        return false;
    }
}
?>
