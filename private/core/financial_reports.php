<?php
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'error_handling.php');
require_once(CORE_PATH . 'vat_periods.php');
if (!defined('VAT_PAYABLE_ACC_CODE')) {
define('VAT_PAYABLE_ACC_CODE', 'B75');
}
if (!defined('VAT_RECEIVABLE_ACC_CODE')) {
define('VAT_RECEIVABLE_ACC_CODE', 'B76');
}
function tb_set_net_balance(array &$r): void
{
$net = round((float)($r['total_credit'] ?? 0) - (float)($r['total_debit'] ?? 0), 2);
if ($net > 0) {
$r['balance_debit'] = 0.0;
$r['balance_credit'] = $net;
} elseif ($net < 0) {
$r['balance_debit'] = -$net;
$r['balance_credit'] = 0.0;
} else {
$r['balance_debit'] = 0.0;
$r['balance_credit'] = 0.0;
}
}
function tb_rollup_control_accounts(array $rows): array
{
    $controls = [];
    if (defined('ACCOUNTS_RECEIVABLE_ACC_CODE')) $controls[] = ACCOUNTS_RECEIVABLE_ACC_CODE;
    if (defined('ACCOUNTS_PAYABLE_ACC_CODE'))   $controls[] = ACCOUNTS_PAYABLE_ACC_CODE;
    if (empty($controls)) return $rows;

    $byCode = [];
    foreach ($rows as $i => $r) {
        $byCode[$r['code']] = $i;
    }

    $children = [];
    foreach ($rows as $r) {
        $p = $r['parent'] ?? null;
        if ($p !== null && $p !== '') {
            $children[$p][] = $r['code'];
        }
    }

    foreach ($controls as $ctrl) {
        if (!isset($byCode[$ctrl])) continue;
        $descendants = [];
        $queue = [$ctrl];
        $visited = [$ctrl => true];
        while (!empty($queue)) {
            $cur = array_shift($queue);
            foreach ($children[$cur] ?? [] as $child) {
                if (!isset($visited[$child])) {
                    $visited[$child] = true;
                    $descendants[] = $child;
                    $queue[] = $child;
                }
            }
        }
        if (empty($descendants)) continue;

        $ctrlIdx = $byCode[$ctrl];
        foreach ($descendants as $d) {
            $dIdx = $byCode[$d];
            foreach (['total_debit','total_credit','bf_debit','bf_credit','closing_debit','closing_credit'] as $f) {
                $rows[$ctrlIdx][$f] = round((float)($rows[$ctrlIdx][$f] ?? 0) + (float)($rows[$dIdx][$f] ?? 0), 2);
            }
            $rows[$dIdx]['_rollup_removed'] = true;
        }
        tb_set_net_balance($rows[$ctrlIdx]);
    }

    return array_values(array_filter($rows, function ($r) {
        return empty($r['_rollup_removed']);
    }));
}
function calculateTrialBalance($pdo): array
{
try {
$stmt = $pdo->prepare("
SELECT
a.account_type,
a.code,
a.name,
SUM(CASE WHEN t.debit_account = a.code THEN t.amount ELSE 0 END) as total_debit,
SUM(CASE WHEN t.credit_account = a.code THEN t.amount ELSE 0 END) as total_credit
FROM accounts a
LEFT JOIN transactions t ON (t.debit_account = a.code OR t.credit_account = a.code)
AND t.is_deleted = 0
AND t.journal_entry_id NOT IN (SELECT id FROM journal_entries WHERE is_opening = 1 AND is_deleted = 0)
GROUP BY a.code, a.account_type, a.name
ORDER BY
CASE
WHEN LOWER(a.account_type) = 'asset' THEN 1
WHEN LOWER(a.account_type) = 'liability' THEN 2
WHEN LOWER(a.account_type) = 'equity' THEN 3
WHEN LOWER(a.account_type) = 'revenue' THEN 4
WHEN LOWER(a.account_type) = 'expense' THEN 5
ELSE 6
END,
a.code ASC
 ");
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as &$r) {
tb_set_net_balance($r);
}
unset($r);
return $rows;
} catch (PDOException $e) {
logError($pdo, 'Calculate Trial Balance Error: ' . $e->getMessage());
return [];
}
}
function calculateTrialBalanceForDateRange($pdo, string $startDate, string $endDate): array
{
try {
$stmt = $pdo->prepare("
SELECT
a.account_type,
a.code,
a.name,
a.parent,
COALESCE(SUM(CASE WHEN t.debit_account = a.code THEN t.amount ELSE 0 END), 0) AS total_debit,
COALESCE(SUM(CASE WHEN t.credit_account = a.code THEN t.amount ELSE 0 END), 0) AS total_credit
FROM accounts a
LEFT JOIN transactions t ON (
(t.debit_account = a.code OR t.credit_account = a.code)
AND t.transaction_date BETWEEN ? AND ?
AND t.is_deleted = 0
AND t.journal_entry_id NOT IN (SELECT id FROM journal_entries WHERE is_opening = 1 AND is_deleted = 0)
)
GROUP BY a.code, a.account_type, a.name, a.parent
ORDER BY
CASE
WHEN LOWER(a.account_type) = 'asset' THEN 1
WHEN LOWER(a.account_type) = 'liability' THEN 2
WHEN LOWER(a.account_type) = 'equity' THEN 3
WHEN LOWER(a.account_type) = 'revenue' THEN 4
WHEN LOWER(a.account_type) = 'expense' THEN 5
ELSE 7
END,
a.code ASC;
");
$stmt->execute([$startDate, $endDate]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$bfStmt = $pdo->prepare("
SELECT
a.code,
COALESCE(SUM(CASE WHEN t.debit_account = a.code THEN t.amount ELSE 0 END), 0) AS bf_debit,
COALESCE(SUM(CASE WHEN t.credit_account = a.code THEN t.amount ELSE 0 END), 0) AS bf_credit
FROM accounts a
LEFT JOIN transactions t ON (
(t.debit_account = a.code OR t.credit_account = a.code)
AND t.transaction_date < ?
AND t.is_deleted = 0
AND t.journal_entry_id NOT IN (SELECT id FROM journal_entries WHERE is_opening = 1 AND is_deleted = 0)
)
GROUP BY a.code
");
$bfStmt->execute([$startDate]);
$bf = [];
foreach ($bfStmt->fetchAll(PDO::FETCH_ASSOC) as $b) {
$bf[$b['code']] = [(float)$b['bf_debit'], (float)$b['bf_credit']];
}
foreach ($rows as &$r) {
$bfd = $bf[$r['code']][0] ?? 0.0;
$bfc = $bf[$r['code']][1] ?? 0.0;
$r['bf_debit'] = $bfd;
$r['bf_credit'] = $bfc;
$r['closing_debit'] = (float)$r['total_debit'] + $bfd;
$r['closing_credit'] = (float)$r['total_credit'] + $bfc;
tb_set_net_balance($r);
}
unset($r);
return $rows;
} catch (PDOException $e) {
logError($pdo, 'Calculate Trial Balance For Date Range Error: ' . $e->getMessage());
return [];
}
}
function calculateAccountMovementsForDateRange($pdo, string $startDate, string $endDate): array
{
try {
$stmt = $pdo->prepare("
SELECT
a.account_type,
a.code,
a.name,
a.parent,
COALESCE(SUM(CASE WHEN t.debit_account = a.code THEN t.amount ELSE 0 END), 0) AS total_debit,
COALESCE(SUM(CASE WHEN t.credit_account = a.code THEN t.amount ELSE 0 END), 0) AS total_credit
FROM accounts a
LEFT JOIN transactions t ON (
(t.debit_account = a.code OR t.credit_account = a.code)
AND t.transaction_date BETWEEN ? AND ?
AND t.is_deleted = 0
AND t.journal_entry_id NOT IN (SELECT id FROM journal_entries WHERE (is_closing = 1 OR is_opening = 1) AND is_deleted = 0)
)
GROUP BY a.code, a.account_type, a.name, a.parent
ORDER BY
CASE
WHEN LOWER(a.account_type) = 'asset' THEN 1
WHEN LOWER(a.account_type) = 'liability' THEN 2
WHEN LOWER(a.account_type) = 'equity' THEN 3
WHEN LOWER(a.account_type) IN ('revenue','income') THEN 4
WHEN LOWER(a.account_type) = 'expense' THEN 5
ELSE 7
END,
a.code ASC;
");
$stmt->execute([$startDate, $endDate]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as &$r) {
$td = (float)($r['total_debit'] ?? 0);
$tc = (float)($r['total_credit'] ?? 0);
$type = strtolower((string)($r['account_type'] ?? ''));
if ($type === 'asset' || $type === 'expense') {
$r['net_movement'] = $td - $tc;
} elseif ($type === 'liability' || $type === 'equity' || $type === 'revenue' || $type === 'income') {
$r['net_movement'] = $tc - $td;
} else {
$r['net_movement'] = 0.0;
}
}
unset($r);
return $rows;
} catch (PDOException $e) {
logError($pdo, 'Calculate Account Movements For Date Range Error: ' . $e->getMessage());
return [];
}
}
function generateIncomeStatement($pdo, string $startDate, string $endDate): array
{
try {
$stmt = $pdo->prepare("
SELECT
a.account_type,
a.code,
a.name,
a.parent,
COALESCE(SUM(
CASE
WHEN LOWER(a.account_type) IN ('revenue', 'income') THEN
CASE
WHEN t.credit_account = a.code THEN t.amount
WHEN t.debit_account = a.code THEN -t.amount
ELSE 0
END
WHEN LOWER(a.account_type) = 'expense' THEN
CASE
WHEN t.debit_account = a.code THEN t.amount
WHEN t.credit_account = a.code THEN -t.amount
ELSE 0
END
ELSE 0
END
), 0) as total_amount
FROM accounts a
LEFT JOIN transactions t ON (t.debit_account = a.code OR t.credit_account = a.code)
AND t.transaction_date BETWEEN ? AND ?
AND t.is_deleted = 0
AND t.journal_entry_id NOT IN (SELECT id FROM journal_entries WHERE (is_closing = 1 OR is_opening = 1) AND is_deleted = 0)
WHERE LOWER(a.account_type) IN ('income','revenue','expense')
GROUP BY a.code, a.account_type, a.name, a.parent
ORDER BY
CASE
WHEN LOWER(a.account_type) IN ('revenue','income') THEN 1
WHEN LOWER(a.account_type) = 'expense' THEN 2
ELSE 3
END,
a.code
");
$stmt->execute([$startDate, $endDate]);
return $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
logError($pdo, 'Generate Income Statement Error: ' . $e->getMessage());
return [];
}
}
function generateIncomeStatementReport($pdo, string $startDate, string $endDate): array
{
return generateIncomeStatement($pdo, $startDate, $endDate);
}
function generateBalanceSheet($pdo, string $asOfDate): array
{
try {
$stmt = $pdo->prepare("
SELECT
a.account_type,
a.code,
a.name,
a.parent,
COALESCE(debits.total_debit, 0) as total_debit,
COALESCE(credits.total_credit, 0) as total_credit,
CASE
WHEN LOWER(a.account_type) IN ('asset', 'expense') THEN
COALESCE(debits.total_debit, 0) - COALESCE(credits.total_credit, 0)
WHEN LOWER(a.account_type) IN ('liability', 'equity', 'revenue', 'income') THEN
COALESCE(credits.total_credit, 0) - COALESCE(debits.total_debit, 0)
ELSE 0
END as total_amount
FROM accounts a
LEFT JOIN (
SELECT debit_account AS account_code, SUM(amount) as total_debit
FROM transactions
WHERE transaction_date <= ? AND is_deleted = 0
AND journal_entry_id NOT IN (SELECT id FROM journal_entries WHERE is_opening = 1 AND is_deleted = 0)
GROUP BY debit_account
) debits ON a.code = debits.account_code
LEFT JOIN (
SELECT credit_account AS account_code, SUM(amount) as total_credit
FROM transactions
WHERE transaction_date <= ? AND is_deleted = 0
AND journal_entry_id NOT IN (SELECT id FROM journal_entries WHERE is_opening = 1 AND is_deleted = 0)
GROUP BY credit_account
) credits ON a.code = credits.account_code
WHERE LOWER(a.account_type) IN ('asset', 'liability', 'equity')
ORDER BY
CASE
WHEN LOWER(a.account_type) = 'asset' THEN 1
WHEN LOWER(a.account_type) = 'liability' THEN 2
WHEN LOWER(a.account_type) = 'equity' THEN 3
ELSE 4
END,
a.code ASC
");
$stmt->execute([$asOfDate, $asOfDate]);
return $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
logError($pdo, 'Generate Balance Sheet Error: ' . $e->getMessage());
return [];
}
}
function generateCashFlowStatement($pdo, string $startDate, string $endDate): array
{
try {
$stmt = $pdo->prepare("
SELECT t.transaction_date, t.debit_account, t.credit_account, t.amount, t.description, t.journal_entry_id
FROM transactions t
WHERE t.transaction_date BETWEEN ? AND ?
AND t.is_deleted = 0
AND t.journal_entry_id NOT IN (SELECT id FROM journal_entries WHERE (is_closing = 1 OR is_opening = 1) AND is_deleted = 0)
ORDER BY t.transaction_date ASC
");
$stmt->execute([$startDate, $endDate]);
return $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
logError($pdo, 'Generate Cash Flow Statement Error: ' . $e->getMessage());
return [];
}
}
function generateCashFlowStatementReport($pdo, string $startDate, string $endDate): array
{
try {
$stmt = $pdo->prepare("
SELECT t.transaction_date, t.debit_account, t.credit_account, t.amount, t.description
FROM transactions t
WHERE t.transaction_date BETWEEN ? AND ?
AND t.is_deleted = 0
AND t.journal_entry_id NOT IN (SELECT id FROM journal_entries WHERE (is_closing = 1 OR is_opening = 1) AND is_deleted = 0)
ORDER BY t.transaction_date ASC
");
$stmt->execute([$startDate, $endDate]);
return $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
logError($pdo, 'Generate Cash Flow Statement Report Error: ' . $e->getMessage());
return [];
}
}
function generateVATReport($pdo, ?int $vatPeriodId = null, ?string $startDate = null, ?string $endDate = null): array
{
try {
$vatAccounts = [VAT_PAYABLE_ACC_CODE, VAT_RECEIVABLE_ACC_CODE];
if ($vatPeriodId !== null) {
$vatPeriod = getVATPeriod($pdo, $vatPeriodId);
if (empty($vatPeriod)) {
return [];
}
$periodStart = $vatPeriod['start_date'];
$periodEnd = $vatPeriod['end_date'];
} elseif (!empty($startDate) && !empty($endDate)) {
$periodStart = $startDate;
$periodEnd = $endDate;
} else {
return [];
}
$placeholders = implode(',', array_fill(0, count($vatAccounts), '?'));
$params = array_merge([$periodStart, $periodEnd], $vatAccounts);
$stmt = $pdo->prepare("
SELECT
a.code as account_code,
a.name as account_name,
a.account_type,
SUM(CASE WHEN t.debit_account = a.code THEN t.amount ELSE 0 END) as total_debit,
SUM(CASE WHEN t.credit_account = a.code THEN t.amount ELSE 0 END) as total_credit,
CASE
WHEN LOWER(a.account_type) = 'liability'
OR LOWER(a.account_type) = 'equity'
OR LOWER(a.account_type) = 'revenue' THEN
(SUM(CASE WHEN t.credit_account = a.code THEN t.amount ELSE 0 END)
- SUM(CASE WHEN t.debit_account = a.code THEN t.amount ELSE 0 END))
ELSE
(SUM(CASE WHEN t.debit_account = a.code THEN t.amount ELSE 0 END)
- SUM(CASE WHEN t.credit_account = a.code THEN t.amount ELSE 0 END))
END as net_change
FROM accounts a
LEFT JOIN transactions t ON (t.debit_account = a.code OR t.credit_account = a.code)
AND t.transaction_date BETWEEN ? AND ?
AND COALESCE(t.meta, '') NOT LIKE '%\"vat_period_id\":%'
AND t.is_deleted = 0
WHERE a.code IN ($placeholders)
GROUP BY a.code, a.name, a.account_type
ORDER BY a.code
");
$stmt->execute($params);
 return $stmt->fetchAll(PDO::FETCH_ASSOC);
 } catch (PDOException $e) {
 logError($pdo, 'Generate VAT Report Error: ' . $e->getMessage());
 return [];
 }
 }

function getMonthlyIncomeExpenseSeries($pdo, int $numMonths = 12): array
{
    $numMonths = max(1, min(36, $numMonths));
    $start = (new DateTime('-' . ($numMonths - 1) . ' months'))->format('Y-m-01');
    try {
        $stmt = $pdo->prepare("
        SELECT
            strftime('%Y-%m', t.transaction_date) AS ym,
            COALESCE(SUM(CASE
                WHEN LOWER(a.account_type) IN ('revenue','income') THEN
                    CASE WHEN t.credit_account = a.code THEN t.amount
                         WHEN t.debit_account  = a.code THEN -t.amount ELSE 0 END
                ELSE 0 END), 0) AS income,
            COALESCE(SUM(CASE
                WHEN LOWER(a.account_type) = 'expense' THEN
                    CASE WHEN t.debit_account  = a.code THEN t.amount
                         WHEN t.credit_account = a.code THEN -t.amount ELSE 0 END
                ELSE 0 END), 0) AS expense
        FROM transactions t
        JOIN accounts a ON (a.code = t.debit_account OR a.code = t.credit_account)
        WHERE t.is_deleted = 0
          AND t.transaction_date >= ?
          AND t.journal_entry_id NOT IN (
              SELECT id FROM journal_entries WHERE (is_closing = 1 OR is_opening = 1) AND is_deleted = 0
          )
        GROUP BY ym
        ");
        $stmt->execute([$start]);
        $byMonth = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byMonth[$row['ym']] = ['income' => (float)$row['income'], 'expense' => (float)$row['expense']];
        }
    } catch (PDOException $e) {
        logError($pdo, 'Monthly Income/Expense Series Error: ' . $e->getMessage());
        $byMonth = [];
    }
    $series = [];
    $cursor = new DateTime('-' . ($numMonths - 1) . ' months');
    for ($i = 0; $i < $numMonths; $i++) {
        $ym = $cursor->format('Y-m');
        $series[] = [
            'ym'      => $ym,
            'label'   => $cursor->format('M y'),
            'income'  => $byMonth[$ym]['income']  ?? 0.0,
            'expense' => $byMonth[$ym]['expense'] ?? 0.0,
        ];
        $cursor->modify('+1 month');
    }
    return $series;
}
