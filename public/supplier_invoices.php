<?php
if (isset($_GET['action']) && $_GET['action'] === 'list_supplier_invoice_layouts') {
    header('Content-Type: application/json; charset=utf-8');
    require_once(__DIR__ . '/components/auth.php');
    $layoutsDir = __DIR__ . '/documents';

    function findSupplierInvoiceLayouts($dir) {
        $results = [];
        if (!is_dir($dir)) {
            return $results;
        }
        $files = scandir($dir);
        foreach ($files as $f) {
            if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'layout') {
                $fullPath = $dir . '/' . $f;
                $jsonData = @json_decode(file_get_contents($fullPath), true);
                if (is_array($jsonData) && isset($jsonData['type']) && $jsonData['type'] === 'supplier_invoice') {
                    $results[] = $f;
                }
            }
        }
        return $results;
    }

    $invLayouts = findSupplierInvoiceLayouts($layoutsDir);
    if (count($invLayouts) === 0) {
        echo json_encode(['success' => false, 'message' => 'No layouts found for Supplier Invoices.']);
    } else {
        echo json_encode(['success' => true, 'layouts' => $invLayouts]);
    }
    exit;
}

require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');
require_once('components/header.php');
require_once('components/form_component.php');

$errors = [];
$success = '';

if (!checkRole(['supplier_invoices_view'])) {
    $_SESSION['error_message'] = $_SESSION['error_message'] ?? 'Access denied to view supplier invoices.';
    header('Location: index.php');
    exit;
}

function restoreSupplierInvoicesStateFromSession(): array {
    $sessionStateKey = 'supplier_invoices_state';
    $effectiveState = $_SESSION[$sessionStateKey] ?? [];
    $allPossibleKeys = [
        'page_size', 'page', 'sort_by', 'sort_order',
        'bill_number', 'supplier_account_code', 'date_from', 'date_to', 'status_filter'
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
    unset($_SESSION['supplier_invoices_state']);
    header('Location: supplier_invoices.php');
    exit;
}

$state = restoreSupplierInvoicesStateFromSession();
$allowedPageSizes = [5, 10, 20, 50, 100];
$pageSize = isset($state['page_size']) && in_array((int)$state['page_size'], $allowedPageSizes) ? (int)$state['page_size'] : 20;
$page = isset($state['page']) && is_numeric($state['page']) && $state['page'] > 0 ? (int)$state['page'] : 1;
$sortBy = $state['sort_by'] ?? 'date';
$sortOrder = (isset($state['sort_order']) && strtoupper($state['sort_order']) === 'ASC') ? 'ASC' : 'DESC';
$allowedSortColumns = ['bill_number', 'supplier_name', 'date', 'grand_total', 'status'];
if (!in_array($sortBy, $allowedSortColumns)) {
    $sortBy = 'date';
}

$filters = ['sort_by' => $sortBy, 'sort_order' => $sortOrder];
$appliedFilters = [];

if (!empty($state['bill_number'])) {
    $filters['bill_number'] = $state['bill_number'];
    $appliedFilters[] = 'Bill No: ' . htmlspecialchars($state['bill_number']);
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
if (!empty($state['status_filter'])) {
    $filters['status'] = $state['status_filter'];
    $appliedFilters[] = 'Status: ' . htmlspecialchars(ucfirst($state['status_filter']));
}

$invoicesData = listSupplierInvoices($pdo, $filters, $page, $pageSize);
$invoices = $invoicesData['data'];
$totalRecords = $invoicesData['total_records'];
$totalPages = $invoicesData['total_pages'];

if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message_invoice'])) {
    $errors[] = $_SESSION['error_message_invoice'];
    unset($_SESSION['error_message_invoice']);
}

function buildSupplierInvoiceQuery($params) {
    return http_build_query($params);
}
?>
<h1>Supplier Invoices</h1>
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
    <?php if (hasRole('supplier_invoices_add')): ?>
    <a href="add_supplier_invoice.php" class="button button-left">Add Supplier Invoice</a>
    <?php endif; ?>
    <button type="button" class="button button-right" id="toggle-filters-button-invoices">Toggle Filters</button>
</div>
<form class="filter-form" method="GET" action="supplier_invoices.php" id="filter-form-invoices" style="display:none;">
</form>
<div class="applied-filters">
    <?php echo !empty($appliedFilters) ? 'Applied Filters: ' . implode(', ', $appliedFilters) : 'No filters applied.'; ?>
</div>
<div class="table-scroll">
<table>
    <thead>
        <tr>
            <th>Bill Number</th>
            <th>Supplier</th>
            <th>Their Inv Ref</th>
            <th>Date</th>
            <th>Total</th>
            <th>Status</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($invoices)): ?>
        <?php foreach ($invoices as $invoice): ?>
        <tr id="invoice-row-<?php echo $invoice['id']; ?>">
            <td><?php echo htmlspecialchars($invoice['bill_number']); ?></td>
            <td><?php echo htmlspecialchars($invoice['supplier_name'] . ' (' . $invoice['supplier_account_code'] . ')'); ?></td>
            <td><?php echo htmlspecialchars($invoice['supplier_invoice_ref'] ?? '—'); ?></td>
            <td><?php echo htmlspecialchars($invoice['date']); ?></td>
            <td style="text-align: right;"><?php echo number_format($invoice['grand_total'], 2); ?></td>
            <td><?php echo htmlspecialchars(ucfirst($invoice['status'])); ?></td>
            <td>
                <?php if ($invoice['status'] === 'debited'): ?>
                    <?php $debitNote = getDebitNoteByInvoiceId($pdo, (int)$invoice['id']); ?>
                    <?php if ($debitNote): ?>
                        <button type="button" class="button print-invoice-btn" data-invoice-id="<?php echo $invoice['id']; ?>" data-doc-type="supplier_invoice" style="background-color: #17a2b8;">View Original</button>
                        <span class="button" style="background-color: #c0392b; cursor: default;">Debited #<?php echo htmlspecialchars($debitNote['debit_note_number']); ?></span>
                        <?php if (hasRole('documents_view')): ?>
                        <a href="documents.php?entity_type=supplier_debit_note&entity_id=<?php echo $debitNote['id']; ?>" class="button">Documents</a>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php elseif (hasRole('supplier_debit_notes_add') && !in_array($invoice['status'], ['draft', 'cancelled'])): ?>
                    <a href="add_debit_note.php?invoice_id=<?php echo $invoice['id']; ?>" class="button debit-button" onclick="return confirm('Create a debit note for this supplier invoice? This reverses the accounting entries and cannot be undone.');">Debit Note</a>
                <?php endif; ?>

                <?php if (hasRole('supplier_payments_add') && in_array($invoice['status'], ['invoiced', 'partially_paid', 'overdue'])): ?>
                <a href="record_supplier_payment.php?invoice_id=<?php echo $invoice['id']; ?>" class="button" style="background-color: #27ae60;">Record Payment</a>
                <?php endif; ?>

                <?php if ($invoice['status'] !== 'debited' && hasRole('supplier_invoices_print')): ?>
                <button type="button" class="button print-invoice-btn" data-invoice-id="<?php echo $invoice['id']; ?>" data-doc-type="supplier_invoice">Print</button>
                <?php endif; ?>
                <?php if (hasRole('documents_view')): ?>
                <a href="documents.php?entity_type=supplier_invoice&entity_id=<?php echo $invoice['id']; ?>" class="button">Documents</a>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php else: ?>
        <tr><td colspan="7">No supplier invoices found.</td></tr>
        <?php endif; ?>
    </tbody>
</table>
</div>
<div class="pagination-controls">
</div>
<div id="printLayoutModal" class="transaction-modal">
    <div class="transaction-modal-content form-container">
        <span class="transaction-close-modal">×</span>
        <h2>Select a Supplier Invoice Layout</h2>
        <div id="inv-modal-error" style="color: red; font-weight: bold; display:none;"></div>
        <select id="inv-modal-select" style="width:100%; margin-bottom:15px;"></select>
        <div class="button-group" style="justify-content: flex-end;">
            <button type="button" id="inv-modal-cancel" class="button">Cancel</button>
            <button type="button" id="inv-modal-ok" class="button button-orange">OK</button>
        </div>
    </div>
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
        const targetRow = document.getElementById('invoice-row-' + highlightId);
        if (targetRow) {
            targetRow.classList.add('highlighted-row');
            targetRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
    document.querySelectorAll('.print-invoice-btn').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const docId = this.dataset.invoiceId;
            const docType = this.dataset.docType || 'supplier_invoice';
            fetch('supplier_invoices.php?action=list_supplier_invoice_layouts')
                .then(r => r.json())
                .then(data => {
                    if (!data.success || !data.layouts || data.layouts.length === 0) {
                        alert(data.message || 'No layouts found for Supplier Invoices.');
                        return;
                    }
                    if (data.layouts.length === 1) {
                        openInvoicePdfInNewTab(docId, data.layouts[0], docType);
                    } else {
                        showLayoutModal(docId, data.layouts, docType);
                    }
                })
                .catch(err => {
                    console.error('Error fetching layout list:', err);
                    alert('An error occurred while trying to find layouts.');
                });
        });
    });
    function openInvoicePdfInNewTab(docId, layoutName, docType) {
        fetch('documents/' + layoutName + '?_=' + Date.now())
            .then(response => {
                if (!response.ok) throw new Error('Layout file not found: ' + layoutName);
                return response.json();
            })
            .then(layoutData => {
                layoutData.type = 'supplier_invoice';
                layoutData.dialogData = { bill_id: docId, document_type: docType };
                if (!layoutData.orientation) layoutData.orientation = 'P';
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = 'document_display_pdf.php';
                form.target = '_blank';
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'layoutJSON';
                hiddenInput.value = JSON.stringify(layoutData);
                form.appendChild(hiddenInput);
                document.body.appendChild(form);
                form.submit();
                document.body.removeChild(form);
            })
            .catch(error => {
                console.error('Error preparing document for printing:', error);
                alert('Error preparing document for printing: ' + error.message);
            });
    }
    function showLayoutModal(docId, layouts, docType) {
        const overlay = document.getElementById('printLayoutModal');
        const select = document.getElementById('inv-modal-select');
        const cancelBtn = document.getElementById('inv-modal-cancel');
        const okBtn = document.getElementById('inv-modal-ok');
        select.innerHTML = '';
        layouts.forEach(layout => {
            const option = document.createElement('option');
            option.value = layout;
            option.textContent = layout;
            select.appendChild(option);
        });
        overlay.style.display = 'flex';
        okBtn.onclick = () => { overlay.style.display = 'none'; openInvoicePdfInNewTab(docId, select.value, docType); };
        cancelBtn.onclick = () => { overlay.style.display = 'none'; };
        overlay.querySelector('.transaction-close-modal').onclick = () => { overlay.style.display = 'none'; };
    }
});
</script>
<style>
.highlighted-row td { background-color: #fff3cd !important; }
.transaction-modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.4); align-items: flex-start; justify-content: center; padding-top: 5%; }
.transaction-modal-content { background-color: #fefefe; margin: 0; padding: 20px; border: 1px solid #888; width: 50%; border-radius: 4px; position: relative; max-width: 500px; }
.transaction-close-modal { color: #aaa; float: right; font-size: 28px; font-weight: bold; position: absolute; right: 15px; top: 10px; cursor: pointer; }
.transaction-close-modal:hover, .transaction-close-modal:focus { color: black; text-decoration: none; cursor: pointer; }
.debit-button { background-color: #c0392b; }
.debit-button:hover { background-color: #a93226; }
</style>
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/model.css">
<?php require_once('components/footer.php'); ?>