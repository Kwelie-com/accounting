<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'transactions.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'vat_rates.php');
require_once('components/smart_account_picker.php');
$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['flash_message'], $_SESSION['error_message']);
}
$errors = [];
$success = [];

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

function isTransactionDateAllowed(string $transactionDate, array $allowedRanges): bool {
    if (empty($transactionDate)) return false;
    $checkTs = strtotime($transactionDate);
    foreach ($allowedRanges as $range) {
        $startTs = strtotime($range['start']);
        $endTs   = strtotime($range['end']);
        if ($checkTs >= $startTs && $checkTs <= $endTs) {
            return true;
        }
    }
    return false;
}

function renderAccountOptions(array $tree, int $level = 0): void {
    foreach ($tree as $account) {
        $indent = str_repeat('&nbsp;&nbsp;&nbsp;', $level);
        $acctType = strtolower($account['account_type'] ?? '');
        echo '<option value="' . htmlspecialchars($account['code']) . '" data-account-type="' . $acctType . '">'
             . $indent . htmlspecialchars($account['name']) . ' (' . htmlspecialchars($account['code']) . ')</option>';
        if (isset($account['children'])) {
            renderAccountOptions($account['children'], $level + 1);
        }
    }
}

function renderAccountOptionsWithSelected(array $tree, string $selectedCode = '', int $level = 0): void {
    foreach ($tree as $account) {
        $indent   = str_repeat('&nbsp;&nbsp;&nbsp;', $level);
        $selected = ($account['code'] === $selectedCode) ? 'selected' : '';
        $acctType = strtolower($account['account_type'] ?? '');
        echo '<option value="' . htmlspecialchars($account['code']) . '" data-account-type="' . $acctType . '" ' . $selected . '>'
             . $indent . htmlspecialchars($account['name']) . ' (' . htmlspecialchars($account['code']) . ')</option>';
        if (isset($account['children'])) {
            renderAccountOptionsWithSelected($account['children'], $selectedCode, $level + 1);
        }
    }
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

function validateDate($date, $format = 'Y-m-d'): bool {
    $d = DateTime::createFromFormat($format, $date);
    return $d && $d->format($format) === $date;
}

function transactionsAccountSubtree(array $childrenMap, string $root): array {
    $codes   = [$root];
    $queue   = [$root];
    $visited = [$root => true];
    while (!empty($queue)) {
        $cur = array_shift($queue);
        foreach ($childrenMap[$cur] ?? [] as $child) {
            if (!isset($visited[$child])) {
                $visited[$child] = true;
                $codes[] = $child;
                $queue[] = $child;
            }
        }
    }
    return $codes;
}

function transactionsDatePreset(string $preset, string $exact, string $start, string $end): array {
    switch ($preset) {
        case 'today':
            $d = date('Y-m-d');
            return ['start' => $d, 'end' => $d, 'exact' => null, 'label' => 'Today'];
        case 'yesterday':
            $d = date('Y-m-d', strtotime('-1 day'));
            return ['start' => $d, 'end' => $d, 'exact' => null, 'label' => 'Yesterday'];
        case 'this_week':
            $daysSinceMon = (int)date('N') - 1;
            $s = date('Y-m-d', strtotime("-{$daysSinceMon} days"));
            $e = date('Y-m-d', strtotime("-{$daysSinceMon} days +6 days"));
            return ['start' => $s, 'end' => $e, 'exact' => null, 'label' => 'This Week'];
        case 'last_week':
            $daysSinceMon = (int)date('N') - 1;
            $s = date('Y-m-d', strtotime("-{$daysSinceMon} days -7 days"));
            $e = date('Y-m-d', strtotime("-{$daysSinceMon} days -1 day"));
            return ['start' => $s, 'end' => $e, 'exact' => null, 'label' => 'Last Week'];
        case 'this_month':
            return ['start' => date('Y-m-01'), 'end' => date('Y-m-t'), 'exact' => null, 'label' => 'This Month'];
        case 'last_month':
            return ['start' => date('Y-m-01', strtotime('-1 month')), 'end' => date('Y-m-t', strtotime('-1 month')), 'exact' => null, 'label' => 'Last Month'];
        case 'this_year':
            return ['start' => date('Y-01-01'), 'end' => date('Y-12-31'), 'exact' => null, 'label' => 'This Year'];
        case 'last_year':
            return ['start' => date('Y-01-01', strtotime('-1 year')), 'end' => date('Y-12-31', strtotime('-1 year')), 'exact' => null, 'label' => 'Last Year'];
        case 'exact':
            if ($exact !== '') {
                return ['start' => null, 'end' => null, 'exact' => $exact, 'label' => 'Date: ' . $exact];
            }
            return ['start' => null, 'end' => null, 'exact' => null, 'label' => ''];
        case 'custom':
            if ($start !== '' && $end !== '') {
                return ['start' => $start, 'end' => $end, 'exact' => null, 'label' => $start . ' to ' . $end];
            }
            return ['start' => null, 'end' => null, 'exact' => null, 'label' => ''];
        default:
            return ['start' => null, 'end' => null, 'exact' => null, 'label' => ''];
    }
}

function restoreTransactionsStateFromSession(): array {
    if (!isset($_SESSION['transactions_state'])) {
        $_SESSION['transactions_state'] = [];
    }
    $merged = $_SESSION['transactions_state'];
    foreach ($_GET as $key => $value) {
        if ($value !== '') {
            $merged[$key] = $value;
        } else {
            unset($merged[$key]);
        }
    }
    $_SESSION['transactions_state'] = $merged;
    return $merged;
}

if (isset($_GET['reset_filters']) && $_GET['reset_filters'] === '1') {
    unset($_SESSION['transactions_state']);
    header('Location: transactions.php');
    exit;
}

$state = restoreTransactionsStateFromSession();
$_GET = $state;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('transactions.php');
    if (isset($_POST['delete_transaction_id'])) {
        if (!checkRole(['transactions_delete'])) {
            $errors[] = 'Access denied. You do not have permission to delete transactions.';
        } else {
            $transactionId = (int)$_POST['delete_transaction_id'];
            if ($transactionId > 0) {
                $result = deleteTransaction($pdo, $transactionId, $_SESSION['user_id']);
                if ($result) {
                    if ($isHtmx) {
                    } else {
                        $_SESSION['success'] = 'Transaction deleted successfully.';
                        header('Location: transactions.php');
                        exit;
                    }
                } else {
                    if (isset($_SESSION['transaction_error']) && !empty($_SESSION['transaction_error'])) {
                        $errors[] = $_SESSION['transaction_error'];
                        unset($_SESSION['transaction_error']);
                    } else {
                        $errors[] = 'Failed to delete transaction.';
                    }
                }
            } else {
                $errors[] = 'Invalid transaction ID.';
            }
        }
    }
    elseif (isset($_POST['add_transaction'])) {
        if (!checkRole(['transactions_add'])) {
            $errors[] = 'Access denied. You do not have permission to add transactions.';
        } else {
            $journalEntryId = 0;
            $debitAccount   = trim($_POST['debit_account']);
            $creditAccount  = trim($_POST['credit_account']);
            $amount         = floatval($_POST['amount']);
            $description    = trim($_POST['transaction_description']);
            $transactionDate= trim($_POST['transaction_date']);
            $userId         = $_SESSION['user_id'] ?? 0;

            if (empty($debitAccount) || empty($creditAccount) || $amount <= 0) {
                $errors[] = 'Debit Account, Credit Account, and Amount are required. Amount must be > 0.';
            }
            if (empty($transactionDate)) {
                $errors[] = 'Transaction Date is required.';
            } elseif (!validateDate($transactionDate)) {
                $errors[] = 'Invalid Transaction Date format.';
            } else {
                $periodId = getFinancialPeriodIdByDate($pdo, $transactionDate);
                if (!$periodId) {
                    $errors[] = 'No financial period found for the selected transaction date.';
                }
            }
            if (empty($errors)) {
                $transactionId = createTransaction(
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

                if ($transactionId) {
                    $_SESSION['success'] = 'Transaction added successfully.';
                    header('Location: transactions.php');
                    exit;
                } else {
                    if (isset($_SESSION['transaction_error']) && !empty($_SESSION['transaction_error'])) {
                        $errors[] = $_SESSION['transaction_error'];
                        unset($_SESSION['transaction_error']);
                    } else {
                        $errors[] = 'Failed to add transaction.';
                    }
                }
            }
        }
    }
    elseif (isset($_POST['add_transaction_with_vat'])) {
        if (!checkRole(['transactions_add'])) {
            $errors[] = 'Access denied. You do not have permission to add transactions.';
        } else {
            $userId   = $_SESSION['user_id'] ?? 0;
            $journId  = 0;
            $tDate    = trim($_POST['vat_transaction_date'] ?? '');
            $pAcc     = trim($_POST['vat_primary_account'] ?? '');
            $pPos     = trim($_POST['vat_primary_position'] ?? '');
            $amtGross = floatval($_POST['TotalAmount'] ?? 0);
            $desc     = trim($_POST['vat_description'] ?? '');
            $sAcc     = trim($_POST['vat_secondary_account'] ?? '');
            $vatRateId= (int)($_POST['vat_rate_id'] ?? 0);

            $reversal = isset($_POST['vat_reversal']) ? 1 : 0;

            if (empty($tDate)) {
                $errors[] = 'Transaction date is required.';
            } elseif (!validateDate($tDate)) {
                $errors[] = 'Invalid transaction date format.';
            } else {
                $periodId = getFinancialPeriodIdByDate($pdo, $tDate);
                if (!$periodId) {
                    $errors[] = 'No financial period found for the selected date.';
                }
            }
            if (empty($pAcc) || empty($sAcc)) {
                $errors[] = 'Primary and secondary accounts are required.';
            }
            if (!in_array($pPos, ['debit','credit'])) {
                $errors[] = 'You must specify whether the primary account is Debit or Credit.';
            }
            if ($amtGross <= 0) {
                $errors[] = 'Amount must be greater than zero (total including VAT).';
            }
            if ($vatRateId <= 0) {
                $errors[] = 'Please select a valid VAT Rate.';
            } else {
                $vatRateInfo = getVATRate($pdo, $vatRateId);
                if (!$vatRateInfo) {
                    $errors[] = 'Invalid VAT Rate selected.';
                }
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
                        $journId,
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
                        $journId,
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
                            $journId,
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
                            $journId,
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
                            $journId,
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
                            $journId,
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
                    $errors[] = 'Secondary account is not expense or income; cannot allocate VAT.';
                }

                if (!$tidTotal || !$tidVat || !empty($errors)) {
                    if (!isset($errors[0])) {
                        $errors[] = $_SESSION['transaction_error'];
                    }
                } else {
                    $_SESSION['success'] = 'Transaction with VAT added successfully.';
                    header('Location: transactions.php');
                    exit;
                }
            }
        }
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');
$vatRates = listVATRates($pdo);
$allowedDateRanges = getAllowedTransactionDateRanges($pdo);

if (!checkRole(['transactions_view'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = 'Access denied. You do not have permission to view transactions.';
    echo '<h1>Transactions</h1>';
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

$allowedPageSizes = [5, 10, 20, 50, 100];
$pageSize = isset($state['page_size']) && in_array((int)$state['page_size'], $allowedPageSizes)
    ? (int)$state['page_size'] : 20;

if (!in_array($pageSize, $allowedPageSizes)) {
    $pageSize = 20;
}

$page = isset($state['page']) && is_numeric($state['page']) && $state['page'] > 0 ? (int)$state['page'] : 1;
$sortBy    = $state['sort_by']    ?? 'transaction_date';
$sortOrder = (isset($state['sort_order']) && strtolower($state['sort_order']) === 'asc') ? 'ASC' : 'DESC';

$allowedSortColumns = ['id','debit_account','credit_account','amount','description','transaction_date'];
if (!in_array($sortBy, $allowedSortColumns)) {
    $sortBy = 'transaction_date';
}

$accounts = listAccounts($pdo);
$accountMap = [];
$childrenMap = [];
foreach ($accounts as $acc) {
    $accountMap[$acc['code']] = $acc['name'];
    $p = $acc['parent'] ?? null;
    if ($p !== null && $p !== '') {
        $childrenMap[(string)$p][] = (string)$acc['code'];
    }
}

$accountTree = buildAccountTree($accounts);

function buildQuery($params, $exclude = []) {
    foreach ($exclude as $key) {
        unset($params[$key]);
    }
    return http_build_query($params);
}

$sqlWhere  = ['is_deleted = 0'];
$sqlParams = [];
$chips     = [];
$cteSQL    = '';

$account = trim((string)($state['account'] ?? ''));
$side    = (string)($state['account_side'] ?? 'all');
$includeChildren = ((string)($state['include_children'] ?? 'yes')) !== 'no';
if ($account !== '') {
    $sqlParams[':f_account'] = $account;
    if ($includeChildren) {
        $cteSQL = "WITH RECURSIVE acct_subtree(code) AS ("
                . "SELECT code FROM accounts WHERE code = :f_account "
                . "UNION "
                . "SELECT a.code FROM accounts a JOIN acct_subtree s ON a.parent = s.code"
                . ") ";
        $inD = 'debit_account IN (SELECT code FROM acct_subtree)';
        $inC = 'credit_account IN (SELECT code FROM acct_subtree)';
        $subCount = count(transactionsAccountSubtree($childrenMap, $account)) - 1;
        $subLabel = $subCount > 0 ? ' + ' . $subCount . ' sub-account' . ($subCount > 1 ? 's' : '') : '';
    } else {
        $inD = 'debit_account = :f_account';
        $inC = 'credit_account = :f_account';
        $subLabel = ' (exact)';
    }
    if ($side === 'debit') {
        $sqlWhere[] = $inD;
        $chips[] = ['label' => 'Debit: ' . $account . $subLabel, 'remove' => ['account','account_side','include_children']];
    } elseif ($side === 'credit') {
        $sqlWhere[] = $inC;
        $chips[] = ['label' => 'Credit: ' . $account . $subLabel, 'remove' => ['account','account_side','include_children']];
    } else {
        $sqlWhere[] = "($inD OR $inC)";
        $chips[] = ['label' => 'Account: ' . $account . $subLabel . ' (DR or CR)', 'remove' => ['account','account_side','include_children']];
    }
}

$di = transactionsDatePreset(
    (string)($state['date_preset'] ?? 'all'),
    (string)($state['transaction_date'] ?? ''),
    (string)($state['start_date'] ?? ''),
    (string)($state['end_date'] ?? '')
);
if ($di['exact'] !== null) {
    $sqlWhere[] = 'transaction_date = :f_exact';
    $sqlParams[':f_exact'] = $di['exact'];
    $chips[] = ['label' => $di['label'], 'remove' => ['date_preset','transaction_date','start_date','end_date']];
} elseif ($di['start'] !== null && $di['end'] !== null) {
    $sqlWhere[] = 'transaction_date BETWEEN :f_start AND :f_end';
    $sqlParams[':f_start'] = $di['start'];
    $sqlParams[':f_end']   = $di['end'];
    $chips[] = ['label' => $di['label'], 'remove' => ['date_preset','transaction_date','start_date','end_date']];
}

$desc = trim((string)($state['description'] ?? ''));
if ($desc !== '') {
    $sqlWhere[] = 'description LIKE :f_desc';
    $sqlParams[':f_desc'] = '%' . $desc . '%';
    $chips[] = ['label' => 'Description: ' . $desc, 'remove' => ['description']];
}

$min = trim((string)($state['amount_min'] ?? ''));
$max = trim((string)($state['amount_max'] ?? ''));
if ($min !== '' && $max !== '') {
    $sqlWhere[] = 'amount BETWEEN :f_min AND :f_max';
    $sqlParams[':f_min'] = $min;
    $sqlParams[':f_max'] = $max;
    $chips[] = ['label' => 'Amount: ' . $min . ' to ' . $max, 'remove' => ['amount_min','amount_max']];
} elseif ($min !== '') {
    $sqlWhere[] = 'amount >= :f_min';
    $sqlParams[':f_min'] = $min;
    $chips[] = ['label' => 'Amount ≥ ' . $min, 'remove' => ['amount_min','amount_max']];
} elseif ($max !== '') {
    $sqlWhere[] = 'amount <= :f_max';
    $sqlParams[':f_max'] = $max;
    $chips[] = ['label' => 'Amount ≤ ' . $max, 'remove' => ['amount_min','amount_max']];
}

$jeId = trim((string)($state['journal_entry_id'] ?? ''));
if ($jeId !== '') {
    $sqlWhere[] = 'journal_entry_id = :f_je';
    $sqlParams[':f_je'] = (int)$jeId;
    $chips[] = ['label' => 'Journal Entry: ' . $jeId, 'remove' => ['journal_entry_id']];
}

$whereSQL = 'WHERE ' . implode(' AND ', $sqlWhere);

$orderSQL = 'ORDER BY ' . $sortBy . ' ' . $sortOrder;
$offset   = ($page - 1) * $pageSize;
$limitSQL = 'LIMIT :limit OFFSET :offset';

$countSQL = "$cteSQL SELECT COUNT(*) FROM transactions $whereSQL";
$countStmt= $pdo->prepare($countSQL);
foreach ($sqlParams as $param => $value) {
    $countStmt->bindValue($param, $value);
}
$countStmt->execute();
$totalRecords = $countStmt->fetchColumn();
$totalPages   = ceil($totalRecords / $pageSize);

$allCount = (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE is_deleted = 0")->fetchColumn();

$dataSQL = "$cteSQL SELECT * FROM transactions $whereSQL $orderSQL $limitSQL";
$dataStmt= $pdo->prepare($dataSQL);
foreach ($sqlParams as $param => $value) {
    $type = PDO::PARAM_STR;
    if (is_int($value))  $type = PDO::PARAM_INT;
    if (is_bool($value)) $type = PDO::PARAM_BOOL;
    $dataStmt->bindValue($param, $value, $type);
}
$dataStmt->bindValue(':limit', (int)$pageSize, PDO::PARAM_INT);
$dataStmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
$dataStmt->execute();
$transactions = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

$moduleIds = [];
foreach ($transactions as $tran) {
    if (!empty($tran['module_id']) && $tran['module_id'] > 0) {
        $moduleIds[] = (int)$tran['module_id'];
    }
}
$moduleIds = array_unique($moduleIds);
$moduleInfo = [];

$activeMatchSet = [];
if ($account !== '') {
    if ($includeChildren) {
        $activeMatchSet = array_flip(transactionsAccountSubtree($childrenMap, $account));
    } else {
        $activeMatchSet = [ $account => true ];
    }
}
?>
<?php if (!$isHtmx): ?>
<h1>Transactions</h1>
<?php
if (!empty($errors)) {
    echo '<div id="message-container" class="alert sticky-message">';
    foreach ($errors as $error) {
        echo '<p>' . htmlspecialchars($error) . '</p>';
    }
    echo '</div>';
}
if (!empty($_SESSION['success'])) {
    echo '<div id="message-container" class="success sticky-message" >';
    echo '<p>' . htmlspecialchars($_SESSION['success']) . '</p>';
    echo '</div>';
    unset($_SESSION['success']);
}
?>

<script>
var accountMap = <?php
    $jsMap = [];
    foreach ($accountMap as $code => $name) {
        $jsMap[$code] = $name . " ($code)";
    }
    echo json_encode($jsMap, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
?>;
</script>

<div class="button-container">
    <?php if (checkRole(['transactions_add'])): ?>
        <button type="button" class="button button-left" id="add-transaction-button">Add Transaction</button>
        <button type="button" class="button button-left" id="add-transaction-with-vat-button">Add Transaction With VAT</button>
    <?php endif; ?>
    <button type="button" class="button button-right" id="toggle-filters-button">Toggle Filters</button>
</div>

<style>
#filter-form {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: 10px 14px;
    margin-bottom: 16px;
    padding: 12px 14px;
    border: 1px solid var(--color-border);
    border-radius: 6px;
    background-color: var(--color-form-tint);
}
#filter-form .filter-field {
    display: flex;
    flex-direction: column;
    gap: 4px;
}
#filter-form .filter-field label {
    font-size: 0.78em;
    font-weight: 600;
    color: var(--color-muted);
    text-transform: uppercase;
    letter-spacing: 0.03em;
}
#filter-form .filter-field input,
#filter-form .filter-field select {
    padding: 6px 8px;
    border: 1px solid var(--color-border);
    border-radius: 4px;
    font-size: 0.9em;
    background: var(--color-surface);
    color: inherit;
}
#filter-form .filter-field-account {
    min-width: 260px;
}
#filter-form .filter-range {
    display: flex;
    gap: 6px;
    align-items: flex-end;
}
#filter-form .range-sub {
    display: flex;
    flex-direction: column;
    gap: 4px;
}
#filter-form .range-sub label {
    font-size: 0.7em;
}
#filter-form .filter-actions {
    display: flex;
    gap: 8px;
    align-items: flex-end;
    margin-left: auto;
}
#transactions-table-fragment .results-area {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 16px;
    margin-bottom: 12px;
}
#transactions-table-fragment .result-count {
    font-size: 0.9em;
    color: var(--color-muted);
}
#transactions-table-fragment .chips-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}
#transactions-table-fragment .chips-label {
    font-size: 0.8em;
    color: var(--color-muted);
}
#transactions-table-fragment .chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 8px;
    font-size: 0.8em;
    border: 1px solid var(--color-border);
    border-radius: 999px;
    background: var(--color-filter-chip);
    color: #383d41;
    text-decoration: none;
}
#transactions-table-fragment .chip:hover {
    border-color: var(--color-primary);
    color: var(--color-primary);
}
#transactions-table-fragment .chip-x {
    font-weight: bold;
    line-height: 1;
}
#transactions-table-fragment .chip-empty {
    font-size: 0.8em;
    color: var(--color-muted);
    font-style: italic;
}
#transactions-table-fragment td.side-match {
    background-color: rgba(15, 92, 70, 0.08);
}
#transactions-table-fragment .side-badge {
    display: inline-block;
    margin-left: 6px;
    padding: 1px 5px;
    font-size: 0.7em;
    font-weight: 700;
    border-radius: 3px;
    background: var(--color-primary);
    color: #fff;
}
#transactions-table-fragment .side-badge.cr {
    background: #b26a00;
}
</style>

<form method="GET" action="transactions.php" id="filter-form"
      hx-get="transactions.php" hx-target="#transactions-table-fragment" hx-swap="innerHTML" hx-select="#transactions-table-fragment">
    <div class="filter-field filter-field-account">
        <label>Account</label>
        <?php
        renderSmartAccountPicker($pdo, [
            'id'      => 'filter_account',
            'name'    => 'account',
            'label'   => '',
            'context' => 'filter',
            'required'=> false,
            'value'   => (string)($state['account'] ?? ''),
        ]);
        ?>
    </div>
    <div class="filter-field">
        <label for="include_children">Sub-accounts</label>
        <select id="include_children" name="include_children">
            <option value="yes" <?php echo (($state['include_children'] ?? 'yes') !== 'no') ? 'selected' : ''; ?>>Include</option>
            <option value="no"  <?php echo (($state['include_children'] ?? 'yes') === 'no') ? 'selected' : ''; ?>>Exact only</option>
        </select>
    </div>
    <div class="filter-field">
        <label for="account_side">Side</label>
        <select id="account_side" name="account_side">
            <option value="all"    <?php echo ($state['account_side'] ?? 'all') === 'all' ? 'selected' : ''; ?>>All (DR or CR)</option>
            <option value="debit"  <?php echo ($state['account_side'] ?? 'all') === 'debit' ? 'selected' : ''; ?>>Debit only</option>
            <option value="credit" <?php echo ($state['account_side'] ?? 'all') === 'credit' ? 'selected' : ''; ?>>Credit only</option>
        </select>
    </div>
    <div class="filter-field">
        <label for="date_preset">Date</label>
        <select id="date_preset" name="date_preset">
            <?php
            $datePresetOptions = [
                'all' => 'All Time', 'today' => 'Today', 'yesterday' => 'Yesterday',
                'this_week' => 'This Week', 'last_week' => 'Last Week',
                'this_month' => 'This Month', 'last_month' => 'Last Month',
                'this_year' => 'This Year', 'last_year' => 'Last Year',
                'exact' => 'Exact Date', 'custom' => 'Custom Range',
            ];
            $curPreset = (string)($state['date_preset'] ?? 'all');
            foreach ($datePresetOptions as $val => $lbl):
                echo '<option value="' . $val . '"' . ($curPreset === $val ? ' selected' : '') . '>' . $lbl . '</option>';
            endforeach;
            ?>
        </select>
    </div>
    <div class="filter-field" id="date-exact-wrap" style="display:none;">
        <label for="transaction_date">Exact Date</label>
        <input type="date" id="transaction_date" name="transaction_date" value="<?php echo htmlspecialchars($state['transaction_date'] ?? ''); ?>">
    </div>
    <div class="filter-field" id="date-range-wrap" style="display:none;">
        <label>Custom Range</label>
        <div class="filter-range">
            <div class="range-sub">
                <label for="start_date">From</label>
                <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($state['start_date'] ?? ''); ?>">
            </div>
            <div class="range-sub">
                <label for="end_date">To</label>
                <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($state['end_date'] ?? ''); ?>">
            </div>
        </div>
    </div>
    <div class="filter-field">
        <label for="description">Description</label>
        <input type="text" id="description" name="description" value="<?php echo htmlspecialchars($state['description'] ?? ''); ?>" placeholder="Search description…">
    </div>
    <div class="filter-field">
        <label for="amount_min">Amount Min</label>
        <input type="number" step="0.01" id="amount_min" name="amount_min" value="<?php echo htmlspecialchars($state['amount_min'] ?? ''); ?>">
    </div>
    <div class="filter-field">
        <label for="amount_max">Amount Max</label>
        <input type="number" step="0.01" id="amount_max" name="amount_max" value="<?php echo htmlspecialchars($state['amount_max'] ?? ''); ?>">
    </div>
    <div class="filter-field" id="advanced-wrap" style="display:none;">
        <label for="journal_entry_id">Journal Entry ID</label>
        <input type="number" id="journal_entry_id" name="journal_entry_id" value="<?php echo htmlspecialchars($state['journal_entry_id'] ?? ''); ?>">
    </div>
    <div class="filter-actions">
        <button type="submit" class="button">Filter</button>
        <a href="transactions.php?reset_filters=1" class="button" id="reset-filters-button">Reset</a>
        <button type="button" class="button" id="advanced-toggle">Advanced</button>
    </div>
</form>
<?php endif; ?>

<div id="transactions-table-fragment" hx-boost="true" hx-target="#transactions-table-fragment" hx-swap="innerHTML" hx-select="#transactions-table-fragment">
<div class="results-area">
    <div class="result-count">Showing <?php echo number_format((int)$totalRecords); ?> of <?php echo number_format($allCount); ?> transactions</div>
    <div class="chips-row">
        <span class="chips-label">Active filters:</span>
        <?php if (empty($chips)): ?>
            <span class="chip-empty">None</span>
        <?php else: ?>
            <?php foreach ($chips as $chip):
                $chipParams = $state;
                foreach ($chip['remove'] as $k) { unset($chipParams[$k]); }
                unset($chipParams['page']);
                $chipHref = '?' . http_build_query($chipParams);
            ?>
                <a class="chip" href="<?php echo htmlspecialchars($chipHref); ?>" title="Remove this filter">
                    <?php echo htmlspecialchars($chip['label']); ?> <span class="chip-x">&times;</span>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="table-scroll">
<table>
    <thead>
    <tr>
        <?php
        $headers = [
            'id'              => 'ID',
            'debit_account'   => 'Debit Account',
            'credit_account'  => 'Credit Account',
            'amount'          => 'Amount',
            'description'     => 'Description',
            'transaction_date'=> 'Transaction Date'
        ];
        foreach ($headers as $key => $label) {
            $currentSort = ($sortBy === $key) ? 'sort-' . strtolower($sortOrder) : '';
            echo '<th class="' . $currentSort . '">';
            echo '<a href="?' . buildQuery(array_merge($state, [
                'sort_by' => $key,
                'sort_order' => ($sortBy === $key && $sortOrder === 'ASC') ? 'desc' : 'asc',
                'page' => 1
            ])) . '">';
            echo htmlspecialchars($label);
            echo '</a>';
            echo '</th>';
        }
        ?>
        <th>Actions</th>
    </tr>
    </thead>
    <tbody>
    <?php if (!empty($transactions)): ?>
        <?php foreach ($transactions as $transaction):
            $isDebitMatch  = ($activeMatchSet !== [] && isset($activeMatchSet[(string)$transaction['debit_account']]));
            $isCreditMatch = ($activeMatchSet !== [] && isset($activeMatchSet[(string)$transaction['credit_account']]));
        ?>
            <tr>
                <td><?php echo htmlspecialchars($transaction['id'] ?? ''); ?></td>
                <td class="<?php echo $isDebitMatch ? 'side-match' : ''; ?>">
                    <?php
                    $debitCode = $transaction['debit_account'] ?? '';
                    $debitName = $accountMap[$debitCode] ?? $debitCode;
                    echo htmlspecialchars($debitName);
                    if ($isDebitMatch): ?>
                        <span class="side-badge">DR</span>
                    <?php endif; ?>
                </td>
                <td class="<?php echo $isCreditMatch ? 'side-match' : ''; ?>">
                    <?php
                    $creditCode = $transaction['credit_account'] ?? '';
                    $creditName = $accountMap[$creditCode] ?? $creditCode;
                    echo htmlspecialchars($creditName);
                    if ($isCreditMatch): ?>
                        <span class="side-badge cr">CR</span>
                    <?php endif; ?>
                </td>
                <td><?php echo htmlspecialchars(number_format($transaction['amount'] ?? 0, 2)); ?></td>
                <td><?php echo htmlspecialchars($transaction['description'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($transaction['transaction_date'] ?? ''); ?></td>
<td hx-boost="false">
    <?php ?>
    <?php if (checkRole(['journal_entry_view']) && ($transaction['journal_entry_id'] ?? 0) != 0): ?>
        <a href="edit_journal_entry.php?id=<?php echo htmlspecialchars($transaction['journal_entry_id']); ?>&transaction_id=<?php echo htmlspecialchars($transaction['id']); ?>" class="button" target="_blank" rel="noopener noreferrer">Journal Entry</a>
    <?php endif; ?>

    <?php if (hasRole('documents_view')): ?>
        <a href="documents.php?entity_type=transaction&entity_id=<?php echo htmlspecialchars($transaction['id']); ?>" class="button">Documents</a>
    <?php endif; ?>

    <?php if (checkRole(['transactions_delete']) && ($transaction['journal_entry_id'] ?? 0) == 0 && isTransactionDateAllowed($transaction['transaction_date'], $allowedDateRanges)): ?>
        <form action="transactions.php" method="POST" style="display:inline;"
            hx-post="transactions.php" hx-target="#transactions-table-fragment" hx-swap="innerHTML" hx-select="#transactions-table-fragment"
            hx-confirm="Are you sure?">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="delete_transaction_id" value="<?php echo htmlspecialchars($transaction['id']); ?>">
            <button type="submit" class="button delete-button">Delete</button>
        </form>
    <?php endif; ?>

    <?php
    do_action('TRANSACTIONS_ACTIONS_COLUMN', ['transaction' => $transaction]);
    ?>
    <?php ?>
</td>
            </tr>
        <?php endforeach; ?>
    <?php else: ?>
        <tr><td colspan="7">No transactions found.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
</div>

<div class="pagination-controls">
    <div class="pagination">
        <?php
        $range = 2;
        $start = max(1, $page - $range);
        $end   = min($totalPages, $page + $range);

        if ($page > 1) {
            echo '<a href="?' . buildQuery(array_merge($state, ['page' => $page - 1])) . '">&laquo; Prev</a>';
        }
        if ($start > 1) {
            echo '<a href="?' . buildQuery(array_merge($state, ['page' => 1])) . '">1</a>';
            if ($start > 2) {
                echo '<span>...</span>';
            }
        }
        for ($i = $start; $i <= $end; $i++) {
            if ($i == $page) {
                echo '<a href="?' . buildQuery(array_merge($state, ['page' => $i])) . '" class="active">' . $i . '</a>';
            } else {
                echo '<a href="?' . buildQuery(array_merge($state, ['page' => $i])) . '">' . $i . '</a>';
            }
        }
        if ($end < $totalPages) {
            if ($end < $totalPages - 1) {
                echo '<span>...</span>';
            }
            echo '<a href="?' . buildQuery(array_merge($state, ['page' => $totalPages])) . '">' . $totalPages . '</a>';
        }
        if ($page < $totalPages) {
            echo '<a href="?' . buildQuery(array_merge($state, ['page' => $page + 1])) . '">Next &raquo;</a>';
        }
        ?>
    </div>
    <form method="GET" action="transactions.php" id="page_size_form">
        <?php
        $currentParams = $state;
        unset($currentParams['page_size'], $currentParams['page']);
        foreach ($currentParams as $key => $val) {
            echo '<input type="hidden" name="' . htmlspecialchars($key) . '" value="' . htmlspecialchars($val) . '">';
        }
        ?>
        <input type="hidden" name="page" value="1">
        <label for="page_size">Show
            <select id="page_size" name="page_size" onchange="document.getElementById('page_size_form').submit()" style="padding: 5px;">
                <?php
                foreach ($allowedPageSizes as $sz) {
                    $selected = ($sz === $pageSize) ? 'selected' : '';
                    echo '<option value="' . $sz . '" ' . $selected . '>' . $sz . '</option>';
                }
                ?>
            </select>
            results per page
        </label>
    </form>
</div>
</div>
<?php if (!$isHtmx): ?>

<?php if (checkRole(['transactions_add'])): ?>
<div id="add-transaction-modal" class="transaction-modal">
    <div class="transaction-modal-content form-container">
        <span class="transaction-close-modal">&times;</span>
        <h2>Add Transaction</h2>

        <label for="no_vat_template" style="width: 100%">Template</label>
        <select id="no_vat_template" name="no_vat_template" style="width: 100%;">
            <option value="">Custom Transaction</option>
        </select>

        <form action="transactions.php" method="POST">
            <?php echo csrf_field(); ?>
            <label for="modal_transaction_date">Transaction Date</label>
            <input type="date" id="modal_transaction_date" name="transaction_date" required
                   value="<?php echo !empty($errors) ? htmlspecialchars($_POST['transaction_date'] ?? '') : ''; ?>">

            <?php
            $modalSelectedDebit = (!empty($errors)) ? ($_POST['debit_account'] ?? '') : '';
            renderSmartAccountPicker($pdo, [
                'id' => 'modal_debit_account',
                'name' => 'debit_account',
                'label' => 'Debit Account',
                'context' => 'debit',
                'required' => true,
                'value' => $modalSelectedDebit,
                'description' => 'transaction_description',
            ]);
            $modalSelectedCredit = (!empty($errors)) ? ($_POST['credit_account'] ?? '') : '';
            renderSmartAccountPicker($pdo, [
                'id' => 'modal_credit_account',
                'name' => 'credit_account',
                'label' => 'Credit Account',
                'context' => 'credit',
                'required' => true,
                'value' => $modalSelectedCredit,
                'description' => 'transaction_description',
            ]);
            ?>

            <?php
            $amountValue = !empty($errors) ? htmlspecialchars($_POST['amount'] ?? '') : '';
            renderInput('number', 'amount', 'Amount', $amountValue, true, ['step' => '0.01', 'min' => '0']);
            $descriptionValue = !empty($errors) ? htmlspecialchars($_POST['transaction_description'] ?? '') : '';
            renderTextarea('transaction_description', 'Description', $descriptionValue);
            ?>

            <div class="button-group">
                <button type="submit" name="add_transaction" class="button">Add Transaction</button>
                <button type="button" class="button" id="cancel-button">Cancel</button>
            </div>
        </form>
    </div>
</div>

<div id="add-transaction-with-vat-modal" class="transaction-modal">
    <div class="transaction-modal-content form-container">
        <span class="transaction-close-modal vat-modal-close">&times;</span>
        <h2>Add Transaction With VAT</h2>

        <label for="vat_template" style="width: 100%">Template</label>
        <select id="vat_template" name="vat_template" style="width: 100%">
            <option value="">Custom Transaction</option>
        </select>

        <form action="transactions.php" method="POST" id="vat-transaction-form">
            <?php echo csrf_field(); ?>
            <label for="vat_transaction_date">Transaction Date</label>
            <input type="date" id="vat_transaction_date" name="vat_transaction_date" required
                   value="<?php echo !empty($errors) ? htmlspecialchars($_POST['vat_transaction_date'] ?? '') : ''; ?>">

            <?php
            $postedPrimary = (!empty($errors)) ? ($_POST['vat_primary_account'] ?? '') : '';
            renderSmartAccountPicker($pdo, [
                'id' => 'vat_primary_account',
                'name' => 'vat_primary_account',
                'label' => 'Primary Account',
                'context' => 'primary',
                'required' => true,
                'value' => $postedPrimary,
                'description' => 'vat_description',
            ]);
            ?>

            <label for="vat_primary_position">Primary Account Position</label>
            <select id="vat_primary_position" name="vat_primary_position" required>
                <option value="">-- Select Debit or Credit --</option>
                <option value="debit"  <?php echo (!empty($_POST['vat_primary_position']) && $_POST['vat_primary_position'] === 'debit') ? 'selected' : ''; ?>>Debit</option>
                <option value="credit" <?php echo (!empty($_POST['vat_primary_position']) && $_POST['vat_primary_position'] === 'credit') ? 'selected' : ''; ?>>Credit</option>
            </select>

            <?php
            $vatAmountValue = !empty($errors) ? htmlspecialchars($_POST['TotalAmount'] ?? '') : '';
            renderInput('number', 'TotalAmount', 'Amount (Total)', $vatAmountValue, true, ['step' => '0.01', 'min' => '0']);

            $vatDescValue = !empty($errors) ? htmlspecialchars($_POST['vat_description'] ?? '') : '';
            renderTextarea('vat_description', 'Description', $vatDescValue);
            ?>

            <label for="vat_reversal" style="display:inline;">
                <input type="checkbox" id="vat_reversal" name="vat_reversal" value="1"
                <?php
                echo (!empty($_POST['vat_reversal'])) ? 'checked' : '';
                ?>
                />
                Reversal
            </label>

            <br><br>

            <?php
            $postedSecondary = (!empty($errors)) ? ($_POST['vat_secondary_account'] ?? '') : '';
            renderSmartAccountPicker($pdo, [
                'id' => 'vat_secondary_account',
                'name' => 'vat_secondary_account',
                'label' => 'Secondary Account',
                'context' => 'secondary',
                'required' => true,
                'value' => $postedSecondary,
                'description' => 'vat_description',
            ]);
            ?>

            <label for="vat_rate_id">VAT Rate</label>
            <select id="vat_rate_id" name="vat_rate_id" required>
                <option value="">-- Select VAT Rate --</option>
                <?php
                if (!empty($vatRates)) {
                    foreach ($vatRates as $vr) {
                        $rId   = (int)$vr['id'];
                        $rName = htmlspecialchars($vr['rate_name']);
                        $rVal  = htmlspecialchars($vr['rate_value']);
                        $sel   = (!empty($_POST['vat_rate_id']) && (int)$_POST['vat_rate_id'] === $rId) ? 'selected' : '';
                        echo "<option value=\"$rId\" data-rate-value=\"$rVal\" $sel>$rName ({$rVal}%)</option>";
                    }
                }
                ?>
            </select>

            <div class="button-group">
                <button type="submit" name="add_transaction_with_vat" class="button">Add Transaction With VAT</button>
                <button type="button" class="button" id="cancel-vat-button">Cancel</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var modal = document.getElementById('add-transaction-modal');
    var addBtn = document.getElementById('add-transaction-button');
    var toggleFiltersBtn = document.getElementById('toggle-filters-button');
    var filterForm = document.getElementById('filter-form');
    var span = document.getElementsByClassName('transaction-close-modal')[0];
    var cancelBtn = document.getElementById('cancel-button');

    var allowedRanges = <?php echo json_encode($allowedDateRanges); ?>;
    function isDateAllowed(dateStr) {
        var test = new Date(dateStr + 'T00:00:00');
        for(var i=0; i<allowedRanges.length; i++){
            var rStart = new Date(allowedRanges[i].start + 'T00:00:00');
            var rEnd   = new Date(allowedRanges[i].end   + 'T00:00:00');
            if(test >= rStart && test <= rEnd){
                return true;
            }
        }
        return false;
    }
    var dateInputs = [
        document.getElementById('modal_transaction_date'),
        document.getElementById('vat_transaction_date')
    ].filter(Boolean);

    dateInputs.forEach(function(inp){
        inp.addEventListener('change', function(){
            var val = inp.value;
            if(val && !isDateAllowed(val)){
                alert('That date is not allowed because the financial period or VAT period is closed.');
                inp.value = '';
            }
        });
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

    function setFilterFormDisplay(isVisible) {
        filterForm.style.display = isVisible ? 'flex' : 'none';
        sessionStorage.setItem('filterFormVisible', isVisible ? 'true' : 'false');
    }
    function areFiltersApplied() {
        var fields = [
            'filter_account','account_side','include_children','date_preset',
            'transaction_date','start_date','end_date','description',
            'amount_min','amount_max','journal_entry_id'
        ];
        for (var i=0; i<fields.length; i++){
            var f = document.getElementById(fields[i]);
            if (f) {
                if ((f.type==='select-one'||f.type==='select-multiple') && f.value!=='') return true;
                else if ((f.value||'').trim()!=='') return true;
            }
        }
        return false;
    }
    var savedState = sessionStorage.getItem('filterFormVisible');
    if (savedState===null) {
        setFilterFormDisplay(true);
    } else {
        setFilterFormDisplay(savedState==='true');
    }
    if (toggleFiltersBtn && filterForm) {
        toggleFiltersBtn.addEventListener('click', function() {
            var currentlyVisible = (filterForm.style.display !== 'none' && filterForm.style.display !== '');
            setFilterFormDisplay(!currentlyVisible);
        });
    }

    var datePresetSelect = document.getElementById('date_preset');
    var dateExactWrap = document.getElementById('date-exact-wrap');
    var dateRangeWrap = document.getElementById('date-range-wrap');
    function updateDatePresetVisibility() {
        var preset = datePresetSelect ? datePresetSelect.value : 'all';
        if (dateExactWrap) dateExactWrap.style.display = (preset === 'exact') ? 'flex' : 'none';
        if (dateRangeWrap) dateRangeWrap.style.display = (preset === 'custom') ? 'flex' : 'none';
    }
    if (datePresetSelect) {
        datePresetSelect.addEventListener('change', updateDatePresetVisibility);
        updateDatePresetVisibility();
    }
    var advancedToggle = document.getElementById('advanced-toggle');
    var advancedWrap = document.getElementById('advanced-wrap');
    var jeInput = document.getElementById('journal_entry_id');
    if (advancedToggle && advancedWrap) {
        if (jeInput && jeInput.value) {
            advancedWrap.style.display = 'flex';
        }
        advancedToggle.addEventListener('click', function() {
            var visible = (advancedWrap.style.display !== 'none' && advancedWrap.style.display !== '');
            advancedWrap.style.display = visible ? 'none' : 'flex';
        });
    }

    if(addBtn){
        addBtn.addEventListener('click', function() {
            modal.style.display = 'block';
        });
    }
    if(span){
        span.addEventListener('click', function() {
            modal.style.display = 'none';
        });
    }
    if(cancelBtn){
        cancelBtn.addEventListener('click', function() {
            modal.style.display = 'none';
        });
    }
    window.addEventListener('click', function(e) {
        if (e.target === modal) {
            modal.style.display = 'none';
        }
    });

    if (sessionStorage.getItem('transactionsScrollPosition')) {
        window.scrollTo(0, parseInt(sessionStorage.getItem('transactionsScrollPosition'), 10));
    }
    window.addEventListener('scroll', function() {
        sessionStorage.setItem('transactionsScrollPosition', window.scrollY);
    });

    var vatModal          = document.getElementById('add-transaction-with-vat-modal');
    var addTransactionVat = document.getElementById('add-transaction-with-vat-button');
    var vatModalCloseSpan = document.querySelector('.vat-modal-close');
    var cancelVatBtn      = document.getElementById('cancel-vat-button');

    if(addTransactionVat && vatModal) {
        addTransactionVat.addEventListener('click', function() {
            vatModal.style.display = 'block';
        });
    }
    if(vatModalCloseSpan) {
        vatModalCloseSpan.addEventListener('click', function() {
            vatModal.style.display = 'none';
        });
    }
    if(cancelVatBtn) {
        cancelVatBtn.addEventListener('click', function() {
            vatModal.style.display = 'none';
        });
    }
    window.addEventListener('click', function(e) {
        if(e.target === vatModal) {
            vatModal.style.display = 'none';
        }
    });

    var totalAmountInput       = document.getElementById('TotalAmount');
    var vatRateSelect          = document.getElementById('vat_rate_id');
    var primaryPositionSelect  = document.getElementById('vat_primary_position');
    var primaryAccountSelect   = document.getElementById('vat_primary_account');
    var secondaryAccountSelect = document.getElementById('vat_secondary_account');
    var reversalCheckbox       = document.getElementById('vat_reversal');

    var netLineElem            = document.getElementById('vat-net-line');
    var vatLineElem            = document.getElementById('vat-vat-line');

    const noVatSelect = document.getElementById('no_vat_template');
    if (noVatSelect && window.TransactionsTemplates && window.TransactionsTemplates.noVAT) {
        while (noVatSelect.options.length > 1) {
            noVatSelect.remove(1);
        }
        (window.TransactionsTemplates.noVAT.templates || []).forEach(t => {
            const opt = document.createElement('option');
            opt.value = t.value;
            opt.textContent = t.label;
            noVatSelect.appendChild(opt);
        });
    }

    const vatSelect = document.getElementById('vat_template');
    if (vatSelect && window.TransactionsTemplates && window.TransactionsTemplates.withVAT) {
        while (vatSelect.options.length > 1) {
            vatSelect.remove(1);
        }
        (window.TransactionsTemplates.withVAT.templates || []).forEach(t => {
            const opt = document.createElement('option');
            opt.value = t.value;
            opt.textContent = t.label;
            vatSelect.appendChild(opt);
        });
    }

    if (noVatSelect) {
        noVatSelect.addEventListener('change', function() {
            if (typeof TransactionsTemplates !== 'undefined'
                && typeof TransactionsTemplates.noVAT !== 'undefined') {
                TransactionsTemplates.noVAT.applyTemplate(
                    noVatSelect.value,
                    document.getElementById('modal_debit_account'),
                    document.getElementById('modal_credit_account')
                );
            }
        });
    }

    if (vatSelect) {
        vatSelect.addEventListener('change', function(){
            if (typeof TransactionsTemplates !== 'undefined'
                && typeof TransactionsTemplates.withVAT !== 'undefined') {
                TransactionsTemplates.withVAT.applyTemplate(
                    vatSelect.value,
                    document.getElementById('vat_primary_account'),
                    document.getElementById('vat_primary_position'),
                    document.getElementById('vat_secondary_account')
                );
            }
        });
    }

});
</script>

<style>
.transaction-modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    overflow: auto;
    background-color: rgba(0,0,0,0.4);
}
.transaction-modal-content {
    background-color: #fefefe;
    margin: 2% auto;
    padding: 20px;
    border: 1px solid #888;
    width: 50%;
    border-radius: 4px;
    position: relative;
}
.transaction-close-modal {
    color: #aaa;
    float: right;
    font-size: 28px;
    font-weight: bold;
    position: absolute;
    right: 15px;
    top: 10px;
    cursor: pointer;
}
.transaction-close-modal:hover,
.transaction-close-modal:focus {
    color: black;
    text-decoration: none;
    cursor: pointer;
}
</style>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<script src="/templates/transactions.php"></script>
<script src="js/account_picker_smart.js"></script>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>
