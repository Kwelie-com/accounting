<?php

if (isset($_GET['action']) && $_GET['action'] === 'list_goods_receipt_layouts') {
    header('Content-Type: application/json; charset=utf-8');
    require_once(__DIR__ . '/components/auth.php');
    $layoutsDir = __DIR__ . '/documents';
    function findGoodsReceiptLayouts($dir) {
        $results = [];
        if (!is_dir($dir)) {
            return $results;
        }
        $files = scandir($dir);
        foreach ($files as $f) {
            if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'layout') {
                $fullPath = $dir . '/' . $f;
                $jsonData = @json_decode(file_get_contents($fullPath), true);
                if (is_array($jsonData) && isset($jsonData['type']) && $jsonData['type'] === 'goods_receipt') {
                    $results[] = $f;
                }
            }
        }
        return $results;
    }
    $grLayouts = findGoodsReceiptLayouts($layoutsDir);
    if (count($grLayouts) === 0) {
        echo json_encode(['success' => false, 'message' => 'No layout for goods_receipt']);
        exit;
    }
    echo json_encode(['success' => true, 'layouts' => $grLayouts]);
    exit;
}

require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');

$errors = [];
$success = '';

if (!checkRole(['goods_receipts_view'])) {
    $_SESSION['error_message'] = $_SESSION['error_message'] ?? 'Access denied to view goods receipts.';
    header('Location: index.php');
    exit;
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_gr_id'])) {
    if (checkRole(['goods_receipts_delete'])) {
        $grIdToDelete = filter_input(INPUT_POST, 'delete_gr_id', FILTER_VALIDATE_INT);
        if ($grIdToDelete) {
            $result = deleteGoodsReceipt($pdo, $grIdToDelete, $_SESSION['user_id']);
            if ($result['success']) {
                $_SESSION['success_message'] = $result['message'];
            } else {
                $_SESSION['error_message_gr'] = $result['message'];
            }
        } else {
            $_SESSION['error_message_gr'] = 'Invalid goods receipt ID for deletion.';
        }
    } else {
        $_SESSION['error_message_gr'] = 'You do not have permission to delete goods receipts.';
    }
    header('Location: goods_receipts.php');
    exit;
}
require_once('components/header.php');
require_once('components/form_component.php');
$supplierConfig = require_once(CONFIG_PATH . 'supplier/config.php');



function restoreGoodsReceiptsStateFromSession(): array {
    $sessionStateKey = 'goods_receipts_state';
    $effectiveState = $_SESSION[$sessionStateKey] ?? [];
    $allPossibleKeys = [
        'page_size', 'page', 'sort_by', 'sort_order',
        'gr_number', 'supplier_account_code', 'document_type_filter',
        'date_from', 'date_to', 'status_filter'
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
    unset($_SESSION['goods_receipts_state']);
    header('Location: goods_receipts.php');
    exit;
}

$state = restoreGoodsReceiptsStateFromSession();
$allowedPageSizes = [5, 10, 20, 50, 100];
$pageSize = isset($state['page_size']) && in_array((int)$state['page_size'], $allowedPageSizes)
    ? (int)$state['page_size'] : 20;
$page = isset($state['page']) && is_numeric($state['page']) && $state['page'] > 0 ? (int)$state['page'] : 1;
$sortBy = $state['sort_by'] ?? 'date';
$sortOrder = (isset($state['sort_order']) && strtoupper($state['sort_order']) === 'ASC') ? 'ASC' : 'DESC';

$filters = [
    'sort_by' => $sortBy,
    'sort_order' => $sortOrder,
];
$appliedFilters = [];

if (!empty($state['gr_number'])) {
    $filters['gr_number'] = $state['gr_number'];
    $appliedFilters[] = 'GR No: ' . htmlspecialchars($state['gr_number']);
}
if (!empty($state['supplier_account_code'])) {
    $filters['supplier_account_code'] = $state['supplier_account_code'];
    $appliedFilters[] = 'Supplier Code: ' . htmlspecialchars($state['supplier_account_code']);
}
if (!empty($state['document_type_filter'])) {
    $filters['document_type'] = $state['document_type_filter'];
    $appliedFilters[] = 'Doc Type: ' . htmlspecialchars(ucfirst(str_replace('_', ' ', $state['document_type_filter'])));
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

$receiptsData = listGoodsReceipts($pdo, $filters, $page, $pageSize);
$receipts = $receiptsData['data'];
$totalRecords = $receiptsData['total_records'];
$totalPages = $receiptsData['total_pages'];

if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message_gr'])) {
    $errors[] = $_SESSION['error_message_gr'];
    unset($_SESSION['error_message_gr']);
}

function buildGoodsReceiptQuery($currentGlobalState, $newParams = []) {
    $merged = array_merge($currentGlobalState, $newParams);
    if (isset($newParams['sort_by']) && !isset($newParams['page'])) {
        $merged['page'] = 1;
    }
    return http_build_query($merged);
}
?>
<style>
.highlighted-row td { background-color: #fff3cd !important; }
.transaction-modal {
display: none; position: fixed; z-index: 1000; left: 0; top: 0;
width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.4);
align-items: flex-start; justify-content: center; padding-top: 5%;
}
.transaction-modal-content {
background-color: #fefefe; margin: 0; padding: 20px; border: 1px solid #888;
width: 50%; border-radius: 4px; position: relative; max-width: 500px;
}
.transaction-close-modal {
color: #aaa; float: right; font-size: 28px; font-weight: bold;
position: absolute; right: 15px; top: 10px; cursor: pointer;
}
.transaction-close-modal:hover, .transaction-close-modal:focus {
color: black; text-decoration: none; cursor: pointer;
}
</style>
<h1>Goods Receipts (Goods Receipts & Supplier Delivery Notes)</h1>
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
    <?php if (hasRole('goods_receipts_add')): ?>
    <a href="add_goods_receipt.php?type=goods_receipt" class="button button-left">Add Goods Receipt</a>
    <a href="add_goods_receipt.php?type=supplier_delivery_note" class="button button-left">Add Supplier Delivery Note</a>
    <?php endif; ?>
    <button type="button" class="button button-right" id="toggle-filters-button-gr">Toggle Filters</button>
</div>
<form class="filter-form" method="GET" action="goods_receipts.php" id="filter-form-gr" style="display:none;">
<input type="hidden" name="page_size" value="<?php echo htmlspecialchars($pageSize); ?>">
<input type="hidden" name="sort_by" value="<?php echo htmlspecialchars($sortBy); ?>">
<input type="hidden" name="sort_order" value="<?php echo htmlspecialchars($sortOrder); ?>">
<input type="hidden" name="page" value="1">
<div>
<label for="f_gr_number">GR No.:</label>
<input type="text" id="f_gr_number" name="gr_number" value="<?php echo htmlspecialchars($state['gr_number'] ?? ''); ?>">
</div>
<div>
<label for="f_supplier_account_code_gr">Supplier Code:</label>
<input type="text" id="f_supplier_account_code_gr" name="supplier_account_code" value="<?php echo htmlspecialchars($state['supplier_account_code'] ?? ''); ?>">
</div>
<div>
<label for="f_document_type_filter_gr">Document Type:</label>
<select id="f_document_type_filter_gr" name="document_type_filter">
<option value="">All</option>
<option value="goods_receipt" <?php echo (($state['document_type_filter'] ?? '') == 'goods_receipt') ? 'selected' : ''; ?>>Goods Receipt</option>
<option value="supplier_delivery_note" <?php echo (($state['document_type_filter'] ?? '') == 'supplier_delivery_note') ? 'selected' : ''; ?>>Supplier Delivery Note</option>
</select>
</div>
<div>
<label for="f_date_from_gr">Date From:</label>
<input type="date" id="f_date_from_gr" name="date_from" value="<?php echo htmlspecialchars($state['date_from'] ?? ''); ?>">
</div>
<div>
<label for="f_date_to_gr">Date To:</label>
<input type="date" id="f_date_to_gr" name="date_to" value="<?php echo htmlspecialchars($state['date_to'] ?? ''); ?>">
</div>
<div>
<label for="f_status_filter_gr">Status:</label>
<select id="f_status_filter_gr" name="status_filter">
<option value="">All</option>
<option value="draft" <?php echo (($state['status_filter'] ?? '') == 'draft') ? 'selected' : ''; ?>>Draft</option>
<option value="active" <?php echo (($state['status_filter'] ?? '') == 'active') ? 'selected' : ''; ?>>Active</option>
<option value="converted_to_invoice" <?php echo (($state['status_filter'] ?? '') == 'converted_to_invoice') ? 'selected' : ''; ?>>Converted to Invoice</option>
<option value="completed" <?php echo (($state['status_filter'] ?? '') == 'completed') ? 'selected' : ''; ?>>Completed</option>
<option value="cancelled" <?php echo (($state['status_filter'] ?? '') == 'cancelled') ? 'selected' : ''; ?>>Cancelled</option>
</select>
</div>
<div style="margin-top: 10px;">
<button type="submit" class="button">Filter</button>
<a href="goods_receipts.php?reset_filters=1" class="button">Reset</a>
</div>
</form>
<div class="applied-filters">
    <?php echo !empty($appliedFilters) ? 'Applied Filters: ' . implode(', ', $appliedFilters) : 'No filters applied.'; ?>
</div>
<div class="table-scroll">
<table>
    <thead>
        <tr>
            <th>Number</th>
            <th>Supplier</th>
            <th>Type</th>
            <th>Date</th>
            <th>Received By</th>
            <th>Status</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($receipts)): ?>
        <?php foreach ($receipts as $gr): ?>
        <tr id="gr-row-<?php echo $gr['id']; ?>">
            <td><?php echo htmlspecialchars($gr['gr_number']); ?></td>
            <td><?php echo htmlspecialchars($gr['supplier_name'] . ' (' . $gr['supplier_account_code'] . ')'); ?></td>
            <td><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $gr['document_type']))); ?></td>
            <td><?php echo htmlspecialchars($gr['date']); ?></td>
            <td><?php echo htmlspecialchars($gr['received_by'] ?? ''); ?></td>
            <td><?php echo htmlspecialchars(ucfirst($gr['status'])); ?></td>
            <td>
                <?php if (hasRole('goods_receipts_delete') && $gr['status'] != 'converted_to_invoice' && $gr['status'] != 'completed'): ?>
                <form action="goods_receipts.php" method="POST" style="display:inline;" onsubmit="return confirm('Delete this goods receipt? The source purchase order will revert to draft.');">
                    <input type="hidden" name="delete_gr_id" value="<?php echo $gr['id']; ?>">
                    <button type="submit" class="button delete-button">Delete</button>
                </form>
                <?php endif; ?>
                <?php if (hasRole('goods_receipts_print')): ?>
                <button type="button" class="button print-gr-btn button-orange"
                    data-gr-id="<?php echo $gr['id']; ?>"
                    >Print</button>
                <?php endif; ?>
                <?php if (hasRole('documents_view')): ?>
                <a href="documents.php?entity_type=supplier_goods_receipt&entity_id=<?php echo $gr['id']; ?>" class="button">Documents</a>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php else: ?>
        <tr><td colspan="7">No goods receipts found.</td></tr>
        <?php endif; ?>
    </tbody>
</table>
</div>
<div class="pagination-controls">
    <div class="pagination">
        <?php
        if ($totalPages > 1) {
            $range = 2;
            if ($page > 1) {
                echo '<a href="?' . buildGoodsReceiptQuery(array_merge($state, ['page' => $page - 1])) . '">« Prev</a>';
            }
            $startRange = max(1, $page - $range);
            $endRange = min($totalPages, $page + $range);
            if ($startRange > 1) {
                echo '<a href="?' . buildGoodsReceiptQuery(array_merge($state, ['page' => 1])) . '">1</a>';
                if ($startRange > 2) echo '<span>...</span>';
            }
            for ($i = $startRange; $i <= $endRange; $i++) {
                $activeClass = ($i == $page) ? 'active' : '';
                echo '<a href="?' . buildGoodsReceiptQuery(array_merge($state, ['page' => $i])) . '" class="' . $activeClass . '">' . $i . '</a>';
            }
            if ($endRange < $totalPages) {
                if ($endRange < $totalPages - 1) echo '<span>...</span>';
                echo '<a href="?' . buildGoodsReceiptQuery(array_merge($state, ['page' => $totalPages])) . '">' . $totalPages . '</a>';
            }
            if ($page < $totalPages) {
                echo '<a href="?' . buildGoodsReceiptQuery(array_merge($state, ['page' => $page + 1])) . '">Next »</a>';
            }
        }
        ?>
    </div>
    <form method="GET" action="goods_receipts.php" id="page_size_form_gr">
        <?php
        $preservedStateForPageSize = $state;
        unset($preservedStateForPageSize['page_size']);
        unset($preservedStateForPageSize['page']);
        foreach ($preservedStateForPageSize as $key => $val) {
            echo '<input type="hidden" name="' . htmlspecialchars($key) . '" value="' . htmlspecialchars((string)$val) . '">';
        }
        ?>
        <input type="hidden" name="page" value="1">
        <label for="page_size_gr">Show
            <select id="page_size_gr" name="page_size" onchange="document.getElementById('page_size_form_gr').submit()" style="padding: 5px;">
                <?php foreach ($allowedPageSizes as $sz): ?>
                <option value="<?php echo $sz; ?>" <?php echo ($sz == $pageSize) ? 'selected' : ''; ?>><?php echo $sz; ?></option>
                <?php endforeach; ?>
            </select>
            results per page
        </label>
    </form>
</div>
<div id="printLayoutModal" class="transaction-modal">
    <div class="transaction-modal-content form-container">
        <span class="transaction-close-modal">×</span>
        <h2>Select a Layout</h2>
        <div id="gr-modal-error" style="color: red; font-weight: bold; display:none;"></div>
        <select id="gr-modal-select" style="width:100%; margin-bottom:15px;"></select>
        <div class="button-group" style="justify-content: flex-end;">
            <button type="button" id="gr-modal-cancel" class="button">Cancel</button>
            <button type="button" id="gr-modal-ok" class="button button-orange">OK</button>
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
    var toggleFiltersBtn = document.getElementById('toggle-filters-button-gr');
    var filterForm = document.getElementById('filter-form-gr');
    var sessionKey = 'goodsReceiptsFilterFormVisible';
    function setFilterFormDisplayGr(isVisible) {
        filterForm.style.display = isVisible ? 'block' : 'none';
        sessionStorage.setItem(sessionKey, isVisible ? 'true' : 'false');
    }
    function areFiltersAppliedGr() {
        var fields = ['f_gr_number', 'f_supplier_account_code_gr', 'f_document_type_filter_gr', 'f_date_from_gr', 'f_date_to_gr', 'f_status_filter_gr'];
        for (var i = 0; i < fields.length; i++) {
            var f = document.getElementById(fields[i]);
            if (f && (f.value || '').trim() !== '') return true;
        }
        return false;
    }
    var savedStateDisplay = sessionStorage.getItem(sessionKey);
    if (savedStateDisplay === null) {
        setFilterFormDisplayGr(areFiltersAppliedGr());
    } else {
        setFilterFormDisplayGr(savedStateDisplay === 'true');
    }
    if (toggleFiltersBtn) {
        toggleFiltersBtn.addEventListener('click', function() {
            var currentlyVisible = (filterForm.style.display !== 'none' && filterForm.style.display !== '');
            setFilterFormDisplayGr(!currentlyVisible);
        });
    }
    const urlParams = new URLSearchParams(window.location.search);
    const highlightId = urlParams.get('highlight_id');
    if (highlightId) {
        const targetRow = document.getElementById('gr-row-' + highlightId);
        if (targetRow) {
            targetRow.classList.add('highlighted-row');
            targetRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
    const printButtons = document.querySelectorAll('.print-gr-btn');
    printButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const grId = this.dataset.grId;
            fetch('goods_receipts.php?action=list_goods_receipt_layouts')
                .then(r => r.json())
                .then(data => {
                    if (!data.success || !data.layouts || data.layouts.length === 0) {
                        alert(data.message || 'No layouts found for Goods Receipts.');
                        return;
                    }
                    if (data.layouts.length === 1) {
                        openGrPdfInNewTab(grId, data.layouts[0]);
                    } else {
                        showLayoutModal(grId, data.layouts);
                    }
                })
                .catch(err => {
                    console.error('Error fetching layout list:', err);
                    alert('An error occurred while trying to find layouts.');
                });
        });
    });
    function openGrPdfInNewTab(grId, layoutName) {
        fetch('documents/' + layoutName + '?_=' + Date.now())
            .then(response => {
                if (!response.ok) {
                    throw new Error('Layout file not found or not accessible: ' + layoutName);
                }
                return response.json();
            })
            .then(layoutData => {
                layoutData.type = 'goods_receipt';
                layoutData.dialogData = { gr_id: grId };
                if (!layoutData.orientation) { layoutData.orientation = 'P'; }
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
    function showLayoutModal(grId, layouts) {
        const overlay = document.getElementById('printLayoutModal');
        const select = document.getElementById('gr-modal-select');
        const cancelBtn = document.getElementById('gr-modal-cancel');
        const okBtn = document.getElementById('gr-modal-ok');
        select.innerHTML = '';
        layouts.forEach(layout => {
            const option = document.createElement('option');
            option.value = layout;
            option.textContent = layout;
            select.appendChild(option);
        });
        overlay.style.display = 'flex';
        okBtn.onclick = () => { overlay.style.display = 'none'; openGrPdfInNewTab(grId, select.value); };
        cancelBtn.onclick = () => { overlay.style.display = 'none'; };
    }
    document.getElementById('gr-modal-cancel').addEventListener('click', () => {
        document.getElementById('printLayoutModal').style.display = 'none';
    });
    document.querySelector('#printLayoutModal .transaction-close-modal').addEventListener('click', () => {
        document.getElementById('printLayoutModal').style.display = 'none';
    });
    window.addEventListener('click', function(e) {
        const printModal = document.getElementById('printLayoutModal');
        if (e.target === printModal) { printModal.style.display = 'none'; }
    });
});
</script>
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/model.css">
<?php require_once('components/footer.php'); ?>