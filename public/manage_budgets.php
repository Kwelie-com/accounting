<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'budgets.php');

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['success_message'], $_SESSION['error_message'], $_SESSION['budget_error']);
}
if (!$isHtmx && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_budget'])) {
    csrf_require('manage_budgets.php');
    if (checkRole(['budgets']) && hasRole('budgets_delete')) {
        $delId = (int)($_POST['budget_id'] ?? 0);
        if ($delId > 0) {
            $ok = deleteBudget($pdo, $delId, (int)($_SESSION['user_id'] ?? 0));
            $_SESSION['success_message'] = $ok ? "Budget deleted." : ($_SESSION['budget_error'] ?? "Failed to delete budget.");
            unset($_SESSION['budget_error']);
        }
    }
    header('Location: manage_budgets.php');
    exit;
}

if (!$isHtmx) {
    require_once('components/header.php');
}

$errors = [];

if (!checkRole(['budgets'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Manage Budgets</h1>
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

$highlightId = isset($_GET['highlight_id']) ? $_GET['highlight_id'] : null;
if ($highlightId === null && !empty($_SESSION['highlight_id'])) {
    $highlightId = $_SESSION['highlight_id'];
    unset($_SESSION['highlight_id']);
}

$budgets = listBudgets($pdo);
?>
<?php if (!$isHtmx): ?>
<h1>Manage Budgets</h1>
<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
        <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<div class="button-container">
    <?php if (hasRole('budgets_add')): ?>
    <button type="button" class="button" onclick="openModal()" hx-get="add_budget.php" hx-target="#modal-host" hx-swap="innerHTML">Add New Budget</button>
    <?php endif; ?>
</div>

<div id="app-modal" class="app-modal">
    <div class="app-modal-content">
        <button type="button" class="app-modal-close" aria-label="Close">&times;</button>
        <div id="modal-host"></div>
    </div>
</div>
<?php
if (isset($_SESSION['success_message'])):
?>
    <div class="modal success">
        <span class="close-modal">&times;</span>
        <p><?php echo htmlspecialchars($_SESSION['success_message']); ?></p>
    </div>
<?php
unset($_SESSION['success_message']);
endif;

if (isset($_SESSION['error_message'])):
?>
    <div class="modal error">
        <span class="close-modal">&times;</span>
        <p><?php echo htmlspecialchars($_SESSION['error_message']); ?></p>
    </div>
<?php
unset($_SESSION['error_message']);
endif;
endif;
?>
<div id="budgets-table-fragment" hx-get="manage_budgets.php" hx-trigger="refresh" hx-target="this" hx-swap="innerHTML" hx-select="#budgets-table-fragment">
<?php
if (!empty($budgets)) {
    echo '<div class="table-scroll">';
    echo '<table>';
    echo '<thead><tr><th>Account</th><th>Period</th><th>Amount</th><th>Actions</th></tr></thead>';
    echo '<tbody>';
    foreach ($budgets as $b) {
        $rowId = 'budget-row-' . htmlspecialchars((string)$b['id']);
        $extraClass = ($highlightId !== null && (string)$b['id'] === (string)$highlightId) ? 'highlighted-row' : '';
        echo '<tr id="' . $rowId . '"' . ($extraClass ? ' class="' . $extraClass . '"' : '') . '>';

        $acctLabel = ($b['account_name'] ?? $b['account_code']) . ' (' . $b['account_code'] . ')';
        echo '<td>' . htmlspecialchars($acctLabel) . '</td>';

        $periodLabel = ($b['period_name'] ?? '');
        if (!empty($b['start_date']) && !empty($b['end_date'])) {
            $periodLabel .= ' (' . htmlspecialchars($b['start_date']) . ' - ' . htmlspecialchars($b['end_date']) . ')';
        }
        echo '<td>' . htmlspecialchars($periodLabel) . '</td>';

        echo '<td>' . htmlspecialchars(number_format((float)$b['amount'], 2, '.', '')) . '</td>';

        echo '<td>';
        if (hasRole('budgets_edit')) {
            $editUrl = 'edit_budget.php?id=' . urlencode($b['id']);
            $onClick = 'onclick="openEditModal(event, \'' . htmlspecialchars($editUrl, ENT_QUOTES) . '\')"';
            echo '<a class="button edit-button" href="' . htmlspecialchars($editUrl) . '" ' . $onClick . '>Edit</a> ';
        }
        if (hasRole('budgets_delete')) {
            echo '<form method="POST" action="manage_budgets.php" style="display:inline" onsubmit="return confirm(\'Delete this budget?\');">';
            echo csrf_field();
            echo '<input type="hidden" name="budget_id" value="' . htmlspecialchars((string)$b['id']) . '">';
            echo '<button type="submit" name="delete_budget" value="1" class="button delete-button">Delete</button>';
            echo '</form>';
        }
        echo '</td>';
        echo '</tr>';
    }
    echo '</tbody>';
    echo '</table>';
    echo '</div>';
} else {
    echo '<p>No budgets found. Click "Add New Budget" to create one.</p>';
}
?>
<?php if ($isHtmx && $highlightId !== null): ?>
<script>
(function(){var r=document.getElementById('budget-row-'+<?php echo json_encode((string)$highlightId); ?>);if(r){r.scrollIntoView({behavior:'smooth',block:'center'});}})();
</script>
<?php endif; ?>
</div>
<?php if (!$isHtmx): ?>
<script>
function openEditModal(event, url) {
  if (event && event.preventDefault) { event.preventDefault(); }
  if (typeof openModal === 'function') { openModal(); }
  if (window.htmx && window.htmx.ajax) {
    window.htmx.ajax('GET', url, { target: '#modal-host', swap: 'innerHTML' });
  }
}
</script>

<style>
.highlighted-row {
  background-color: #fffa9e !important;
}
</style>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/modal.css?v=<?php echo filemtime(__DIR__ . '/css/modal.css'); ?>">
<script src="js/modal.js?v=<?php echo filemtime(__DIR__ . '/js/modal.js'); ?>" defer></script>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>