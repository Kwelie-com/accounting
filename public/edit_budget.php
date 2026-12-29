<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'budgets.php');

$isHtmx = is_htmx_request();
$errors = [];

if (!isset($_GET['id']) || empty(trim($_GET['id']))) {
    if ($isHtmx) {
        echo '<div class="alert"><p>Invalid budget ID.</p></div>';
        exit;
    }
    $_SESSION['error_message'] = "Invalid budget ID.";
    header('Location: manage_budgets.php');
    exit;
}
$budgetId = (int)trim($_GET['id']);
$budget = getBudget($pdo, $budgetId);
if (!$budget) {
    if ($isHtmx) {
        echo '<div class="alert"><p>Budget not found.</p></div>';
        exit;
    }
    $_SESSION['error_message'] = "Budget not found.";
    header('Location: manage_budgets.php');
    exit;
}

$currentAccountCode  = $budget['account_code'];
$currentPeriodId     = $budget['period_id'];
$currentAmount       = $budget['amount'];
$currentAccountName  = $budget['account_name'] ?? $currentAccountCode;
$currentPeriodName   = $budget['period_name'] ?? ('Period #' . $currentPeriodId);
$currentPeriodRange  = '';
if (!empty($budget['start_date']) && !empty($budget['end_date'])) {
    $currentPeriodRange = $budget['start_date'] . ' - ' . $budget['end_date'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('manage_budgets.php');
    if (!checkRole(['budgets_edit'])) {
        $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to edit budgets.';
    } else {
        $amount = trim($_POST['amount'] ?? '');

        if ($amount === '' || !is_numeric($amount)) {
            $errors[] = 'Budget amount must be a numeric value.';
        }

        if (empty($errors)) {
            $accountCode = trim($_POST['account_code'] ?? '');
            $periodId = (int)($_POST['period_id'] ?? 0);
            $ok = updateBudget($pdo, $budgetId, $accountCode, $periodId, $amount, (int)($_SESSION['user_id'] ?? 0));
            if ($ok) {
                if ($isHtmx) {
                    $_SESSION['highlight_id'] = $budgetId;
                    header('HX-Trigger: ' . json_encode([
                        'refreshBudgets' => '1',
                        'closeModal'        => 'Budget updated.',
                    ]));
                    header('Content-Type: text/html; charset=utf-8');
                    echo '<div class="success"><p>Budget updated successfully.</p></div>';
                    exit;
                }
                $_SESSION['success_message'] = "Budget updated successfully.";
                header('Location: manage_budgets.php?highlight_id=' . urlencode($budgetId));
                exit;
            } else {
                $errors[] = $_SESSION['budget_error'] ?? 'Failed to update budget. Please try again.';
                unset($_SESSION['budget_error']);
            }
        }
        $currentAmount = $amount;
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');

if (!checkRole(['budgets_edit'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to edit budgets.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Edit Budget</h1>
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
?>
<?php if (!$isHtmx): ?>
<h1>Edit Budget</h1>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?>
    <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="form-container">
    <form action="edit_budget.php?id=<?php echo urlencode($budgetId); ?>" method="POST" <?php echo $isHtmx ? 'hx-post="edit_budget.php?id=' . urlencode($budgetId) . '" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <?php
        echo '<label>Account</label>';
        echo '<select disabled><option selected>' . htmlspecialchars($currentAccountName . ' (' . $currentAccountCode . ')') . '</option></select>';
        echo '<input type="hidden" name="account_code" value="' . htmlspecialchars($currentAccountCode) . '">';
        echo '<label>Financial Period</label>';
        $periodDisplay = $currentPeriodName . ($currentPeriodRange !== '' ? ' (' . $currentPeriodRange . ')' : '');
        echo '<select disabled><option selected>' . htmlspecialchars($periodDisplay) . '</option></select>';
        echo '<input type="hidden" name="period_id" value="' . htmlspecialchars((string)$currentPeriodId) . '">';
        renderInput('number', 'amount', 'Budget Amount', number_format((float)$currentAmount, 2, '.', ''), true, ['step' => '0.01', 'min' => '0']);
        ?>
        <div class="button-group">
            <button type="submit">Save Changes</button>
            <?php if (!$isHtmx): ?>
            <a href="manage_budgets.php" class="button">Back to Manage Budgets</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if (!$isHtmx): ?>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>