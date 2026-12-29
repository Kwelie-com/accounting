<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'financial_reports.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'budgets.php');

$isHtmx = is_htmx_request();
if ($isHtmx) { unset($_SESSION['success_message'], $_SESSION['error_message']); }
if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');

$errors = [];

if (!checkRole(['budget_vs_actual'])) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    ?>
    <?php if (!$isHtmx): ?>
    <h1>Budget vs Actual</h1>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
        <div class="alert">
            <?php foreach ($errors as $error): ?>
            <p><?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (!$isHtmx) require_once('components/footer.php'); ?>
    <?php
    exit;
}

$financialPeriods = listFinancialPeriods($pdo);
$selectedPeriodId = '';
$startDate = '';
$endDate = '';
$rows = [];
$reportTitle = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['financial_period_id']) && !empty($_POST['financial_period_id'])) {
        $selectedPeriodId = (int)$_POST['financial_period_id'];
        $period = getFinancialPeriod($pdo, $selectedPeriodId);
        if ($period) {
            $startDate = $period['start_date'];
            $endDate = $period['end_date'];
            $budgets = listBudgets($pdo, ['period_id' => $selectedPeriodId]);
        } else {
            $errors[] = 'Selected financial period not found.';
        }
    } else {
        $startDate = trim($_POST['start_date'] ?? '');
        $endDate = trim($_POST['end_date'] ?? '');
        if (empty($startDate) || empty($endDate)) {
            $errors[] = 'Please select a financial period or provide both start and end date.';
        } elseif ($startDate > $endDate) {
            $errors[] = 'Start date cannot be after end date.';
        }
        if (empty($errors)) {
            $budgets = listBudgets($pdo);
        }
    }

    if (empty($errors)) {
        $movements = calculateAccountMovementsForDateRange($pdo, $startDate, $endDate);
        $moveByCode = [];
        foreach ($movements as $m) {
            $moveByCode[$m['code']] = $m;
        }
        foreach ($budgets as $b) {
            $code = $b['account_code'];
            $actual = isset($moveByCode[$code]) ? (float)$moveByCode[$code]['net_movement'] : 0.0;
            $budgetAmt = (float)$b['amount'];
            $variance = $actual - $budgetAmt;
            $varPct = ($budgetAmt != 0) ? ($variance / $budgetAmt * 100) : null;
            $type = strtolower((string)($b['account_type'] ?? ''));
            if ($type === 'revenue' || $type === 'income') {
                $favorable = $variance >= 0;
            } elseif ($type === 'expense' || $type === 'asset') {
                $favorable = $variance <= 0;
            } else {
                $favorable = null;
            }
            $rows[] = [
                'code' => $code,
                'name' => $b['account_name'] ?? $code,
                'account_type' => $b['account_type'] ?? '',
                'period_name' => $b['period_name'] ?? '',
                'budget' => $budgetAmt,
                'actual' => $actual,
                'variance' => $variance,
                'var_pct' => $varPct,
                'favorable' => $favorable,
            ];
        }
        $reportTitle = 'Budget vs Actual from ' . $startDate . ' to ' . $endDate;
        if (empty($rows)) {
            $errors[] = 'No budgets found for the selected period. Create budgets in Manage Budgets first.';
        }
    }
}
?>
<?php if (!$isHtmx): ?>
<h1>Budget vs Actual</h1>

<div class="form-container">
    <form action="budgetvsactual.php" method="POST"
          hx-post="budgetvsactual.php" hx-target="#report-output" hx-swap="innerHTML" hx-select="#report-output">
        <h2>Select Financial Period or Date Range</h2>
        <label for="financial_period_id">Financial Period:</label>
        <select id="financial_period_id" name="financial_period_id">
            <option value="">-- Custom Date Range --</option>
            <?php foreach ($financialPeriods as $period): ?>
                <option value="<?php echo htmlspecialchars($period['id']); ?>" <?php echo ($selectedPeriodId == $period['id']) ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($period['name'] . ' (' . $period['start_date'] . ' to ' . $period['end_date'] . ')'); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <p>Or enter a custom date range:</p>
        <label for="start_date">Start Date:</label>
        <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($startDate); ?>">

        <label for="end_date">End Date:</label>
        <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($endDate); ?>">

        <div class="button-group" style="margin-top:10px;">
            <button type="submit">Generate Report</button>
        </div>
    </form>
</div>
<?php endif; ?>

<div id="report-output">
<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
        <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!empty($rows)): ?>
    <h2><?php echo htmlspecialchars($reportTitle); ?></h2>
    <div class="table-scroll">
    <table>
        <thead>
            <tr>
                <th>Account</th>
                <th>Type</th>
                <th>Period</th>
                <th>Budget</th>
                <th>Actual</th>
                <th>Variance</th>
                <th>Variance %</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
        <?php
        $totBudget = 0; $totActual = 0; $totVariance = 0;
        foreach ($rows as $r):
            $totBudget += $r['budget'];
            $totActual += $r['actual'];
            $totVariance += $r['variance'];
            $varPctStr = ($r['var_pct'] !== null) ? number_format($r['var_pct'], 2) . '%' : '—';
            $statusStr = '—';
            $statusClass = '';
            if ($r['favorable'] === true) { $statusStr = 'Favorable'; $statusClass = 'status-favorable'; }
            elseif ($r['favorable'] === false) { $statusStr = 'Unfavorable'; $statusClass = 'status-unfavorable'; }
        ?>
            <tr>
                <td><?php echo htmlspecialchars($r['name'] . ' (' . $r['code'] . ')'); ?></td>
                <td><?php echo htmlspecialchars(ucfirst(strtolower($r['account_type']))); ?></td>
                <td><?php echo htmlspecialchars($r['period_name']); ?></td>
                <td><?php echo number_format($r['budget'], 2); ?></td>
                <td><?php echo number_format($r['actual'], 2); ?></td>
                <td><?php echo number_format($r['variance'], 2); ?></td>
                <td><?php echo htmlspecialchars($varPctStr); ?></td>
                <td class="<?php echo htmlspecialchars($statusClass); ?>"><?php echo htmlspecialchars($statusStr); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr class="subtotal">
                <td colspan="3">Total</td>
                <td><?php echo number_format($totBudget, 2); ?></td>
                <td><?php echo number_format($totActual, 2); ?></td>
                <td><?php echo number_format($totVariance, 2); ?></td>
                <td colspan="2"></td>
            </tr>
        </tfoot>
    </table>
    </div>
<?php endif; ?>
</div>

<?php if (!$isHtmx): ?>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<style>
.status-favorable { color: #1a7f37; font-weight: 600; }
.status-unfavorable { color: #b00020; font-weight: 600; }
</style>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>