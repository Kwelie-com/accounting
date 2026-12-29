<?php
/**
 * Widget Name: Financial Period Status
 * Description: Displays the current open financial and VAT periods with period progress.
 * Required Role: financial_period
 */

if (!defined('CORE_PATH')) {
    require_once(__DIR__ . '/../components/auth.php');
}
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'vat_periods.php');

$currentFinancialPeriod = function_exists('getCurrentFinancialPeriod') ? getCurrentFinancialPeriod($pdo) : null;
$currentVATPeriod       = function_exists('getCurrentVATPeriod') ? getCurrentVATPeriod($pdo) : null;

function dashPeriodProgress(?array $period): int {
    if (!$period || empty($period['start_date']) || empty($period['end_date'])) return 0;
    $start = strtotime($period['start_date']);
    $end   = strtotime($period['end_date']);
    if (!$start || !$end || $end <= $start) return 0;
    $now = time();
    if ($now <= $start) return 0;
    if ($now >= $end) return 100;
    return (int)round(($now - $start) / ($end - $start) * 100);
}
?>
<div class="w-period-row">
    <div>
        <div class="w-period-name <?php echo ($currentFinancialPeriod && !empty($currentFinancialPeriod['name'])) ? 'open' : 'closed'; ?>">
            <?php echo ($currentFinancialPeriod && !empty($currentFinancialPeriod['name'])) ? htmlspecialchars($currentFinancialPeriod['name']) : 'None Open'; ?>
        </div>
        <?php if ($currentFinancialPeriod && !empty($currentFinancialPeriod['name'])): ?>
            <div class="w-period-dates"><?php echo htmlspecialchars($currentFinancialPeriod['start_date']); ?> &rarr; <?php echo htmlspecialchars($currentFinancialPeriod['end_date']); ?></div>
            <div class="w-progress"><span style="width: <?php echo dashPeriodProgress($currentFinancialPeriod); ?>%"></span></div>
        <?php else: ?>
            <div class="w-period-dates">No transactions can be posted</div>
        <?php endif; ?>
    </div>
</div>
<div class="w-period-row">
    <div>
        <div class="w-period-name <?php echo ($currentVATPeriod && !empty($currentVATPeriod['name'])) ? 'open' : 'closed'; ?>">
            <?php echo ($currentVATPeriod && !empty($currentVATPeriod['name'])) ? htmlspecialchars($currentVATPeriod['name']) : 'None Open'; ?>
        </div>
        <?php if ($currentVATPeriod && !empty($currentVATPeriod['name'])): ?>
            <div class="w-period-dates"><?php echo htmlspecialchars($currentVATPeriod['start_date']); ?> &rarr; <?php echo htmlspecialchars($currentVATPeriod['end_date']); ?></div>
        <?php else: ?>
            <div class="w-period-dates">No VAT transactions can be posted</div>
        <?php endif; ?>
    </div>
</div>
<div class="dash-widget-footer">
    <a href="financial_periods.php" class="button button-sm">Manage Periods</a>
</div>