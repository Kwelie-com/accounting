<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'journal_entries.php');
require_once(CORE_PATH . 'transactions.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'vat_rates.php');
require_once('components/smart_account_picker.php');
$isHtmx = is_htmx_request();

$errors = [];
$success = [];

if (!isset($_GET['id']) || empty(trim($_GET['id']))) {
    if ($isHtmx) {
        echo '<div class="alert"><p>Invalid journal entry ID.</p></div>';
        exit;
    }
    $_SESSION['error_message'] = "Invalid journal entry ID.";
    header('Location: journal_entries.php');
    exit;
}

$journalEntryId = (int)$_GET['id'];
$journalEntry   = getJournalEntry($pdo, $journalEntryId);

if (!$journalEntry) {
    if ($isHtmx) {
        echo '<div class="alert"><p>Journal entry not found.</p></div>';
        exit;
    }
    $_SESSION['error_message'] = "Journal entry not found.";
    header('Location: journal_entries.php');
    exit;
}

$userId = $_SESSION['user_id'] ?? 0;

$isManualEntry = !isset($journalEntry['module_id']) || in_array((int)$journalEntry['module_id'], [0, -1]);

$isSystemClosingEntry = !empty($journalEntry['is_closing']);
$isSystemOpeningEntry = !empty($journalEntry['is_opening']);
$isSystemEntry        = $isSystemClosingEntry || $isSystemOpeningEntry;

$financialPeriodClosed = isFinancialPeriodClosed($pdo, (int)$journalEntry['financial_period_id']);
$vatClosed             = isDateInClosedVATPeriod($pdo, $journalEntry['date']);

function buildAccountTree(array $accounts, ?string $parentCode = null): array {
    $branch = [];
    foreach ($accounts as $account) {
        if ($account['parent'] === $parentCode) {
            $children = buildAccountTree($accounts, $account['code']);
            if ($children) {
                $account['children'] = $children;
            }
            $branch[] = $account;
        }
    }
    return $branch;
}

function renderPrimaryAccounts(array $tree, string $selectedCode = '', int $level = 0) {
    foreach ($tree as $account) {
        $acctType = strtolower($account['account_type'] ?? '');
        if (in_array($acctType, ['asset','liability','equity'])) {
            $indent = str_repeat('&nbsp;&nbsp;&nbsp;', $level);
            $selected = ($account['code'] === $selectedCode) ? 'selected' : '';
            echo '<option value="' . htmlspecialchars($account['code']) . '" data-account-type="' . $acctType . '" ' . $selected . '>'
                 . $indent . htmlspecialchars($account['name']) . ' (' . htmlspecialchars($account['code']) . ')</option>';
            if (isset($account['children'])) {
                renderPrimaryAccounts($account['children'], $selectedCode, $level + 1);
            }
        } else {
            if (isset($account['children'])) {
                renderPrimaryAccounts($account['children'], $selectedCode, $level + 1);
            }
        }
    }
}

function renderSecondaryAccounts(array $tree, string $selectedCode = '', int $level = 0) {
    foreach ($tree as $account) {
        $acctType = strtolower($account['account_type'] ?? '');
        if (in_array($acctType, ['revenue','income','expense'])) {
            $indent = str_repeat('&nbsp;&nbsp;&nbsp;', $level);
            $selected = ($account['code'] === $selectedCode) ? 'selected' : '';
            echo '<option value="' . htmlspecialchars($account['code']) . '" data-account-type="' . $acctType . '" ' . $selected . '>'
                 . $indent . htmlspecialchars($account['name']) . ' (' . htmlspecialchars($account['code']) . ')</option>';
            if (isset($account['children'])) {
                renderSecondaryAccounts($account['children'], $selectedCode, $level + 1);
            }
        } else {
            if (isset($account['children'])) {
                renderSecondaryAccounts($account['children'], $selectedCode, $level + 1);
            }
        }
    }
}

function renderAccountOptions(array $tree, int $level = 0, string $selectedCode = ''): void {
    foreach ($tree as $account) {
        $indent = str_repeat('&nbsp;&nbsp;&nbsp;', $level);
        $acctType = strtolower($account['account_type'] ?? '');
        $selected = ($account['code'] === $selectedCode) ? 'selected' : '';
        echo '<option value="' . htmlspecialchars($account['code']) . '" data-account-type="' . $acctType . '" ' . $selected . '>'
             . $indent . htmlspecialchars($account['name']) . ' (' . htmlspecialchars($account['code']) . ')</option>';

        if (isset($account['children'])) {
            renderAccountOptions($account['children'], $level + 1, $selectedCode);
        }
    }
}

function renderTransactionsTableWrapper(
    int $journalEntryId,
    array $transactions,
    array $accountMap,
    bool $isManualEntry,
    bool $isSystemEntry,
    bool $financialPeriodClosed,
    bool $vatClosed,
    ?int $highlightTransactionId,
    array $errors = []
): void {
    echo '<div id="transaction-lines-table"'
       . ' hx-get="edit_journal_entry.php?id=' . (int)$journalEntryId . '&fragment=transactions"'
       . ' hx-trigger="refresh" hx-target="this" hx-swap="innerHTML" hx-select="#transaction-lines-table">';
    if (!empty($errors)) {
        echo '<div class="alert">';
        foreach ($errors as $error) {
            echo '<p>' . htmlspecialchars($error) . '</p>';
        }
        echo '</div>';
    }
    ?>
    <div class="table-scroll">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Debit Account</th>
          <th>Credit Account</th>
          <th>Amount</th>
          <th>Description</th>
          <th>Transaction Date</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($transactions)): ?>
          <?php foreach ($transactions as $t): ?>
            <?php
              $tid = (int)($t['id'] ?? 0);
              $highlightClass = ($highlightTransactionId === $tid) ? 'highlighted-row' : '';
            ?>
            <tr id="transaction-row-<?php echo $tid; ?>" class="<?php echo $highlightClass; ?>">
              <td><?php echo htmlspecialchars($tid); ?></td>
              <td>
                <?php
                  $debCode = $t['debit_account'] ?? '';
                  $debName = $accountMap[$debCode] ?? '';
                  echo htmlspecialchars($debCode . ($debName ? " ($debName)" : ''));
                ?>
              </td>
              <td>
                <?php
                  $credCode = $t['credit_account'] ?? '';
                  $credName = $accountMap[$credCode] ?? '';
                  echo htmlspecialchars($credCode . ($credName ? " ($credName)" : ''));
                ?>
              </td>
              <td><?php echo htmlspecialchars(number_format($t['amount'] ?? 0, 2)); ?></td>
              <td><?php echo htmlspecialchars($t['description'] ?? ''); ?></td>
              <td><?php echo htmlspecialchars($t['transaction_date'] ?? ''); ?></td>
              <td>
                <?php
                if ($isManualEntry && hasRole('transactions_delete') && !$isSystemEntry && !$financialPeriodClosed && !$vatClosed) {
                    ?>
                    <form action="edit_journal_entry.php?id=<?php echo (int)$journalEntryId; ?>" method="POST" style="display:inline;"
                        hx-post="edit_journal_entry.php?id=<?php echo (int)$journalEntryId; ?>" hx-target="#transaction-lines-table" hx-swap="innerHTML" hx-select="#transaction-lines-table"
                        hx-confirm="Are you sure you want to delete this transaction?">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="delete_transaction_id" value="<?php echo $tid; ?>" />
                        <button type="submit" class="button delete-button">Delete</button>
                    </form>
                <?php } ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="7">No transactions found.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
    </div>
    <?php
    echo '</div>';
}

$highlightTransactionId = null;
if (!empty($_GET['transaction_id']) && is_numeric($_GET['transaction_id'])) {
    $transIdParam       = (int)$_GET['transaction_id'];
    $transactionToCheck = getTransaction($pdo, $transIdParam);
    if ($transactionToCheck && $transactionToCheck['journal_entry_id'] === $journalEntryId) {
        $highlightTransactionId = $transIdParam;
    }
}

if (isset($_GET['added'])) {
    $success[] = 'Transaction added successfully.';
}
if (isset($_GET['deleted'])) {
    $success[] = 'Transaction deleted successfully.';
}

$vatRates = listVATRates($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('journal_entries.php');
    if (!checkRole(['journal_entries_update'])) {
        $errors[] = 'Access denied. You do not have permission to edit journal entries.';
    } else {
        if (isset($_POST['add_transaction'])) {
            if (!hasRole('transactions')) {
                $errors[] = 'Access denied. You do not have permission to add transactions.';
            } else {
                if ($financialPeriodClosed || $vatClosed) {
                    $errors[] = 'Cannot add a transaction to a closed financial or VAT period.';
                } else {
                    $debitAccount    = trim($_POST['debit_account']);
                    $creditAccount   = trim($_POST['credit_account']);
                    $amount          = floatval($_POST['amount']);
                    $description     = trim($_POST['transaction_description']);
                    $transactionDate = $journalEntry['date'];
                    $periodId        = $journalEntry['financial_period_id'];

                    if (empty($debitAccount) || empty($creditAccount)) {
                        $errors[] = 'Both Debit and Credit accounts are required.';
                    }
                    if (!empty($debitAccount) && !empty($creditAccount) && $debitAccount === $creditAccount) {
                        $errors[] = 'Debit and Credit accounts cannot be the same.';
                    }
                    if ($amount <= 0) {
                        $errors[] = 'Amount must be greater than zero.';
                    }

                    if (empty($errors)) {
                        $newTransId = createTransaction(
                            $pdo,
                            $journalEntryId,
                            $debitAccount,
                            $creditAccount,
                            $amount,
                            $description,
                            $transactionDate,
                            $periodId,
                            $userId
                        );
                        if ($newTransId) {
                            if ($isHtmx) {
                                header('HX-Trigger: ' . json_encode(['refreshTransactions' => '1', 'closeModal' => 'Transaction added.']));
                                header('Content-Type: text/html; charset=utf-8');
                                echo '<div class="success"><p>Transaction added successfully.</p></div>';
                                exit;
                            }
                            header('Location: edit_journal_entry.php?id=' . $journalEntryId
                                  . '&transaction_id=' . $newTransId
                                  . '&added=1'
                                  . '#transaction-row-' . $newTransId);
                            exit;
                        } else {
                            $errors[] = 'Failed to add transaction.';
                        }
                    }
                }
            }
        }
        elseif (isset($_POST['delete_transaction_id'])) {
            if (!hasRole('transactions_delete')) {
                $errors[] = 'Access denied. You do not have permission to delete transactions.';
            } else {
                if ($financialPeriodClosed || $vatClosed) {
                    $errors[] = 'Cannot delete a transaction in a closed financial or VAT period.';
                } else {
                    $delId = (int)$_POST['delete_transaction_id'];
                    if ($delId > 0) {
                        $delResult = deleteTransaction($pdo, $delId, $userId);
                        if ($delResult) {
                            if (!$isHtmx) {
                                header('Location: edit_journal_entry.php?id=' . $journalEntryId . '&deleted=1');
                                exit;
                            }
                        } else {
                            $errors[] = 'Failed to delete transaction.';
                        }
                    }
                }
            }
        }
        elseif (isset($_POST['add_transaction_with_vat'])) {
            if (!hasRole('transactions_add')) {
                $errors[] = 'Access denied. You do not have permission to add transactions.';
            } else {
                if ($financialPeriodClosed || $vatClosed) {
                    $errors[] = 'Cannot add a transaction with VAT to a closed financial or VAT period.';
                } else {
                    $tDate     = trim($_POST['vat_transaction_date'] ?? $journalEntry['date']);
                    $pAcc      = trim($_POST['vat_primary_account'] ?? '');
                    $pPos      = trim($_POST['vat_primary_position'] ?? '');
                    $amtGross  = floatval($_POST['TotalAmount'] ?? 0);
                    $desc      = trim($_POST['vat_description'] ?? '');
                    $sAcc      = trim($_POST['vat_secondary_account'] ?? '');
                    $vatRateId = (int)($_POST['vat_rate_id'] ?? 0);
                    $reversal  = isset($_POST['vat_reversal']) ? 1 : 0;

                    $periodId = $journalEntry['financial_period_id'];

                    if (empty($pAcc) || empty($sAcc)) {
                        $errors[] = 'Primary and secondary accounts are required.';
                    }
                    if (!in_array($pPos, ['debit','credit'])) {
                        $errors[] = 'Primary account position must be Debit or Credit.';
                    }
                    if ($amtGross <= 0) {
                        $errors[] = 'Amount must be greater than zero (total including VAT).';
                    }

                    $vatRateInfo = null;
                    if ($vatRateId > 0) {
                        $vatRateInfo = getVATRate($pdo, $vatRateId);
                        if (!$vatRateInfo) {
                            $errors[] = 'Invalid VAT rate selected.';
                        }
                    } else {
                        $errors[] = 'Please select a VAT rate.';
                    }

                    if (empty($errors)) {
                        $vatValue = (float)$vatRateInfo['rate_value'];
                        $vat = 0.0;
                        if ($vatValue > 0) {
                            $vat = $amtGross * ($vatValue / (100.0 + $vatValue));
                        }

                        if ($pPos === 'debit') {
                            $tidTotal = createTransaction(
                                $pdo,
                                $journalEntryId,
                                $pAcc,
                                $sAcc,
                                $amtGross,
                                $desc,
                                $tDate,
                                $periodId,
                                $userId,
                                0,
                                $vatRateId
                            );
                        } else {
                            $tidTotal = createTransaction(
                                $pdo,
                                $journalEntryId,
                                $sAcc,
                                $pAcc,
                                $amtGross,
                                $desc,
                                $tDate,
                                $periodId,
                                $userId,
                                0,
                                $vatRateId
                            );
                        }

                        $secondaryAccountData = getAccount($pdo, $sAcc);
                        $secondaryType        = strtolower($secondaryAccountData['account_type'] ?? '');
                        $tidVat = false;

                        if ($secondaryType === 'expense') {
                            if ($reversal) {
                                $tidVat = createTransaction(
                                    $pdo,
                                    $journalEntryId,
                                    $sAcc,
                                    VAT_PAYABLE_ACC_CODE,
                                    $vat,
                                    $desc . ' (VAT)',
                                    $tDate,
                                    $periodId,
                                    $userId,
                                    0,
                                    $vatRateId
                                );
                            } else {
                                $tidVat = createTransaction(
                                    $pdo,
                                    $journalEntryId,
                                    VAT_RECEIVABLE_ACC_CODE,
                                    $sAcc,
                                    $vat,
                                    $desc . ' (VAT)',
                                    $tDate,
                                    $periodId,
                                    $userId,
                                    0,
                                    $vatRateId
                                );
                            }
                        } elseif (in_array($secondaryType, ['revenue','income'])) {
                            if ($reversal) {
                                $tidVat = createTransaction(
                                    $pdo,
                                    $journalEntryId,
                                    VAT_RECEIVABLE_ACC_CODE,
                                    $sAcc,
                                    $vat,
                                    $desc . ' (VAT)',
                                    $tDate,
                                    $periodId,
                                    $userId,
                                    0,
                                    $vatRateId
                                );
                            } else {
                                $tidVat = createTransaction(
                                    $pdo,
                                    $journalEntryId,
                                    $sAcc,
                                    VAT_PAYABLE_ACC_CODE,
                                    $vat,
                                    $desc . ' (VAT)',
                                    $tDate,
                                    $periodId,
                                    $userId,
                                    0,
                                    $vatRateId
                                );
                            }
                        } else {
                            $errors[] = 'Secondary account is not expense or revenue; cannot allocate VAT.';
                        }

                        if (!$tidTotal || !$tidVat || !empty($errors)) {
                            if (!isset($errors[0])) {
                                $errors[] = 'Failed to insert the total or VAT portion of the transaction.';
                            }
                        } else {
                            if ($isHtmx) {
                                header('HX-Trigger: ' . json_encode(['refreshTransactions' => '1', 'closeModal' => 'Transaction with VAT added.']));
                                header('Content-Type: text/html; charset=utf-8');
                                echo '<div class="success"><p>Transaction with VAT added successfully.</p></div>';
                                exit;
                            }
                            header('Location: edit_journal_entry.php?id=' . $journalEntryId . '&added=1');
                            exit;
                        }
                    }
                }
            }
        }
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');

if (!checkRole(['journal_entries_update'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = 'Access denied. You do not have permission to edit journal entries.';
    echo '<h1>Edit Journal Entry</h1>';
    if (!empty($errors)) {
        echo '<div class="alert">';
        foreach ($errors as $error) {
            echo '<p>' . htmlspecialchars($error) . '</p>';
        }
        echo '</div>';
    }
    require_once('components/footer.php');
    exit;
}

$transactionsData = listTransactions($pdo, ['journal_entry_id' => $journalEntryId], 1, 1000);
$transactions     = $transactionsData['transactions'] ?? [];
$accounts         = listAccounts($pdo);
$accountTree      = buildAccountTree($accounts);

$accountMap = [];
foreach ($accounts as $acct) {
    $accountMap[$acct['code']] = $acct['name'];
}

$isAddTransPostError = (isset($_POST['add_transaction']) && !empty($errors));
$currentDebitAccount   = $isAddTransPostError ? trim($_POST['debit_account'] ?? '') : '';
$currentCreditAccount  = $isAddTransPostError ? trim($_POST['credit_account'] ?? '') : '';
$currentAmount         = $isAddTransPostError ? trim($_POST['amount'] ?? '') : '';
$currentDescription    = $isAddTransPostError ? trim($_POST['transaction_description'] ?? '') : '';

$isVatPostError = (isset($_POST['add_transaction_with_vat']) && !empty($errors));
$currentVatTransactionDate  = $isVatPostError ? trim($_POST['vat_transaction_date'] ?? '') : ($journalEntry['date'] ?? '');
$currentVatPrimaryAccount   = $isVatPostError ? trim($_POST['vat_primary_account'] ?? '') : '';
$currentVatPrimaryPosition = $isVatPostError ? trim($_POST['vat_primary_position'] ?? '') : '';
$currentTotalAmount         = $isVatPostError ? trim($_POST['TotalAmount'] ?? '') : '';
$currentVatDescription      = $isVatPostError ? trim($_POST['vat_description'] ?? '') : '';
$currentVatSecondaryAccount = $isVatPostError ? trim($_POST['vat_secondary_account'] ?? '') : '';
$currentVatRateId           = $isVatPostError ? (int)($_POST['vat_rate_id'] ?? 0) : 0;
$currentVatReversal         = $isVatPostError ? (isset($_POST['vat_reversal']) ? 1 : 0) : 0;

if ($isHtmx) {
    $isDeletePost = (isset($_POST['delete_transaction_id']) && $_SERVER['REQUEST_METHOD'] === 'POST');
    $form = $_GET['form'] ?? '';
    $frag = $_GET['fragment'] ?? '';

    if ($isDeletePost) {
        renderTransactionsTableWrapper($journalEntryId, $transactions, $accountMap, $isManualEntry, $isSystemEntry, $financialPeriodClosed, $vatClosed, $highlightTransactionId, $errors);
        exit;
    }

    if ($form === 'add_transaction' || $isAddTransPostError) {
        ?>
<div class="form-container">
  <h2>Add Transaction</h2>
  <?php if (!empty($errors)): ?>
  <div class="alert">
    <?php foreach ($errors as $error): ?>
      <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <label for="no_vat_template" style="width: 100%">Template</label>
  <select id="no_vat_template" name="no_vat_template" style="width: 100%;">
      <option value="">Custom Transaction</option>
  </select>

  <form action="edit_journal_entry.php?id=<?php echo (int)$journalEntryId; ?>" method="POST"
        hx-post="edit_journal_entry.php?id=<?php echo (int)$journalEntryId; ?>" hx-target="#modal-host" hx-swap="innerHTML">
    <?php echo csrf_field(); ?>
    <?php
    renderSmartAccountPicker($pdo, [
        'id' => 'debit_account',
        'name' => 'debit_account',
        'label' => 'Debit Account',
        'context' => 'debit',
        'required' => true,
        'value' => $currentDebitAccount,
        'description' => 'transaction_description',
    ]);
    renderSmartAccountPicker($pdo, [
        'id' => 'credit_account',
        'name' => 'credit_account',
        'label' => 'Credit Account',
        'context' => 'credit',
        'required' => true,
        'value' => $currentCreditAccount,
        'description' => 'transaction_description',
    ]);
    ?>

    <?php
      renderInput('number', 'amount', 'Amount', $currentAmount, true, ['step'=>'0.01','min'=>'0.01']);
      renderTextarea('transaction_description', 'Description', $currentDescription);
    ?>

    <input type="hidden" name="add_transaction" value="1">
    <div class="button-group">
      <button type="submit">Add Transaction</button>
    </div>
  </form>
</div>
<script>
(function(){
  if (!window.TransactionsTemplates || !window.TransactionsTemplates.noVAT) return;
  var sel = document.getElementById('no_vat_template');
  if (!sel) return;
  while (sel.options.length > 1) { sel.remove(1); }
  (window.TransactionsTemplates.noVAT.templates || []).forEach(function(t){
    var opt = document.createElement('option');
    opt.value = t.value; opt.textContent = t.label;
    sel.appendChild(opt);
  });
  sel.addEventListener('change', function(){
    if (typeof TransactionsTemplates.noVAT.applyTemplate === 'function') {
      TransactionsTemplates.noVAT.applyTemplate(sel.value, document.getElementById('debit_account'), document.getElementById('credit_account'));
    }
  });
})();
</script>
        <?php
        exit;
    }

    if ($form === 'add_transaction_with_vat' || $isVatPostError) {
        ?>
<div class="form-container">
  <h2>Add Transaction With VAT</h2>
  <?php if (!empty($errors)): ?>
  <div class="alert">
    <?php foreach ($errors as $error): ?>
      <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <label for="vat_template" style="width: 100%">Template</label>
  <select id="vat_template" name="vat_template" style="width: 100%">
      <option value="">Custom Transaction</option>
  </select>

  <form action="edit_journal_entry.php?id=<?php echo (int)$journalEntryId; ?>" method="POST" id="vat-transaction-form"
        hx-post="edit_journal_entry.php?id=<?php echo (int)$journalEntryId; ?>" hx-target="#modal-host" hx-swap="innerHTML">
    <?php echo csrf_field(); ?>
    <label for="vat_transaction_date">Transaction Date</label>
    <input type="date" id="vat_transaction_date" name="vat_transaction_date"
           value="<?php echo htmlspecialchars($currentVatTransactionDate); ?>" required>

    <?php
    renderSmartAccountPicker($pdo, [
        'id' => 'vat_primary_account',
        'name' => 'vat_primary_account',
        'label' => 'Primary Account',
        'context' => 'primary',
        'required' => true,
        'value' => $currentVatPrimaryAccount,
        'description' => 'vat_description',
    ]);
    ?>

    <label for="vat_primary_position">Primary Account Position</label>
    <select id="vat_primary_position" name="vat_primary_position" required>
      <option value="">-- Select Debit or Credit --</option>
      <option value="debit" <?php echo $currentVatPrimaryPosition === 'debit' ? 'selected' : ''; ?>>Debit</option>
      <option value="credit" <?php echo $currentVatPrimaryPosition === 'credit' ? 'selected' : ''; ?>>Credit</option>
    </select>

    <?php
      renderInput('number', 'TotalAmount', 'Amount (Total)', $currentTotalAmount, true, ['step'=>'0.01','min'=>'0.01']);
      renderTextarea('vat_description', 'Description', $currentVatDescription);
    ?>

    <label for="vat_reversal" style="display:inline;">
        <input type="checkbox" id="vat_reversal" name="vat_reversal" value="1" <?php echo $currentVatReversal ? 'checked' : ''; ?> />
        Reversal
    </label>

    <br><br>

    <?php
    renderSmartAccountPicker($pdo, [
        'id' => 'vat_secondary_account',
        'name' => 'vat_secondary_account',
        'label' => 'Secondary Account',
        'context' => 'secondary',
        'required' => true,
        'value' => $currentVatSecondaryAccount,
        'description' => 'vat_description',
    ]);
    ?>

    <label for="vat_rate_id">VAT Rate</label>
    <select id="vat_rate_id" name="vat_rate_id" required>
      <option value="">-- Select VAT Rate --</option>
      <?php
      foreach ($vatRates as $vr) {
          $rId   = (int)$vr['id'];
          $rName = htmlspecialchars($vr['rate_name']);
          $rVal  = htmlspecialchars($vr['rate_value']);
          $rSel  = ($rId === $currentVatRateId) ? 'selected' : '';
          echo "<option value=\"$rId\" data-rate-value=\"$rVal\" $rSel>$rName ({$rVal}%)</option>";
      }
      ?>
    </select>

    <input type="hidden" name="add_transaction_with_vat" value="1">
    <div class="button-group">
      <button type="submit">Add Transaction With VAT</button>
    </div>
  </form>
</div>
<script>
(function(){
  if (!window.TransactionsTemplates || !window.TransactionsTemplates.withVAT) return;
  var sel = document.getElementById('vat_template');
  if (!sel) return;
  while (sel.options.length > 1) { sel.remove(1); }
  (window.TransactionsTemplates.withVAT.templates || []).forEach(function(t){
    var opt = document.createElement('option');
    opt.value = t.value; opt.textContent = t.label;
    sel.appendChild(opt);
  });
  sel.addEventListener('change', function(){
    if (typeof TransactionsTemplates.withVAT.applyTemplate === 'function') {
      TransactionsTemplates.withVAT.applyTemplate(sel.value, document.getElementById('vat_primary_account'), document.getElementById('vat_primary_position'), document.getElementById('vat_secondary_account'));
    }
  });
})();
</script>
        <?php
        exit;
    }

    renderTransactionsTableWrapper($journalEntryId, $transactions, $accountMap, $isManualEntry, $isSystemEntry, $financialPeriodClosed, $vatClosed, $highlightTransactionId, []);
    exit;
}
?>
<?php if (!$isHtmx): ?>
<div id="sticky-messages">
  <?php if (!empty($errors)): ?>
    <div class="alert">
      <?php foreach ($errors as $error): ?>
        <p><?php echo htmlspecialchars($error); ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if (!empty($success)): ?>
    <div class="success">
      <?php foreach ($success as $msg): ?>
        <p><?php echo htmlspecialchars($msg); ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<h1>Edit Journal Entry</h1>
<h2>
  <?php
    echo htmlspecialchars($journalEntry['description'])
       . ' (Date: ' . htmlspecialchars($journalEntry['date']) . ')';
  ?>
</h2>

<?php if ($isSystemClosingEntry): ?>
  <div class="alert" style="border-left:4px solid var(--color-status-closed);">
    <strong>System Closing Entry</strong> — This journal entry was auto-generated by the year-end close process.
    Transactions cannot be added, edited, or deleted. To make changes, reopen the closed period.
  </div>
<?php elseif ($isSystemOpeningEntry): ?>
  <div class="alert" style="background:#e3f2fd;border-left:4px solid var(--color-info);">
    <strong>System Opening Entry</strong> — This journal entry was auto-generated as opening balances for the new period.
    Transactions cannot be added, edited, or deleted. If balances are wrong, reopen the prior period, fix the error, and close again.
  </div>
<?php endif; ?>


<div class="button-container" style="height:35px;">
    <?php if ($isManualEntry && !$isSystemEntry && !$financialPeriodClosed && !$vatClosed && hasRole('transactions_add')): ?>
        <button type="button" class="button" onclick="openModal()"
                hx-get="edit_journal_entry.php?id=<?php echo (int)$journalEntryId; ?>&form=add_transaction"
                hx-target="#modal-host" hx-swap="innerHTML">Add Transaction</button>
        <button type="button" class="button" onclick="openModal()"
                hx-get="edit_journal_entry.php?id=<?php echo (int)$journalEntryId; ?>&form=add_transaction_with_vat"
                hx-target="#modal-host" hx-swap="innerHTML">Add Transaction With VAT</button>
    <?php endif; ?>
    <a href="journal_entries.php" class="button" style="float:right;">Back to Journal Entries</a>
</div>




<?php if ($highlightTransactionId !== null): ?>
  <div class="transaction-message">
    Highlighted transaction #<?php echo (int)$highlightTransactionId; ?> below.
  </div>
<?php endif; ?>

<?php
renderTransactionsTableWrapper($journalEntryId, $transactions, $accountMap, $isManualEntry, $isSystemEntry, $financialPeriodClosed, $vatClosed, $highlightTransactionId, []);
?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const sticky = document.getElementById('sticky-messages');
    if(sticky) {
        setTimeout(function(){
            sticky.style.display = 'none';
        }, 7000);
        sticky.addEventListener('click',function(){
            sticky.style.display='none';
        });
    }

    const urlParams = new URLSearchParams(window.location.search);
    if (!urlParams.has('added') && !urlParams.has('deleted')) {
        const storedPos = sessionStorage.getItem('journalEntryScrollPosition');
        if (storedPos) {
            window.scrollTo(0, parseInt(storedPos,10));
        }
    }
    window.addEventListener('scroll', function() {
        sessionStorage.setItem('journalEntryScrollPosition', window.scrollY);
    });

    <?php if ($highlightTransactionId !== null): ?>
    const row = document.getElementById('transaction-row-<?php echo $highlightTransactionId; ?>');
    if (row) {
        row.scrollIntoView({behavior:'smooth', block:'center'});
    }
    <?php endif; ?>
});
</script>
<style>
.highlighted-row td {
    background-color: #fff3cd !important;
}
</style>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<div id="app-modal" class="app-modal">
    <div class="app-modal-content">
        <button type="button" class="app-modal-close" aria-label="Close">&times;</button>
        <div id="modal-host"></div>
    </div>
</div>
<link rel="stylesheet" href="css/modal.css?v=<?php echo filemtime(__DIR__ . '/css/modal.css'); ?>">
<script src="js/modal.js?v=<?php echo filemtime(__DIR__ . '/js/modal.js'); ?>" defer></script>
<script src="/templates/transactions.php"></script>
<script>
var accountMap = <?php echo json_encode($accountMap, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
</script>
<script src="js/account_picker_smart.js"></script>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>