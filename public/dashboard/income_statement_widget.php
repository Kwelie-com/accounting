<?php
/**
 * Widget Name: Income vs. Expense
 * Description: A doughnut split of income vs. expenses for the current year.
 * Required Role: income_statement
 */

if (!defined('CORE_PATH')) {
    require_once(__DIR__ . '/../components/auth.php');
}
require_once(CORE_PATH . 'financial_reports.php');

$startDate = date('Y-01-01');
$endDate   = date('Y-m-d');

$totalIncome  = 0.0;
$totalExpense = 0.0;
foreach (generateIncomeStatement($pdo, $startDate, $endDate) as $row) {
    $t = strtolower($row['account_type']);
    if ($t === 'revenue' || $t === 'income') $totalIncome += (float)$row['total_amount'];
    elseif ($t === 'expense') $totalExpense += (float)$row['total_amount'];
}

$hasData = ($totalIncome > 0 || $totalExpense > 0);
$pieIncome  = $hasData ? round($totalIncome, 2) : 0.5;
$pieExpense = $hasData ? round($totalExpense, 2) : 0.5;

$chart = [
    'type' => 'doughnut',
    'labels' => ['Income', 'Expenses'],
    'datasets' => [
        ['label' => 'Income vs. Expenses', 'data' => [$pieIncome, $pieExpense]],
    ],
    'sliceColors' => ['income', 'expense'],
    'options' => ['legend' => true, 'legendPosition' => 'right', 'cutout' => '62%'],
];
?>
<div class="w-chart-box">
    <canvas data-chart='<?php echo htmlspecialchars(json_encode($chart), ENT_QUOTES); ?>'></canvas>
</div>
<div class="w-total-row">
    <span>Income <span class="amt income"><?php echo number_format($totalIncome, 2); ?></span></span>
    <span>Expenses <span class="amt expense"><?php echo number_format($totalExpense, 2); ?></span></span>
</div>
<?php if (!$hasData): ?>
    <div class="w-empty" style="padding-top:8px;">No transactions found for this year.</div>
<?php endif; ?>