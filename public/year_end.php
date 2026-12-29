<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'financial_reports.php');
require_once(CORE_PATH . 'accounts.php');
require_once('components/header.php');
require_once('components/form_component.php');

$errors = [];
$success = '';

$preselectedPeriodId = isset($_GET['period_id']) ? (int)$_GET['period_id'] : 0;
$step = $_POST['step'] ?? ($preselectedPeriodId > 0 ? 'preview' : 'select');

if (!checkRole(['admin', 'financial_period_close'])) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to perform year-end close.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Year-End Close Wizard</h1>
    <?php if (!empty($errors)): ?>
        <div class="alert">
            <?php foreach ($errors as $error): ?>
                <p><?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php require_once('components/footer.php'); ?>
    <?php
    exit;
}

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

function traverseAccountTree(array $tree, array &$sorted, int $depth = 0): void {
    foreach ($tree as $node) {
        $node['depth'] = $depth;
        $sorted[] = $node;
        if (isset($node['children'])) {
            traverseAccountTree($node['children'], $sorted, $depth + 1);
        }
    }
}

$selectedPeriodId = (int)($_POST['period_id'] ?? ($_GET['period_id'] ?? 0));
$period = null;
$incomeStmt = [];
$m13Check = [];
$vatOk = true;
$totalRevenue = 0;
$totalExpense = 0;

if ($step === 'preview' || $step === 'confirm') {
    $period = getFinancialPeriod($pdo, $selectedPeriodId);
    if (empty($period)) {
        $errors[] = 'Selected financial period not found.';
        $step = 'select';
    } elseif ($period['is_closed'] || isFinancialPeriodClosed($pdo, $selectedPeriodId)) {
        $errors[] = 'Selected financial period is already closed.';
        $step = 'select';
    } else {
        $m13Check = isUnallocatedAccountZero($pdo, $selectedPeriodId);
        $vatOk = !hasOpenVATPeriodInRange($pdo, $period['start_date'], $period['end_date']);
        $incomeStmt = generateIncomeStatement($pdo, $period['start_date'], $period['end_date']);

        $accountTree = buildAccountTree($incomeStmt);
        $sortedAccounts = [];
        traverseAccountTree($accountTree, $sortedAccounts);

        foreach ($sortedAccounts as $acct) {
            $amount = floatval($acct['total_amount'] ?? 0);
            $type = strtolower($acct['account_type'] ?? '');
            if (in_array($type, ['revenue', 'income'])) {
                $totalRevenue += $amount;
            } elseif ($type === 'expense') {
                $totalExpense += $amount;
            }
        }
    }
}

if ($step === 'confirm' && empty($errors)) {
    if (!$m13Check['success']) {
        $errors[] = $m13Check['message'];
    }
    if (!$vatOk) {
        $errors[] = 'There are still open VAT periods overlapping this financial period.';
    }

    if (empty($errors)) {
        $closeResult = closeFinancialPeriod($pdo, $selectedPeriodId, $_SESSION['user_id']);
        if (!$closeResult['success']) {
            $errors[] = $closeResult['message'];
        } else {
            $openResult = createOpeningBalancesJournal($pdo, $selectedPeriodId, $_SESSION['user_id']);
            if ($openResult['success']) {
                $success = $closeResult['message'] . ' ' . $openResult['message'];
            } else {
                $success = $closeResult['message'];
                $errors[] = 'Opening balances creation failed: ' . $openResult['message'];
            }
        }
    }
}

$openPeriods = listFinancialPeriods($pdo, ['is_deleted' => 0]);
$openPeriods = array_filter($openPeriods, function($p) use ($pdo) {
    return empty($p['is_closed']) && empty($p['closed_at']);
});
?>
<h1>Year-End Close Wizard</h1>

<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
            <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($success): ?>
    <div class="success">
        <p><?php echo htmlspecialchars($success); ?></p>
        <a href="financial_periods.php" class="button">Back to Financial Periods</a>
        <a href="journal_entries.php" class="button">View Journal Entries</a>
    </div>
<?php endif; ?>

<?php if ($step === 'select' && !$success): ?>
    <div class="form-container">
        <form action="year_end.php" method="POST">
            <input type="hidden" name="step" value="preview">
            <label for="period_id">Select Financial Period to Close</label>
            <select id="period_id" name="period_id" required>
                <option value="">-- Select Period --</option>
                <?php foreach ($openPeriods as $p): ?>
                    <option value="<?php echo htmlspecialchars($p['id']); ?>">
                        <?php echo htmlspecialchars($p['name'] . ' (' . $p['start_date'] . ' to ' . $p['end_date'] . ')'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <div class="button-group" style="margin-top:15px;">
                <button type="submit">Start Year-End Close</button>
                <a href="financial_periods.php" class="button">Cancel</a>
            </div>
        </form>
    </div>
<?php endif; ?>

<?php if ($step === 'preview' && !$success): ?>
    <h2>Pre-Close Checks</h2>
    <div class="table-scroll">
    <table style="margin-bottom:20px;">
        <tbody>
            <tr>
                <td>M13 (Unallocated) Account Balance</td>
                <td>
                    <?php if ($m13Check['success']): ?>
                        <span style="color: var(--color-status-open); font-weight:bold;">✓ Zero</span>
                    <?php else: ?>
                        <span style="color: var(--color-status-closed); font-weight:bold;">✗ <?php echo htmlspecialchars($m13Check['message']); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td>VAT Periods</td>
                <td>
                    <?php if ($vatOk): ?>
                        <span style="color: var(--color-status-open); font-weight:bold;">✓ All relevant VAT periods are closed</span>
                    <?php else: ?>
                        <span style="color: var(--color-status-closed); font-weight:bold;">✗ Open VAT period overlaps found</span>
                    <?php endif; ?>
                </td>
            </tr>
        </tbody>
    </table>
    </div>

    <h2>Income Statement Preview</h2>
    <div class="table-scroll">
    <table>
        <thead>
            <tr>
                <th>Account Name</th>
                <th>Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $sortedAccounts = [];
            $accountTree = buildAccountTree($incomeStmt);
            traverseAccountTree($accountTree, $sortedAccounts);
            foreach ($sortedAccounts as $acct):
                $indent = str_repeat('&nbsp;&nbsp;&nbsp;', $acct['depth']);
                $amount = floatval($acct['total_amount']);
                if (abs($amount) < 0.0001) continue;
                $type = strtolower($acct['account_type']);
                $rowClass = (in_array($type, ['revenue','income'])) ? 'account-revenue' : 'account-expense';
            ?>
                <tr class="<?php echo htmlspecialchars($rowClass); ?>">
                    <td><?php echo $indent . htmlspecialchars($acct['name']); ?></td>
                    <td><?php echo number_format($amount, 2); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr class="subtotal" style="color:var(--color-status-open)">
                <td>Total Revenue</td>
                <td><?php echo number_format($totalRevenue, 2); ?></td>
            </tr>
            <tr class="subtotal" style="color:#dc3545">
                <td>Total Expenses</td>
                <td><?php echo number_format($totalExpense, 2); ?></td>
            </tr>
            <tr class="subtotal">
                <td>Net Income</td>
                <td><?php echo number_format($totalRevenue - $totalExpense, 2); ?></td>
            </tr>
        </tfoot>
    </table>
    </div>

    <div class="alert" style="margin-top:20px;">
        <p><strong>Warning:</strong> Closing a financial period is irreversible (except by reopening). This will:</p>
        <ul>
            <li>Zero out all Revenue and Expense accounts into Retained Earnings.</li>
            <li>Lock the period so no new entries can be posted.</li>
            <li>Automatically create the next financial period with opening balances.</li>
        </ul>
    </div>

    <div class="form-container">
        <form action="year_end.php" method="POST">
            <input type="hidden" name="step" value="confirm">
            <input type="hidden" name="period_id" value="<?php echo htmlspecialchars($selectedPeriodId); ?>">
            <div class="button-group">
                <?php if ($m13Check['success'] && $vatOk): ?>
                    <button type="submit" class="close-button" onclick="return confirm('Are you sure you want to close this period and create opening balances?');">Confirm Close Period</button>
                <?php else: ?>
                    <button type="button" disabled class="close-button" style="opacity:0.5; cursor:not-allowed;">Confirm Close Period</button>
                <?php endif; ?>
                <a href="year_end.php" class="button">Back</a>
            </div>
        </form>
    </div>
<?php endif; ?>

<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>
