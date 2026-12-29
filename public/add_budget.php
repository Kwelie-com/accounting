<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'budgets.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'financial_periods.php');

$isHtmx = is_htmx_request();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('manage_budgets.php');
    if (!checkRole(['budgets_add'])) {
        $errors[] = 'Access denied. You do not have permission to add budgets.';
    } else {
        $accountCode = trim($_POST['account_code'] ?? '');
        $periodId = (int)($_POST['period_id'] ?? 0);
        $amount = trim($_POST['amount'] ?? '');

        if (empty($accountCode)) {
            $errors[] = 'Account is required.';
        }
        if ($periodId <= 0) {
            $errors[] = 'Financial period is required.';
        }
        if ($amount === '' || !is_numeric($amount)) {
            $errors[] = 'Budget amount must be a numeric value.';
        }

        if (empty($errors)) {
            $result = createBudget($pdo, $accountCode, $periodId, $amount, (int)($_SESSION['user_id'] ?? 0));
            if ($result) {
                if ($isHtmx) {
                    $_SESSION['highlight_id'] = $result;
                    header('HX-Trigger: ' . json_encode([
                        'refreshBudgets' => '1',
                        'closeModal'        => 'Budget added.',
                    ]));
                    header('Content-Type: text/html; charset=utf-8');
                    echo '<div class="success"><p>' . htmlspecialchars("Budget added successfully (ID: $result).") . '</p></div>';
                    exit;
                }
                $_SESSION['success_message'] = "Budget added successfully (ID: $result).";
                header('Location: manage_budgets.php?highlight_id=' . urlencode($result));
                exit;
            } else {
                $errors[] = $_SESSION['budget_error'] ?? 'Failed to create budget. Please try again.';
                unset($_SESSION['budget_error']);
            }
        }
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');
$accountCodeValue = isset($_POST['account_code']) ? $_POST['account_code'] : '';
$periodIdValue = isset($_POST['period_id']) ? $_POST['period_id'] : '';
$amountValue = isset($_POST['amount']) ? $_POST['amount'] : '';

if (!checkRole(['budgets_add'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to add budgets.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Add Budget</h1>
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

$accounts = listAccounts($pdo);
usort($accounts, function ($a, $b) { return strcmp($a['code'], $b['code']); });
$accountOptions = [];
foreach ($accounts as $a) {
    $accountOptions[$a['code']] = $a['name'] . ' (' . $a['code'] . ')';
}
$periods = listFinancialPeriods($pdo, ['is_closed' => 0]);
$periodOptions = [];
foreach ($periods as $p) {
    $periodOptions[(string)$p['id']] = $p['name'] . ' (' . $p['start_date'] . ' - ' . $p['end_date'] . ')';
}
?>
<?php if (!$isHtmx): ?>
<h1>Add Budget</h1>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?>
    <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!$isHtmx && isset($_SESSION['success_message'])): ?>
<div class="success">
    <p><?php echo htmlspecialchars($_SESSION['success_message']); ?></p>
</div>
<?php unset($_SESSION['success_message']); ?>
<?php endif; ?>

<div class="form-container">
    <form action="add_budget.php" method="POST" <?php echo $isHtmx ? 'hx-post="add_budget.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <?php
        renderSelect('account_code', 'Account', $accountOptions, $accountCodeValue, true);
        renderSelect('period_id', 'Financial Period', $periodOptions, $periodIdValue, true);
        renderInput('number', 'amount', 'Budget Amount', $amountValue, true, ['step' => '0.01', 'min' => '0']);
        ?>
        <div class="button-group">
            <button type="submit">Add Budget</button>
            <?php if (!$isHtmx): ?>
            <a href="manage_budgets.php" class="button">Back to Manage Budgets</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if (!$isHtmx): ?>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>