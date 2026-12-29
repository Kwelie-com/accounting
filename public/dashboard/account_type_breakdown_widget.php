<?php
/**
 * Widget Name: Balance by Account Type
 * Description: Total balance grouped by account type (assets, liabilities, equity, income, expense).
 * Required Role: accounts
 */

if (!defined('CORE_PATH')) {
    require_once(__DIR__ . '/../components/auth.php');
}
require_once(CORE_PATH . 'accounts.php');

$byType = [];
try {
    $openingExclude = "AND t.journal_entry_id NOT IN (SELECT id FROM journal_entries WHERE is_opening = 1 AND is_deleted = 0)";
    $stmt = $pdo->prepare(
        "WITH account_net AS (
             SELECT a.code, a.account_type,
                    COALESCE((SELECT SUM(t.amount) FROM transactions t
                              WHERE t.is_deleted = 0 AND t.debit_account = a.code $openingExclude), 0)
                  - COALESCE((SELECT SUM(t.amount) FROM transactions t
                              WHERE t.is_deleted = 0 AND t.credit_account = a.code $openingExclude), 0) AS net
             FROM accounts a
         )
         SELECT account_type,
                SUM(CASE WHEN LOWER(account_type) IN ('asset','expense') THEN net ELSE -net END) AS total
         FROM account_net
         GROUP BY account_type"
    );
    $stmt->execute();
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $byType[strtolower($row['account_type'])] = (float)$row['total'];
    }
} catch (Exception $e) {
    $byType = [];
}

$atbOrder = ['asset' => 'Assets', 'liability' => 'Liabilities', 'equity' => 'Equity', 'income' => 'Income', 'expense' => 'Expenses'];
$atbPalette = ['#2563eb', '#dc2626', '#059669', '#d97706', '#7c3aed'];

$atbLabels = [];
$atbValues = [];
foreach ($atbOrder as $atbKey => $atbLabel) {
    if (isset($byType[$atbKey]) && $byType[$atbKey] != 0.0) {
        $atbLabels[] = $atbLabel;
        $atbValues[] = round($byType[$atbKey], 2);
    }
}
?>
<?php if (empty($atbValues)): ?>
    <div class="w-empty">No balances to break down yet.</div>
<?php else: ?>
    <canvas id="chart_account_type_breakdown" data-chart='{"type":"doughnut","data":{"labels":<?php echo json_encode($atbLabels); ?>,"datasets":[{"data":<?php echo json_encode($atbValues); ?>,"backgroundColor":<?php echo json_encode(array_slice($atbPalette, 0, count($atbValues))); ?>,"borderWidth":2,"borderColor":"#ffffff"}]},"options":{"cutout":"62%","plugins":{"legend":{"position":"bottom","labels":{"boxWidth":12,"padding":10}},"tooltip":{"callbacks":{"label":function(c){return " "+c.label+": "+c.parsed.toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});}}}}}}'></canvas>
<?php endif; ?>