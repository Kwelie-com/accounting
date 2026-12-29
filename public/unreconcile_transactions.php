<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'transactions.php');
require_once(CORE_PATH . 'journal_entries.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'vat_rates.php');
require_once(CORE_PATH . 'users.php');
require_once('components/header.php');
$bankModuleConfig = require_once(MODULES_PATH . 'Bank/config.php');

$unallocatedAccountCode = $bankModuleConfig['unallocated_account_code'] ?? 'M13';

$errors   = [];
$success  = '';
$userId   = $_SESSION['user_id'] ?? 0;

$journalEntryId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!checkRole(['bank_accounts_reconcile'])) {
    $errors[] = 'Access denied. You do not have permission to un-reconcile transactions.';
}

$journalEntry = null;
$oldTxList    = [];
if ($journalEntryId <= 0) {
    $errors[] = "Invalid or missing journal entry ID.";
} else {
    $journalEntry = getJournalEntry($pdo, $journalEntryId);
    if (!$journalEntry) {
        $errors[] = "Journal Entry #{$journalEntryId} not found.";
    } else {
        $stmt = $pdo->prepare("
            SELECT *
            FROM transactions
            WHERE journal_entry_id = :jeId
              AND is_deleted = 0
        ");
        $stmt->execute([':jeId' => $journalEntryId]);
        $oldTxList = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$oldTxList) {
            $errors[] = "No transactions found for Journal Entry #{$journalEntryId}.";
        } else {
            if (count($oldTxList) > 2) {
                $errors[] = "This un-reconcile logic supports up to 2 transactions. Found ".count($oldTxList).".";
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unreconcile_confirm']) && empty($errors)) {
    try {
        $pdo->beginTransaction();

        $stmtDel = $pdo->prepare("
            UPDATE transactions
               SET is_deleted = 1
             WHERE journal_entry_id = :jeId
        ");
        $stmtDel->execute([':jeId' => $journalEntryId]);

        deleteJournalEntry($pdo, $journalEntryId, $userId);

        $countTx         = count($oldTxList);
        $transactionDate = $journalEntry['date'];
        $periodId        = $journalEntry['financial_period_id'];

        if ($countTx === 1) {
            $oldTx      = $oldTxList[0];
            $debitAcc   = $oldTx['debit_account'];
            $creditAcc  = $oldTx['credit_account'];
            $amount     = (float)$oldTx['amount'];
            $oldDesc    = $oldTx['description'];

            if ($debitAcc !== $unallocatedAccountCode) {
                $newDebit  = $unallocatedAccountCode;
                $newCredit = $creditAcc;
            } else {
                $newDebit  = $debitAcc;
                $newCredit = $unallocatedAccountCode;
            }

            $newTxId = createTransaction(
                $pdo,
                0,
                $newDebit,
                $newCredit,
                $amount,
                $oldDesc,
                $oldTx['transaction_date'],
                $periodId,
                $userId
            );
            if ($newTxId) {
                $pdo->prepare("UPDATE transactions SET vat_rates_id=0 WHERE id=?")
                    ->execute([$newTxId]);
            } else {
                throw new Exception("Failed to create unallocated transaction in single-transaction scenario.");
            }
        }
        elseif ($countTx === 2) {
            $txA = $oldTxList[0];
            $txB = $oldTxList[1];

            $metaA = explode('_', (string)$txA['meta']);
            $metaB = explode('_', (string)$txB['meta']);

            $bankSideA = isset($metaA[2]) ? strtolower($metaA[2]) : null;
            $bankSideB = isset($metaB[2]) ? strtolower($metaB[2]) : null;

            $nonVatLines = [];
            if ($bankSideA !== 'vat') {
                $nonVatLines[] = $txA;
            }
            if ($bankSideB !== 'vat') {
                $nonVatLines[] = $txB;
            }

            $countNonVat = count($nonVatLines);
            $combinedDesc = $journalEntry['description']
                            ? $journalEntry['description']
                            : 'Unreconciled';

            if ($countNonVat === 0) {
            } elseif ($countNonVat === 1) {
                $netTx   = $nonVatLines[0];
                $netMeta = explode('_', (string)$netTx['meta']);

                $netBankCode = isset($netMeta[1]) ? $netMeta[1] : null;
                $netBankSide = isset($netMeta[2]) ? strtolower($netMeta[2]) : null;

                if ($netBankSide === 'credit') {
                    $newDebit  = $unallocatedAccountCode;
                    $newCredit = $netBankCode;
                } else {
                    $newDebit  = $netBankCode;
                    $newCredit = $unallocatedAccountCode;
                }

                $amount  = (float)$netTx['amount'];
                $oldDesc = $netTx['description'];

                $newTxId = createTransaction(
                    $pdo,
                    0,
                    $newDebit,
                    $newCredit,
                    $amount,
                    $combinedDesc,
                    $transactionDate,
                    $periodId,
                    $userId
                );
                if ($newTxId) {
                    $pdo->prepare("UPDATE transactions SET vat_rates_id=0 WHERE id=?")
                        ->execute([$newTxId]);
                } else {
                    throw new Exception("Failed to create unallocated transaction from net line only.");
                }
            } else {
                $amt1 = (float)$nonVatLines[0]['amount'];
                $amt2 = (float)$nonVatLines[1]['amount'];
                $total = $amt1 + $amt2;

                $netMeta = explode('_', (string)$nonVatLines[0]['meta']);
                $netBankCode = isset($netMeta[1]) ? $netMeta[1] : null;
                $netBankSide = isset($netMeta[2]) ? strtolower($netMeta[2]) : null;

                if ($netBankSide === 'credit') {
                    $newDebit  = $unallocatedAccountCode;
                    $newCredit = $netBankCode;
                } else {
                    $newDebit  = $netBankCode;
                    $newCredit = $unallocatedAccountCode;
                }

                $newTxId = createTransaction(
                    $pdo,
                    0,
                    $newDebit,
                    $newCredit,
                    $total,
                    $combinedDesc,
                    $transactionDate,
                    $periodId,
                    $userId
                );
                if ($newTxId) {
                    $pdo->prepare("UPDATE transactions SET vat_rates_id=0 WHERE id=?")
                        ->execute([$newTxId]);
                } else {
                    throw new Exception("Failed to create unallocated transaction from combined net lines.");
                }
            }
        }

        $pdo->commit();
        $success = "Journal Entry #{$journalEntryId} has been successfully un-reconciled!";
    } catch (Exception $e) {
        $pdo->rollBack();
        $errors[] = "Un-reconcile error: " . $e->getMessage();
    }
}
?>
<h1>Unreconcile Transactions</h1>

<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $err): ?>
            <p><?php echo htmlspecialchars($err); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($success): ?>
    <div class="success">
        <p><?php echo htmlspecialchars($success); ?></p>
    </div>
    <p><a href="reconcile_transactions.php" class="button">Back to Reconcile</a></p>

<?php else: ?>

    <?php if ($journalEntry && $oldTxList && empty($errors)): ?>
        <p>You are about to un-reconcile <strong>Journal Entry #<?php echo (int)$journalEntryId; ?></strong>.</p>
        <p>All transactions in this Journal Entry will be removed,
           and a new “unallocated” transaction will be created to reverse
           the effect.</p>
        <p>This cannot be undone. Are you sure?</p>
        <p>
            <a href="documents.php?entity_type=bank_journal_entry&entity_id=<?php echo (int)$journalEntryId; ?>" class="button">View Documents</a>
        </p>

        <div class="table-scroll">
        <table class="sortable">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Description</th>
                    <th>Debit Account</th>
                    <th>Credit Account</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($oldTxList as $tx): ?>
                <?php
                $dr   = $tx['debit_account'];
                $cr   = $tx['credit_account'];
                $amt  = (float)$tx['amount'];
                $date = $tx['transaction_date'];
                $desc = $tx['description'];
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($date); ?></td>
                    <td><?php echo htmlspecialchars($desc); ?></td>
                    <td><?php echo htmlspecialchars($dr); ?></td>
                    <td><?php echo htmlspecialchars($cr); ?></td>
                    <td><?php echo number_format($amt, 2); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>

        <form method="POST">
            <button type="submit" name="unreconcile_confirm" class="button">Un-Reconcile Journal Entry</button>
            <a href="reconcile_transactions.php" class="button">Cancel</a>
        </form>

    <?php else: ?>
    <?php endif; ?>

<?php endif; ?>

<style>
.alert {
    background-color: var(--color-alert-bg);
    color: var(--color-alert-text);
    padding: 10px;
    margin-bottom: 5px;
    border-radius: 4px;
}
.success {
    background-color: var(--color-success-bg);
    color: var(--color-success-text);
    padding: 10px;
    margin-bottom: 5px;
    border-radius: 4px;
}
button, .button {
    background-color: var(--color-primary);
    color: var(--color-surface);
    border: none;
    border-radius: 4px;
    cursor: pointer;
    text-decoration: none;
    padding: 8px 12px;
    margin-right: 5px;
}
.button:hover {
    background-color: var(--color-primary-hover);
}
table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 20px;
    background-color: var(--color-surface);
}
table th, table td {
    padding: 10px;
    border: 1px solid var(--color-table-border);
    vertical-align: middle;
}
table th {
    background-color: var(--color-primary);
    color: var(--color-surface);
}
table tr:hover {
    background-color: var(--color-row-hover);
}
</style>

<?php require_once('components/footer.php'); ?>
