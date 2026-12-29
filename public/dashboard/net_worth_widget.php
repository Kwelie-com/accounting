<?php
/**
 * Widget Name: Net Worth Trend
 * Description: Net worth (assets minus liabilities) over the last 6 months.
 * Required Role: balance_sheet
 */

if (!defined('CORE_PATH')) {
    require_once(__DIR__ . '/../components/auth.php');
}
require_once(CORE_PATH . 'financial_reports.php');

$labels = [];
$netWorthData = [];
$assetData = [];
$liabilityData = [];

for ($i = 5; $i >= 0; $i--) {
    $date = new DateTime("first day of -$i months");
    $asOfDate = $date->format('Y-m-t');
    $labels[] = $date->format('M Y');

    $totalAssets = 0.0;
    $totalLiabilities = 0.0;
    foreach (generateBalanceSheet($pdo, $asOfDate) as $account) {
        $t = strtolower($account['account_type']);
        if ($t === 'asset') $totalAssets += (float)$account['total_amount'];
        elseif ($t === 'liability') $totalLiabilities += (float)$account['total_amount'];
    }
    $assetData[] = round($totalAssets, 2);
    $liabilityData[] = round($totalLiabilities, 2);
    $netWorthData[] = round($totalAssets - $totalLiabilities, 2);
}

$chart = [
    'type' => 'line',
    'labels' => $labels,
    'datasets' => [
        ['label' => 'Net Worth',   'data' => $netWorthData,  'color' => 'primary'],
        ['label' => 'Assets',      'data' => $assetData,     'color' => 'income',  'hidden' => true],
        ['label' => 'Liabilities', 'data' => $liabilityData, 'color' => 'expense', 'hidden' => true],
    ],
    'options' => ['fill' => true, 'legend' => true],
];
?>
<div class="w-chart-box tall">
    <canvas data-chart='<?php echo htmlspecialchars(json_encode($chart), ENT_QUOTES); ?>'></canvas>
</div>
<div class="w-total-row">
    <span>Assets <span class="amt income"><?php echo number_format(end($assetData), 2); ?></span></span>
    <span>Liabilities <span class="amt expense"><?php echo number_format(end($liabilityData), 2); ?></span></span>
    <span>Net Worth <span class="amt <?php echo end($netWorthData) >= 0 ? 'income' : 'expense'; ?>"><?php echo number_format(end($netWorthData), 2); ?></span></span>
</div>