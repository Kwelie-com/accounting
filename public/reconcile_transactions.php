<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'transactions.php');
require_once(CORE_PATH . 'vat_rates.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'journal_entries.php');
require_once(CORE_PATH . 'vat_periods.php');
require_once(CORE_PATH . 'documents.php');
require_once('components/header.php');
require_once('components/account_functions.php');
require_once('components/smart_account_picker.php');
$bankModuleConfig = require_once(MODULES_PATH . 'Bank/config.php');

$bankAccountParent      = $bankModuleConfig['bank_account_parent']      ?? 'B60';
$unallocatedAccountCode = $bankModuleConfig['unallocated_account_code'] ?? 'M13';

$errors = [];
$success = '';

$jId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$tId = isset($_GET['transaction_id']) ? (int)$_GET['transaction_id'] : 0;

if ($jId !== 0) {
    header("Location: unreconcile_transactions.php?id={$jId}&transaction_id={$tId}");
    exit;
}

if (!checkRole(['bank_accounts_reconcile'])) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to reconcile transactions.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Reconcile Transactions</h1>
    <div id="message-container" class="sticky-message">
        <?php if (!empty($errors)): ?>
            <div class="alert">
                <?php foreach ($errors as $error): ?>
                    <p><?php echo nl2br(htmlspecialchars($error)); ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php require_once('components/footer.php'); ?>
    <?php
    exit;
}


function restoreReconcileStateFromSession() {
    if (!isset($_SESSION['reconcile_state'])) {
        $_SESSION['reconcile_state'] = [];
    }

    if (isset($_GET['sort_col']) && $_GET['sort_col'] !== '') {
        $_SESSION['reconcile_state']['sort_col'] = $_GET['sort_col'];
    }
    if (isset($_GET['sort_dir']) && in_array(strtolower($_GET['sort_dir']), ['asc','desc'])) {
        $_SESSION['reconcile_state']['sort_dir'] = strtolower($_GET['sort_dir']);
    }

    return $_SESSION['reconcile_state'];
}

$reconcileState = restoreReconcileStateFromSession();
$sortCol = $reconcileState['sort_col'] ?? '';
$sortDir = $reconcileState['sort_dir'] ?? 'asc';

$userId = $_SESSION['user_id'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (isset($_POST['reconcile_transaction'])) {
        $transactionId   = (int)$_POST['transaction_id'];
        $newAccountCode  = trim($_POST['new_account']);
        $isVatApplicable = isset($_POST['is_vat_applicable']) ? 1 : 0;
        $vatRateId       = isset($_POST['vat_rate']) ? (int)$_POST['vat_rate'] : 0;
        $journalEntryId  = 0;

        if ($newAccountCode === '') {
            $errors[] = "Please search for and select an account to reconcile to.";
        }

        $pendingDocId = 0;
        if ($newAccountCode !== '' && !empty($_FILES['receipt_file']['name'])) {
            $up = document_upload($pdo, $userId, $_FILES['receipt_file'], null, null, null);
            if ($up['ok']) {
                $pendingDocId = $up['id'];
            } else {
                $errors[] = 'Receipt upload failed: ' . $up['error'];
            }
        } elseif ($newAccountCode !== '' && !empty($_POST['existing_doc_id'])) {
            $existingDoc = document_get($pdo, (int)$_POST['existing_doc_id']);
            if ($existingDoc && $existingDoc['entity_type'] === null) {
                $pendingDocId = (int)$existingDoc['id'];
            } else {
                $errors[] = 'The selected document is not available (it may already be assigned or deleted).';
            }
        }

        $transaction = getTransaction($pdo, $transactionId);
        if (!$transaction) {
            $errors[] = "Transaction not found.";
        } else {
            if ($transaction['debit_account'] === $unallocatedAccountCode) {
                $originalDebit  = $unallocatedAccountCode;
                $originalCredit = $transaction['credit_account'];
            } elseif ($transaction['credit_account'] === $unallocatedAccountCode) {
                $originalDebit  = $transaction['debit_account'];
                $originalCredit = $unallocatedAccountCode;
            } else {
                $errors[] = "Transaction is not allocated to the Unallocated Account ($unallocatedAccountCode).";
            }

            if (empty($errors)) {
                $transactionDate = $transaction['transaction_date'];
                $periodId        = getFinancialPeriodIdByDate($pdo, $transactionDate);
                if (!$periodId) {
                    $errors[] = "No financial period found for date $transactionDate.";
                } else {
                    $description    = $transaction['description'] ?? 'Reconciled';
                    $journalEntryId = createJournalEntry($pdo, $description, $transactionDate, $periodId, $userId);
                    if (!$journalEntryId) {
                        $errors[] = "Failed to create journal entry.";
                    } else {
                        $originalModuleId = $transaction['module_id'] ?? 0;
                        if ($originalModuleId > 0) {
                            $updateJE = $pdo->prepare("UPDATE journal_entries SET module_id = ? WHERE id = ?");
                            $updateJE->execute([$originalModuleId, $journalEntryId]);
                        }

                        $bankAccountCode = ($originalDebit === $unallocatedAccountCode)
                                           ? $originalCredit
                                           : $originalDebit;
                        $gross = (float)$transaction['amount'];

$stmt = $pdo->prepare("SELECT id FROM modules WHERE path = 'Bank'");
$stmt->execute();
$bankModule = $stmt->fetch(PDO::FETCH_ASSOC);
$bankModuleId = $bankModule['id'] ?? 0;

                        if (!$isVatApplicable) {
                            $debitAcc  = ($originalDebit === $unallocatedAccountCode) ? $newAccountCode : $bankAccountCode;
                            $creditAcc = ($originalDebit === $unallocatedAccountCode) ? $bankAccountCode : $newAccountCode;

                            $res = createTransaction(
                                $pdo,
                                $journalEntryId,
                                $debitAcc,
                                $creditAcc,
                                $gross,
                                $description,
                                $transactionDate,
                                $periodId,
                                $userId,
                                $bankModuleId,
                                0
                            );
                            if (!$res) {
                                $errors[] = "Failed to reconcile transaction (non-VAT).";
                            } else {
                                $bankSide = ($creditAcc === $bankAccountCode) ? 'credit' : 'debit';
                                $metaValue = "{$transactionId}_{$bankAccountCode}_{$bankSide}";

                                $stmtMeta = $pdo->prepare("UPDATE transactions SET meta = ? WHERE id = ?");
                                $stmtMeta->execute([$metaValue, $res]);

                                deleteTransaction($pdo, $transactionId, $userId);
                                $success = "Transaction reconciled without VAT.";
                            }
                        } else {
                            if ($vatRateId <= 0) {
                                $errors[] = "Please select a valid VAT Rate.";
                            } else {
                                $vatRateInfo = getVATRate($pdo, $vatRateId);
                                if (!$vatRateInfo) {
                                    $errors[] = "Invalid VAT Rate selected.";
                                } else {
                                    $vatRateValue = (float)$vatRateInfo['rate_value'];


                                    $net = $gross / (1 + ($vatRateValue / 100.0));
                                    $vat = $gross - $net;

                                    $stmt = $pdo->prepare("
                                        SELECT * FROM vat_periods
                                        WHERE start_date <= ? AND end_date >= ?
                                          AND status = 'open'
                                        LIMIT 1
                                    ");
                                    $stmt->execute([$transactionDate, $transactionDate]);
                                    $vatPeriod = $stmt->fetch(PDO::FETCH_ASSOC);
                                    if (!$vatPeriod) {
                                        $errors[] = "No open VAT period found for transaction date $transactionDate.";
                                    }

                                    if (empty($errors)) {
                                        $newAccData  = getAccount($pdo, $newAccountCode);
                                        $accountType = strtolower($newAccData['account_type'] ?? '');

                                        if ($originalDebit === $unallocatedAccountCode) {
                                            $tidTotal = createTransaction(
                                                $pdo,
                                                $journalEntryId,
                                                $newAccountCode,
                                                $bankAccountCode,
                                                $gross,
                                                $description,
                                                $transactionDate,
                                                $periodId,
                                                $userId,
                                                $bankModuleId,
                                                $vatRateId
                                            );

                                            if ($tidTotal) {
                                                $bankSide = ($bankAccountCode === $bankAccountCode) ? 'credit' : 'debit';
                                                $metaValue = "{$transactionId}_{$bankAccountCode}_{$bankSide}";
                                                $pdo->prepare("UPDATE transactions SET meta = ? WHERE id = ?")
                                                    ->execute([$metaValue, $tidTotal]);
                                            }
                                        } else {
                                            $tidTotal = createTransaction(
                                                $pdo,
                                                $journalEntryId,
                                                $bankAccountCode,
                                                $newAccountCode,
                                                $gross,
                                                $description,
                                                $transactionDate,
                                                $periodId,
                                                $userId,
                                                $bankModuleId,
                                                $vatRateId
                                            );

                                            if ($tidTotal) {
                                                $bankSide = ($bankAccountCode === $bankAccountCode) ? 'debit' : 'credit';
                                                $metaValue = "{$transactionId}_{$bankAccountCode}_{$bankSide}";
                                                $pdo->prepare("UPDATE transactions SET meta = ? WHERE id = ?")
                                                    ->execute([$metaValue, $tidTotal]);
                                            }
                                        }

                                        if (!$tidTotal) {
                                            $errors[] = 'Failed to insert the total line (VAT).';
                                        }

                                        if ($accountType === 'expense') {
                                            $tidVat = createTransaction(
                                                $pdo,
                                                $journalEntryId,
                                                VAT_RECEIVABLE_ACC_CODE,
                                                $newAccountCode,
                                                $vat,
                                                $description . ' (VAT)',
                                                $transactionDate,
                                                $periodId,
                                                $userId,
                                                $bankModuleId,
                                                $vatRateId
                                            );

                                            if ($tidVat) {
                                                $pdo->prepare("UPDATE transactions SET meta = ? WHERE id = ?")
                                                    ->execute(["{$transactionId}_{$bankAccountCode}_vat", $tidVat]);
                                            }
                                        } elseif (in_array($accountType, ['revenue','income'])) {
                                            $tidVat = createTransaction(
                                                $pdo,
                                                $journalEntryId,
                                                $newAccountCode,
                                                VAT_PAYABLE_ACC_CODE,
                                                $vat,
                                                $description . ' (VAT)',
                                                $transactionDate,
                                                $periodId,
                                                $userId,
                                                $bankModuleId,
                                                $vatRateId
                                            );

                                            if ($tidVat) {
                                                $pdo->prepare("UPDATE transactions SET meta = ? WHERE id = ?")
                                                    ->execute(["{$transactionId}_{$bankAccountCode}_vat", $tidVat]);
                                            }
                                        } else {
                                            $tidVat = false;
                                            $errors[] = 'Secondary account is not expense or revenue; cannot allocate VAT.';
                                        }

                                        if (!$tidVat) {
                                            if (!isset($errors[0])) {
                                                $errors[] = 'Failed to insert the VAT portion.';
                                            }
                                        } else if (empty($errors)) {
                                            deleteTransaction($pdo, $transactionId, $userId);
                                            $success = "Transaction reconciled with VAT in a new journal entry.";
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        if ($pendingDocId > 0 && $journalEntryId > 0 && !empty($success)) {
            $assign = document_assign($pdo, $pendingDocId, 'bank_journal_entry', (string)$journalEntryId);
            if ($assign['ok']) {
                $success .= ' Receipt attached.';
            } else {
                $errors[] = 'Reconciled, but the document could not be attached: ' . $assign['error'];
            }
        }
    }
    elseif (isset($_POST['split_transaction'])) {
        $transactionId = (int)$_POST['transaction_id'];
        $amount1       = floatval($_POST['split_amount']);

        $transaction = getTransaction($pdo, $transactionId);
        if (!$transaction) {
            $errors[] = "Transaction not found.";
        } elseif (!canPostToPeriod($pdo, (int)$transaction['period_id'])) {
            $errors[] = "Cannot split transaction: financial period is closed.";
        } else {
            $originalAmount = $transaction['amount'];
            $amount2        = $originalAmount - $amount1;

            if ($amount1 <= 0 || $amount2 <= 0) {
                $errors[] = "Invalid split amounts.";
            } else {
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare("
                        UPDATE transactions
                        SET amount = :amt,
                            description = description || '_1'
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':amt' => $amount1,
                        ':id'  => $transactionId
                    ]);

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
                            is_deleted,
                            module_id,
                            vat_rates_id
                        ) VALUES (
                            :journal_entry_id,
                            :debit_account,
                            :credit_account,
                            :amount,
                            :description,
                            :transaction_date,
                            :period_id,
                            :created_by,
                            0,
                            :module_id,
                            :vat_rates_id
                        )
                    ");
                    $stmt->execute([
                        ':journal_entry_id' => $transaction['journal_entry_id'],
                        ':debit_account'    => $transaction['debit_account'],
                        ':credit_account'   => $transaction['credit_account'],
                        ':amount'           => $amount2,
                        ':description'      => ($transaction['description'] ?? '') . '_2',
                        ':transaction_date' => $transaction['transaction_date'],
                        ':period_id'        => $transaction['period_id'],
                        ':created_by'       => $_SESSION['user_id'],
                        ':module_id'        => $transaction['module_id'] ?? 0,
                        ':vat_rates_id'     => $transaction['vat_rates_id'] ?? 0
                    ]);

                    $pdo->commit();
                    $success = "Transaction has been successfully split.";
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $errors[] = "Error splitting transaction: " . $e->getMessage();
                }
            }
        }
    }
    elseif (isset($_POST['delete_transaction'])) {
        $transactionId = (int)$_POST['transaction_id'];
        $transaction   = getTransaction($pdo, $transactionId);
        if (!$transaction) {
            $errors[] = "Transaction not found.";
        } else {
            $deleted = deleteTransaction($pdo, $transactionId, $userId);
            if ($deleted) {
                $success = "Transaction has been deleted.";
            } else {
                $errors[] = "Failed to delete transaction.";
            }
        }
    }
}

$stmt = $pdo->prepare("SELECT * FROM accounts WHERE parent = :parent");
$stmt->execute([':parent' => $bankAccountParent]);
$bankAccounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

$transactionsByBankAccount = [];

foreach ($bankAccounts as $bankAccount) {
    $bankCode = $bankAccount['code'];
    $stmt = $pdo->prepare("
        SELECT t.*
        FROM transactions t
        WHERE (
            (t.debit_account = :bank_code AND t.credit_account = :unallocated)
            OR (t.credit_account = :bank_code AND t.debit_account = :unallocated)
        )
        AND t.is_deleted = 0
        AND t.journal_entry_id = 0
    ");
    $stmt->execute([
        ':bank_code'   => $bankCode,
        ':unallocated' => $unallocatedAccountCode
    ]);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($transactions)) {
        $transactionsByBankAccount[$bankCode] = [
            'bank_account' => $bankAccount,
            'transactions' => $transactions
        ];
    }
}

$vatRates = listVATRates($pdo);
?>
<h1>Reconcile Transactions</h1>

<div id="message-container" class="sticky-message">
    <?php if (!empty($errors)): ?>
        <div class="alert">
            <?php foreach ($errors as $error): ?>
                <p><?php echo nl2br(htmlspecialchars($error)); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="success">
            <p><?php echo nl2br(htmlspecialchars($success)); ?></p>
        </div>
    <?php endif; ?>
</div>

<?php
if (!empty($transactionsByBankAccount)):
    foreach ($transactionsByBankAccount as $bankCode => $bankData):
        $bankAcct     = $bankData['bank_account'];
        $transactions = $bankData['transactions'];

        $allowedSortCols = ['transaction_date','description','amount'];
        $currentSortCol  = in_array($sortCol, $allowedSortCols) ? $sortCol : 'transaction_date';
        $currentSortDir  = ($sortDir === 'desc') ? 'desc' : 'asc';

        usort($transactions, function($a, $b) use ($currentSortCol, $currentSortDir) {
            $valA = $a[$currentSortCol] ?? '';
            $valB = $b[$currentSortCol] ?? '';
            if ($currentSortCol === 'amount') {
                $valA = (float)$valA;
                $valB = (float)$valB;
            }
            if ($valA == $valB) return 0;
            if ($currentSortDir === 'asc') {
                return ($valA < $valB) ? -1 : 1;
            } else {
                return ($valA > $valB) ? -1 : 1;
            }
        });
?>
        <h2><?php echo htmlspecialchars($bankAcct['name']); ?> (<?php echo htmlspecialchars($bankAcct['code']); ?>)</h2>
        <div class="table-scroll">
        <table class="sortable" data-bank-code="<?php echo htmlspecialchars($bankAcct['code']); ?>">
            <thead>
            <tr>
                <th>
                    <a href="?sort_col=transaction_date&sort_dir=<?php echo ($currentSortCol === 'transaction_date' && $currentSortDir === 'asc') ? 'desc' : 'asc'; ?>">
                        Date <?php if ($currentSortCol==='transaction_date') echo $currentSortDir==='asc'? '▲':'▼'; ?>
                    </a>
                </th>
                <th>
                    <a href="?sort_col=description&sort_dir=<?php echo ($currentSortCol === 'description' && $currentSortDir === 'asc') ? 'desc' : 'asc'; ?>">
                        Description <?php if ($currentSortCol==='description') echo $currentSortDir==='asc'? '▲':'▼'; ?>
                    </a>
                </th>
                <th>
                    <a href="?sort_col=amount&sort_dir=<?php echo ($currentSortCol === 'amount' && $currentSortDir === 'asc') ? 'desc' : 'asc'; ?>">
                        Amount (DR/CR) <?php if ($currentSortCol==='amount') echo $currentSortDir==='asc'? '▲':'▼'; ?>
                    </a>
                </th>
                <th>Reallocate To</th>
                <th>Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($transactions as $trow): ?>
                <?php
                $rowId = (int)$trow['id'];
                $highlightClass = ($rowId === $tId) ? 'highlight-row' : '';

                $drCr = ($trow['credit_account'] === $bankAcct['code']) ? 'DR' : 'CR';
                ?>
                <tr id="transaction-row-<?php echo $rowId; ?>" class="<?php echo $highlightClass; ?>">
                    <td><?php echo htmlspecialchars($trow['transaction_date']); ?></td>
                    <td><?php echo htmlspecialchars($trow['description']); ?></td>
                    <td><?php echo htmlspecialchars(number_format($trow['amount'], 2)) . ' ' . $drCr; ?></td>
                    <td>
                        <form action="reconcile_transactions.php" method="POST" class="reconcile-form" enctype="multipart/form-data" style="margin-bottom:0;">
                            <input type="hidden" name="transaction_id" value="<?php echo $rowId; ?>">
                            <?php
                            renderSmartAccountPicker($pdo, [
                                'id'          => 'new_account-' . $rowId,
                                'name'        => 'new_account',
                                'label'       => '',
                                'context'     => 'reconcile',
                                'required'    => true,
                                'value'       => '',
                                'description' => '',
                            ]);
                            ?>

                            <div class="vat-section" style="display: none; margin-top: 5px;">
                                <label style="display: inline-block; margin-right: 10px;">
                                    <input type="checkbox" name="is_vat_applicable" value="1" class="vat-checkbox"> Apply VAT
                                </label>

                                <label for="vat_rate" class="vat-rate-label" style="display: none;">VAT Rate:</label>
                                <select name="vat_rate" class="vat-rate-select" style="display: none;">
                                    <option value="0">Select VAT Rate</option>
                                    <?php foreach ($vatRates as $vr): ?>
                                        <option value="<?php echo (int)$vr['id']; ?>">
                                            <?php echo htmlspecialchars($vr['rate_name']) . ' (' . htmlspecialchars($vr['rate_value']) . '%)'; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="receipt-section" style="margin-top:8px;">
                                <label style="display:block; margin-bottom:4px; font-weight:600;">Receipt / supporting document (optional)</label>
                                <div class="receipt-modes">
                                    <label><input type="radio" name="receipt_mode_<?php echo $rowId; ?>" value="upload" checked> Upload new</label>
                                    <label style="margin-left:12px;"><input type="radio" name="receipt_mode_<?php echo $rowId; ?>" value="existing"> From Inbox</label>
                                </div>
                                <div class="receipt-upload-wrap" data-receipt-upload="<?php echo $rowId; ?>">
                                    <input type="file" name="receipt_file" accept="application/pdf,image/jpeg,image/png">
                                    <div class="receipt-preview" id="receipt-preview-upload-<?php echo $rowId; ?>"></div>
                                </div>
                                <div class="receipt-existing-wrap" data-receipt-existing="<?php echo $rowId; ?>" style="display:none;">
                                    <input type="hidden" name="existing_doc_id" id="existing-doc-<?php echo $rowId; ?>" value="">
                                    <button type="button" class="button-sm" data-doc-picker="<?php echo $rowId; ?>">Browse Inbox…</button>
                                    <span class="receipt-selected-label" id="doc-label-<?php echo $rowId; ?>"></span>
                                    <div class="receipt-preview" id="receipt-preview-existing-<?php echo $rowId; ?>"></div>
                                </div>
                            </div>
                    </td>
                    <td>
                            <button type="submit" name="reconcile_transaction" class="button">Reconcile</button>
                            <button type="button"
                                    class="button split-button"
                                    data-transaction-id="<?php echo $rowId; ?>"
                                    data-transaction-amount="<?php echo htmlspecialchars($trow['amount']); ?>">
                                Split
                            </button>
                        </form>
                        <form action="reconcile_transactions.php" method="POST" style="display:inline-block; margin-top:5px;">
                            <input type="hidden" name="transaction_id" value="<?php echo $rowId; ?>">
                            <button type="submit" name="delete_transaction" class="button delete-button"
                                    onclick="return confirm('Are you sure you want to delete this transaction?');">
                                Delete
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <hr>
<?php
    endforeach;
else:
    echo "<p>No transactions to reconcile.</p>";
endif;
?>

<div id="splitModal" class="split-modal">
    <div class="split-modal-content">
        <span class="close-button">&times;</span>
        <h2>Split Transaction</h2>
        <form id="splitForm" action="reconcile_transactions.php" method="POST">
            <input type="hidden" name="transaction_id" id="splitTransactionId">
            <label for="splitAmount">Amount for First Transaction:</label>
            <input type="number" name="split_amount" id="splitAmount" step="0.01" min="0.01" required>
            <div class="button-group">
                <button type="submit" name="split_transaction" class="button">OK</button>
                <button type="button" class="button cancel-button">Cancel</button>
            </div>
        </form>
    </div>
</div>

<div id="docPickerModal" class="split-modal">
    <div class="split-modal-content doc-picker-content">
        <span class="close-button" id="docPickerClose">&times;</span>
        <h2>Select a document from the Inbox</h2>
        <input type="text" id="docPickerSearch" placeholder="Search by name…" style="width:100%; margin-bottom:8px;">
        <div id="docPickerList" class="doc-picker-list"></div>
        <div class="button-group" style="margin-top:10px;">
            <button type="button" class="button cancel-button" id="docPickerCancel">Cancel</button>
        </div>
    </div>
</div>

<script src="js/account_picker_smart.js" defer></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    function syncVatSection(picker, accType) {
        const form = picker.closest('.reconcile-form');
        if (!form) return;
        const vatSection    = form.querySelector('.vat-section');
        const vatCheckbox   = form.querySelector('.vat-checkbox');
        const vatRateLabel  = form.querySelector('.vat-rate-label');
        const vatRateSelect = form.querySelector('.vat-rate-select');
        if (!vatSection) return;
        if (accType === 'expense' || accType === 'revenue') {
            vatSection.style.display = 'block';
        } else {
            vatSection.style.display = 'none';
            if (vatCheckbox)   { vatCheckbox.checked = false; }
            if (vatRateSelect) { vatRateSelect.selectedIndex = 0; }
            if (vatRateLabel)  { vatRateLabel.style.display = 'none'; }
            if (vatRateSelect) { vatRateSelect.style.display = 'none'; }
        }
    }
    document.addEventListener('accountpicker:select', function (e) {
        const picker = e.target.closest ? e.target.closest('.account-picker') : null;
        if (picker) { syncVatSection(picker, e.detail.type); }
    });
    document.addEventListener('accountpicker:clear', function (e) {
        const picker = e.target.closest ? e.target.closest('.account-picker') : null;
        if (picker) { syncVatSection(picker, ''); }
    });

    const messageContainer = document.getElementById('message-container');
    if (messageContainer) {
        setTimeout(() => {
            messageContainer.style.display = 'none';
        }, 7000);
        messageContainer.addEventListener('click', () => {
            messageContainer.style.display = 'none';
        });
    }

    if (sessionStorage.getItem('reconcile_scrollPosition')) {
        window.scrollTo(0, parseInt(sessionStorage.getItem('reconcile_scrollPosition'), 10));
    }
    window.addEventListener('scroll', function() {
        sessionStorage.setItem('reconcile_scrollPosition', window.scrollY.toString());
    });

    document.querySelectorAll('.reconcile-form').forEach(form => {
        const vatCheckbox   = form.querySelector('.vat-checkbox');
        const vatRateLabel  = form.querySelector('.vat-rate-label');
        const vatRateSelect = form.querySelector('.vat-rate-select');

        if (vatCheckbox) {
            vatCheckbox.addEventListener('change', function() {
                if (vatCheckbox.checked) {
                    vatRateLabel.style.display  = 'inline-block';
                    vatRateSelect.style.display = 'inline-block';
                } else {
                    vatRateLabel.style.display  = 'none';
                    vatRateSelect.style.display = 'none';
                    vatRateSelect.selectedIndex = 0;
                }
            });
        }
    });

    const splitButtons     = document.querySelectorAll('.split-button');
    const splitModal       = document.getElementById('splitModal');
    const splitTxIdInput   = document.getElementById('splitTransactionId');
    const splitAmountInput = document.getElementById('splitAmount');
    const closeBtn         = document.querySelector('.close-button');
    const cancelBtn        = document.querySelector('.cancel-button');

    splitButtons.forEach(button => {
        button.addEventListener('click', function() {
            const tid  = button.getAttribute('data-transaction-id');
            const tAmt = parseFloat(button.getAttribute('data-transaction-amount'));
            splitTxIdInput.value = tid;
            splitAmountInput.value = '';
            splitAmountInput.setAttribute('max', tAmt);
            splitAmountInput.setAttribute('placeholder', 'Max ' + tAmt.toFixed(2));
            splitModal.style.display = 'block';
        });
    });
    closeBtn.addEventListener('click', () => { splitModal.style.display = 'none'; });
    cancelBtn.addEventListener('click', () => { splitModal.style.display = 'none'; });
    window.addEventListener('click', function(e) {
        if (e.target === splitModal) {
            splitModal.style.display = 'none';
        }
    });

    const transactionToHighlight = <?php echo (int)$tId; ?>;
    if (transactionToHighlight > 0) {
        const row = document.getElementById('transaction-row-' + transactionToHighlight);
        if (row) {
            row.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    function showDocPreview(containerId, docId, mime) {
        const c = document.getElementById(containerId);
        if (!c) return;
        if (mime === 'application/pdf') {
            c.innerHTML = '<iframe src="document_view.php?id=' + docId + '" style="width:100%;height:220px;border:1px solid #ccc;"></iframe>';
        } else {
            c.innerHTML = '<img src="document_view.php?id=' + docId + '" alt="Document preview" style="max-width:100%;max-height:220px;">';
        }
    }
    function toggleReceiptMode(rowId) {
        const checked = document.querySelector('input[name="receipt_mode_' + rowId + '"]:checked');
        const mode = checked ? checked.value : 'upload';
        const up = document.querySelector('[data-receipt-upload="' + rowId + '"]');
        const ex = document.querySelector('[data-receipt-existing="' + rowId + '"]');
        if (up) up.style.display = (mode === 'upload') ? '' : 'none';
        if (ex) ex.style.display = (mode === 'existing') ? '' : 'none';
    }
    document.querySelectorAll('input[name^="receipt_mode_"]').forEach(function(radio) {
        radio.addEventListener('change', function() {
            toggleReceiptMode(this.name.replace('receipt_mode_', ''));
        });
    });
    document.querySelectorAll('input[name="receipt_file"]').forEach(function(input) {
        input.addEventListener('change', function() {
            const tr = input.closest('tr');
            const rowId = tr ? tr.id.replace('transaction-row-', '') : '';
            const c = document.getElementById('receipt-preview-upload-' + rowId);
            if (!c) return;
            c.innerHTML = '';
            const file = input.files && input.files[0];
            if (!file) return;
            const url = URL.createObjectURL(file);
            if (file.type === 'application/pdf') {
                c.innerHTML = '<iframe src="' + url + '" style="width:100%;height:220px;border:1px solid #ccc;"></iframe>';
            } else if (file.type.indexOf('image/') === 0) {
                c.innerHTML = '<img src="' + url + '" alt="Upload preview" style="max-width:100%;max-height:220px;">';
            }
        });
    });
    let currentDocPickerRow = null;
    let docSearchTimer = null;
    function loadDocList(searchTerm) {
        htmx.ajax('GET', 'document_options.php?doc_search=' + encodeURIComponent(searchTerm || ''), { target: '#docPickerList', swap: 'innerHTML' });
    }
    function closeDocPicker() {
        const m = document.getElementById('docPickerModal');
        if (m) m.style.display = 'none';
    }
    document.querySelectorAll('[data-doc-picker]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            currentDocPickerRow = this.getAttribute('data-doc-picker');
            const m = document.getElementById('docPickerModal');
            if (!m) return;
            m.style.display = 'block';
            const s = document.getElementById('docPickerSearch');
            if (s) s.value = '';
            loadDocList('');
        });
    });
    const docPickerClose = document.getElementById('docPickerClose');
    const docPickerCancel = document.getElementById('docPickerCancel');
    if (docPickerClose) docPickerClose.addEventListener('click', closeDocPicker);
    if (docPickerCancel) docPickerCancel.addEventListener('click', closeDocPicker);
    const docPickerModalEl = document.getElementById('docPickerModal');
    if (docPickerModalEl) {
        window.addEventListener('click', function(e) {
            if (e.target === docPickerModalEl) closeDocPicker();
        });
    }
    const docPickerSearch = document.getElementById('docPickerSearch');
    if (docPickerSearch) {
        docPickerSearch.addEventListener('keyup', function() {
            clearTimeout(docSearchTimer);
            const val = this.value;
            docSearchTimer = setTimeout(function() { loadDocList(val); }, 300);
        });
    }
    const docPickerList = document.getElementById('docPickerList');
    if (docPickerList) {
        docPickerList.addEventListener('click', function(e) {
            const opt = e.target.closest('.doc-option');
            if (!opt || !currentDocPickerRow) return;
            const rowId = currentDocPickerRow;
            const id = opt.getAttribute('data-id');
            const name = opt.getAttribute('data-name');
            const mime = opt.getAttribute('data-mime');
            const hidden = document.getElementById('existing-doc-' + rowId);
            if (hidden) hidden.value = id;
            const label = document.getElementById('doc-label-' + rowId);
            if (label) label.textContent = name;
            showDocPreview('receipt-preview-existing-' + rowId, id, mime);
            const radio = document.querySelector('input[name="receipt_mode_' + rowId + '"][value="existing"]');
            if (radio) radio.checked = true;
            toggleReceiptMode(rowId);
            closeDocPicker();
        });
    }
});
</script>

<style>
#message-container.sticky-message {
    position: fixed;
    top: 0;
    left:0;
    z-index: 999;
    background: var(--color-bg);
    cursor: pointer;
    width:100%;
}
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
table th a {
    text-decoration: none;
    color: var(--color-surface);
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
.delete-button {
    background-color: var(--color-danger);
}
.delete-button:hover {
    background-color: var(--color-danger-hover);
}

.highlight-row {
    background-color: #ffeb3b !important;
}

.split-modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0; top: 0;
    width: 100%; height: 100%;
    overflow: auto;
    background-color: rgba(0,0,0,0.4);
}
.split-modal-content {
    background-color: var(--color-bg);
    margin: 10% auto;
    padding: 20px;
    border: 1px solid #888;
    width: 40%;
    border-radius: 5px;
    position: relative;
}
.close-button {
    color: #aaa;
    float: right;
    font-size: 28px;
    font-weight: bold;
    position: absolute;
    right: 15px; top: 10px;
    cursor: pointer;
}
.close-button:hover,
.close-button:focus {
    color: black;
    text-decoration: none;
    cursor: pointer;
}

.receipt-section {
    border-top: 1px dashed var(--color-table-border, #ccc);
    padding-top: 6px;
}
.receipt-modes label {
    margin-right: 4px;
    cursor: pointer;
}
.receipt-preview {
    margin-top: 6px;
}
.receipt-preview iframe,
.receipt-preview img {
    display: block;
}
.receipt-selected-label {
    margin-left: 8px;
    font-weight: 600;
}
.doc-picker-content {
    width: 50%;
}
.doc-picker-list {
    max-height: 320px;
    overflow-y: auto;
    border: 1px solid var(--color-table-border, #ccc);
    border-radius: 4px;
    margin: 0;
    padding: 4px;
    list-style: none;
    background: var(--color-bg);
}
.doc-picker-list .doc-option {
    padding: 6px 8px;
    border-radius: 4px;
    cursor: pointer;
    display: flex;
    flex-direction: column;
}
.doc-picker-list .doc-option:hover,
.doc-picker-list .doc-option:focus {
    background: var(--color-primary);
    color: var(--color-surface);
}
.doc-picker-list .doc-option .entity-option-meta {
    font-size: 0.85em;
    opacity: 0.8;
}
</style>

<?php require_once('components/footer.php'); ?>
