<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'financial_reports.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'hooks.php');
require_once(CORE_PATH . 'services.php');

$isHtmx = is_htmx_request();
if ($isHtmx) { unset($_SESSION['success_message'], $_SESSION['error_message']); }
if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');

$errors = [];

if (!checkRole(['cash_flow_forecast'])) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    ?>
    <?php if (!$isHtmx): ?>
    <h1>Cash Flow Forecast</h1>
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
$historical = null;
$currentBalance = null;
$projected = ['inflow' => 0.0, 'outflow' => 0.0, 'net' => 0.0];
$projectedNote = '';
$endingProjection = null;
$reportTitle = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['financial_period_id']) && !empty($_POST['financial_period_id'])) {
        $selectedPeriodId = (int)$_POST['financial_period_id'];
        $period = getFinancialPeriod($pdo, $selectedPeriodId);
        if ($period) {
            $startDate = $period['start_date'];
            $endDate = $period['end_date'];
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
    }

    if (empty($errors)) {
        $txns = generateCashFlowStatement($pdo, $startDate, $endDate);
        $inflow = 0.0;
        $outflow = 0.0;
        foreach ($txns as $t) {
            if ((string)$t['debit_account'] === (string)CASH_BANK_ACC_CODE) {
                $inflow += (float)$t['amount'];
            }
            if ((string)$t['credit_account'] === (string)CASH_BANK_ACC_CODE) {
                $outflow += (float)$t['amount'];
            }
        }
        $historical = ['inflow' => $inflow, 'outflow' => $outflow, 'net' => $inflow - $outflow];

        $currentBalance = calculateAccountBalance($pdo, CASH_BANK_ACC_CODE);

        $asOf = $endDate;
        $result = AppServices::get('hooks')->dispatch_gather('CASH_FLOW_FORECAST_DATA', [
            'pdo' => $pdo,
            'as_of' => $asOf,
            'inflows' => [],
            'outflows' => [],
        ]);
        $pInflow = 0.0;
        $pOutflow = 0.0;
        foreach (($result['inflows'] ?? []) as $item) {
            $pInflow += (float)($item['amount'] ?? 0);
        }
        foreach (($result['outflows'] ?? []) as $item) {
            $pOutflow += (float)($item['amount'] ?? 0);
        }
        $projected = ['inflow' => $pInflow, 'outflow' => $pOutflow, 'net' => $pInflow - $pOutflow];
        if (empty($result['inflows']) && empty($result['outflows'])) {
            $projectedNote = 'No open-item data available — projected figures require a module that supplies open invoices/bills (not installed).';
        }

        $endingProjection = (float)$currentBalance + (float)$projected['net'];
        $reportTitle = 'Cash Flow Forecast (' . $startDate . ' to ' . $endDate . ')';
    }
}
?>
<?php if (!$isHtmx): ?>
<h1>Cash Flow Forecast</h1>

<div class="form-container">
    <form action="cashflowforecast.php" method="POST"
          hx-post="cashflowforecast.php" hx-target="#report-output" hx-swap="innerHTML" hx-select="#report-output">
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
            <button type="submit">Generate Forecast</button>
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

<?php if ($historical !== null): ?>
    <h2><?php echo htmlspecialchars($reportTitle); ?></h2>

    <h3>Historical Cash Movement (<?php echo htmlspecialchars(CASH_BANK_ACC_CODE); ?>)</h3>
    <div class="table-scroll">
    <table>
        <thead>
            <tr><th>Inflow (cash received)</th><th>Outflow (cash paid)</th><th>Net cash movement</th></tr>
        </thead>
        <tbody>
            <tr>
                <td><?php echo number_format($historical['inflow'], 2); ?></td>
                <td><?php echo number_format($historical['outflow'], 2); ?></td>
                <td><?php echo number_format($historical['net'], 2); ?></td>
            </tr>
        </tbody>
    </table>
    </div>

    <h3>Current Cash Balance</h3>
    <div class="table-scroll">
    <table>
        <thead>
            <tr><th>Account</th><th>Current balance (cumulative)</th></tr>
        </thead>
        <tbody>
            <tr>
                <td><?php echo htmlspecialchars(CASH_BANK_ACC_CODE); ?></td>
                <td><?php echo number_format((float)$currentBalance, 2); ?></td>
            </tr>
        </tbody>
    </table>
    </div>

    <h3>Projected Cash Flow (open items)</h3>
    <?php if ($projectedNote !== ''): ?>
    <div class="alert"><p><?php echo htmlspecialchars($projectedNote); ?></p></div>
    <?php endif; ?>
    <div class="table-scroll">
    <table>
        <thead>
            <tr><th>Projected inflow</th><th>Projected outflow</th><th>Projected net</th></tr>
        </thead>
        <tbody>
            <tr>
                <td><?php echo number_format($projected['inflow'], 2); ?></td>
                <td><?php echo number_format($projected['outflow'], 2); ?></td>
                <td><?php echo number_format($projected['net'], 2); ?></td>
            </tr>
        </tbody>
    </table>
    </div>

    <h3>Ending Cash Projection</h3>
    <div class="table-scroll">
    <table>
        <thead>
            <tr><th>Current balance</th><th>Projected net</th><th>Ending cash projection</th></tr>
        </thead>
        <tbody>
            <tr class="subtotal">
                <td><?php echo number_format((float)$currentBalance, 2); ?></td>
                <td><?php echo number_format($projected['net'], 2); ?></td>
                <td><?php echo number_format((float)$endingProjection, 2); ?></td>
            </tr>
        </tbody>
    </table>
    </div>
<?php endif; ?>
</div>

<?php if (!$isHtmx): ?>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>
<?php endif; ?>