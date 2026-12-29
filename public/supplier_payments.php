<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');
require_once('components/header.php');
require_once('components/form_component.php');

$errors = [];
$success = '';

if (!checkRole(['supplier_payments_view'])) {
    $_SESSION['error_message'] = $_SESSION['error_message'] ?? 'Access denied to view supplier payments.';
    header('Location: index.php');
    exit;
}

function restoreSupplierPaymentsStateFromSession(): array {
    $sessionStateKey = 'supplier_payments_state';
    $effectiveState = $_SESSION[$sessionStateKey] ?? [];
    $allPossibleKeys = [
        'page_size', 'page', 'sort_by', 'sort_order',
        'payment_number', 'supplier_account_code', 'date_from', 'date_to'
    ];
    foreach ($allPossibleKeys as $key) {
        if (isset($_GET[$key])) {
            $getValue = trim((string)$_GET[$key]);
            if ($getValue !== '') {
                $effectiveState[$key] = $getValue;
            } else {
                unset($effectiveState[$key]);
            }
        }
    }
    $_SESSION[$sessionStateKey] = $effectiveState;
    return $effectiveState;
}

if (isset($_GET['reset_filters']) && $_GET['reset_filters'] === '1') {
    unset($_SESSION['supplier_payments_state']);
    header('Location: supplier_payments.php');
    exit;
}

$state = restoreSupplierPaymentsStateFromSession();
$allowedPageSizes = [5, 10, 20, 50, 100];
$pageSize = isset($state['page_size']) && in_array((int)$state['page_size'], $allowedPageSizes) ? (int)$state['page_size'] : 20;
$page = isset($state['page']) && is_numeric($state['page']) && $state['page'] > 0 ? (int)$state['page'] : 1;
$sortBy = $state['sort_by'] ?? 'payment_date';
$sortOrder = (isset($state['sort_order']) && strtoupper($state['sort_order']) === 'ASC') ? 'ASC' : 'DESC';
$allowedSortColumns = ['payment_number', 'supplier_name', 'payment_date', 'amount'];
if (!in_array($sortBy, $allowedSortColumns)) {
    $sortBy = 'payment_date';
}

$filters = ['sort_by' => $sortBy, 'sort_order' => $sortOrder];
$appliedFilters = [];

if (!empty($state['payment_number'])) {
    $filters['payment_number'] = $state['payment_number'];
    $appliedFilters[] = 'Payment No: ' . htmlspecialchars($state['payment_number']);
}
if (!empty($state['supplier_account_code'])) {
    $filters['supplier_account_code'] = $state['supplier_account_code'];
    $appliedFilters[] = 'Supplier Code: ' . htmlspecialchars($state['supplier_account_code']);
}
if (!empty($state['date_from'])) {
    $filters['date_from'] = $state['date_from'];
    $appliedFilters[] = 'Date From: ' . htmlspecialchars($state['date_from']);
}
if (!empty($state['date_to'])) {
    $filters['date_to'] = $state['date_to'];
    $appliedFilters[] = 'Date To: ' . htmlspecialchars($state['date_to']);
}

$paymentsData = listSupplierPayments($pdo, $filters, $page, $pageSize);
$payments = $paymentsData['data'];
$totalRecords = $paymentsData['total_records'];
$totalPages = $paymentsData['total_pages'];

if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message_invoice'])) {
    $errors[] = $_SESSION['error_message_invoice'];
    unset($_SESSION['error_message_invoice']);
}
?>
<h1>Supplier Payments</h1>
<?php if (!empty($errors)): ?>
<div id="message-container" class="alert sticky-message">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($success): ?>
<div id="message-container" class="success sticky-message">
    <p><?php echo htmlspecialchars($success); ?></p>
</div>
<?php endif; ?>
<div class="button-container">
    <a href="supplier_invoices.php" class="button button-left">Back to Supplier Invoices</a>
    <button type="button" class="button button-right" id="toggle-filters-button-payments">Toggle Filters</button>
</div>
<form class="filter-form" method="GET" action="supplier_payments.php" id="filter-form-payments" style="display:none;">
</form>
<div class="applied-filters">
    <?php echo !empty($appliedFilters) ? 'Applied Filters: ' . implode(', ', $appliedFilters) : 'No filters applied.'; ?>
</div>
<div class="table-scroll">
<table>
    <thead>
        <tr>
            <th>Payment Number</th>
            <th>Supplier</th>
            <th>Invoice</th>
            <th>Date</th>
            <th>Amount</th>
            <th>Paid From</th>
            <th>Notes</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($payments)): ?>
        <?php foreach ($payments as $payment): ?>
        <tr id="payment-row-<?php echo $payment['id']; ?>">
            <td><?php echo htmlspecialchars($payment['payment_number']); ?></td>
            <td><?php echo htmlspecialchars(($payment['supplier_name'] ?? '—') . ' (' . ($payment['supplier_account_code'] ?? '') . ')'); ?></td>
            <td><?php echo htmlspecialchars($payment['bill_number'] ?? '—'); ?></td>
            <td><?php echo htmlspecialchars($payment['payment_date']); ?></td>
            <td style="text-align: right;"><?php echo number_format(floatval($payment['amount']), 2); ?></td>
            <td><?php echo htmlspecialchars(($payment['payment_account_code'] ?? '') . (($payment['payment_account_name'] ?? '') ? ' - ' . $payment['payment_account_name'] : '')); ?></td>
            <td><?php echo htmlspecialchars($payment['notes'] ?? '—'); ?></td>
        </tr>
        <?php endforeach; ?>
        <?php else: ?>
        <tr><td colspan="7">No supplier payments found. Payments are recorded from the Supplier Invoices page.</td></tr>
        <?php endif; ?>
    </tbody>
</table>
</div>
<div class="pagination-controls">
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const messageContainer = document.getElementById('message-container');
    if (messageContainer) {
        setTimeout(() => { messageContainer.style.display = 'none'; }, 7000);
        messageContainer.addEventListener('click', () => { messageContainer.style.display = 'none'; });
    }
    const urlParams = new URLSearchParams(window.location.search);
    const highlightId = urlParams.get('highlight_id');
    if (highlightId) {
        const targetRow = document.getElementById('payment-row-' + highlightId);
        if (targetRow) {
            targetRow.classList.add('highlighted-row');
            targetRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
});
</script>
<style>
.highlighted-row td { background-color: #fff3cd !important; }
</style>
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/model.css">
<?php require_once('components/footer.php'); ?>