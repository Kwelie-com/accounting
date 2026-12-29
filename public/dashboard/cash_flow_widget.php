<?php
/**
 * Widget Name: Cash Flow
 * Description: Monthly income vs. expenses for the last 12 months, with year totals.
 * Required Role: income_statement
 */

if (!defined('CORE_PATH')) {
    require_once(__DIR__ . '/../components/auth.php');
}
require_once(CORE_PATH . 'financial_reports.php');

$series = getMonthlyIncomeExpenseSeries($pdo, 12);
$labels  = array_column($series, 'label');
$income  = array_map(static fn($m) => round($m['income'], 2), $series);
$expense = array_map(static fn($m) => round($m['expense'], 2), $series);
$totIncome  = array_sum($income);
$totExpense = array_sum($expense);
$net = $totIncome - $totExpense;

$chart = [
    'type' => 'bar',
    'labels' => $labels,
    'datasets' => [
        ['label' => 'Income',   'data' => $income,  'color' => 'income'],
        ['label' => 'Expenses', 'data' => $expense, 'color' => 'expense'],
    ],
    'options' => ['beginAtZero' => true, 'legend' => true],
];
?>
<div class="w-chart-box tall">
    <canvas data-chart='<?php echo htmlspecialchars(json_encode($chart), ENT_QUOTES); ?>'></canvas>
</div>
<div class="w-total-row">
    <span>Income <span class="amt income"><?php echo number_format($totIncome, 2); ?></span></span>
    <span>Expenses <span class="amt expense"><?php echo number_format($totExpense, 2); ?></span></span>
    <span>Net <span class="amt <?php echo $net >= 0 ? 'income' : 'expense'; ?>"><?php echo number_format($net, 2); ?></span></span>
</div>