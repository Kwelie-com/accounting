<?php

if (isset($_GET['action']) && $_GET['action'] === 'list_client_request_layouts') {
    header('Content-Type: application/json; charset=utf-8');
    require_once(__DIR__ . '/components/auth.php');
    $layoutsDir = __DIR__ . '/documents';
    function findClientRequestLayouts($dir) {
        $results = [];
        if (!is_dir($dir)) {
            return $results;
        }
        $files = scandir($dir);
        foreach ($files as $f) {
            if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'layout') {
                $fullPath = $dir . '/' . $f;
                $jsonData = @json_decode(file_get_contents($fullPath), true);
                if (is_array($jsonData) && isset($jsonData['type']) && $jsonData['type'] === 'client_request') {
                    $results[] = $f;
                }
            }
        }
        return $results;
    }
    $crLayouts = findClientRequestLayouts($layoutsDir);
    if (count($crLayouts) === 0) {
        echo json_encode(['success' => false, 'message' => 'No layout for client_request']);
        exit;
    }
    echo json_encode(['success' => true, 'layouts' => $crLayouts]);
    exit;
}

require_once('components/auth.php');
require_once(CORE_PATH . 'core_clients.php');

$errors = [];
$success = '';

if (!checkRole(['client_requests_view'])) {
    $_SESSION['error_message'] = $_SESSION['error_message'] ?? 'Access denied to view client requests.';
    header('Location: index.php');
    exit;
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_request_id'])) {
    if (checkRole(['client_requests_delete'])) {
        $requestIdToDelete = filter_input(INPUT_POST, 'delete_request_id', FILTER_VALIDATE_INT);
        if ($requestIdToDelete) {
            $result = deleteClientRequest($pdo, $requestIdToDelete, $_SESSION['user_id']);
            if ($result['success']) {
                $_SESSION['success_message'] = $result['message'];
            } else {
                $_SESSION['error_message_request'] = $result['message'];
            }
        } else {
            $_SESSION['error_message_request'] = 'Invalid request ID for deletion.';
        }
    } else {
        $_SESSION['error_message_request'] = 'You do not have permission to delete requests.';
    }
    header('Location: client_requests.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'convert_request') {
    if (!checkRole(['client_requests_convert'])) {
        $_SESSION['error_message_request'] = $_SESSION['error_message'] ?? 'Access denied to convert documents.';
        header('Location: client_requests.php');
        exit;
    }
    $requestId = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
    $request = getClientRequest($pdo, $requestId);
    $convertTo = $_POST['convert_to'] ?? '';
    if (!$request) {
        $_SESSION['error_message_request'] = 'Request not found for conversion.';
    } elseif ($convertTo === 'process') {
        $processType = $_POST['process_type'] ?? '';
        if (empty($processType)) {
            $_SESSION['error_message_request'] = "Please select a process type (Job Card or Delivery Note).";
        } else {
            $data = [
                'client_id' => $request['client_id'],
                'client_request_id' => $requestId,
                'document_type' => $processType,
                'attention_name' => $request['attention_name'],
                'attention_number' => $request['attention_number'],
                'date' => date('Y-m-d'),
                'notes' => $request['notes'],
                'order_number' => trim($_POST['order_number'] ?? ''),
                'supplier_number' => trim($_POST['supplier_number'] ?? '')
            ];
            $result = createClientProcess($pdo, $data, $_SESSION['user_id']);
            if ($result['success']) {
                $_SESSION['success_message'] = $result['message'];
                header('Location: client_processes.php?highlight_id=' . $result['id']);
                exit;
            } else {
                $_SESSION['error_message_request'] = $result['message'];
            }
        }
    } elseif ($convertTo === 'invoice') {
        $invoiceDate = date('Y-m-d');
        $invoiceHasVat = isset($request['vat_total']) && floatval($request['vat_total']) > 0;

        if (!getFinancialPeriodIdByDate($pdo, $invoiceDate)) {
            $_SESSION['error_message_request'] = "Cannot create invoice: Today's date ({$invoiceDate}) does not fall within an open financial period.";
        } elseif ($invoiceHasVat && !isDateInOpenVATPeriod($pdo, $invoiceDate)) {
            $_SESSION['error_message_request'] = "Cannot create invoice: Today's date ({$invoiceDate}) does not fall within an open VAT period, which is required for requests with VAT.";
        } else {
            $data = [
                'client_id' => $request['client_id'],
                'client_request_id' => $requestId,
                'date' => $invoiceDate,
                'due_date' => !empty($_POST['due_date']) ? trim($_POST['due_date']) : date('Y-m-d', strtotime('+30 days')),
                'attention_name' => $request['attention_name'],
                'attention_number' => $request['attention_number'],
                'notes' => $request['notes'],
                'order_number' => trim($_POST['order_number_inv'] ?? ''),
                'supplier_number' => trim($_POST['supplier_number_inv'] ?? ''),
                'items' => $request['items']
            ];
            $result = createClientInvoice($pdo, $data, $_SESSION['user_id']);
            if ($result['success']) {
                $_SESSION['success_message'] = $result['message'];
                header('Location: client_invoices.php?highlight_id=' . $result['id']);
                exit;
            } else {
                $_SESSION['error_message_request'] = $result['message'];
            }
        }
    } else {
        $_SESSION['error_message_request'] = "Invalid conversion type selected.";
    }
    header('Location: client_requests.php?highlight_id=' . $requestId);
    exit;
}
require_once('components/header.php');
require_once('components/form_component.php');
$clientConfig = require_once(CONFIG_PATH . 'client/config.php');



function restoreClientRequestsStateFromSession(): array {
    $sessionStateKey = 'client_requests_state';
    $effectiveState = $_SESSION[$sessionStateKey] ?? [];
    $allPossibleKeys = [
        'page_size', 'page', 'sort_by', 'sort_order',
        'request_number', 'client_account_code', 'document_type_filter',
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
    unset($_SESSION['client_requests_state']);
    header('Location: client_requests.php');
    exit;
}

$state = restoreClientRequestsStateFromSession();
$allowedPageSizes = [5, 10, 20, 50, 100];
$pageSize = isset($state['page_size']) && in_array((int)$state['page_size'], $allowedPageSizes)
    ? (int)$state['page_size'] : 20;
$page = isset($state['page']) && is_numeric($state['page']) && $state['page'] > 0 ? (int)$state['page'] : 1;
$sortBy = $state['sort_by'] ?? 'date';
$sortOrder = (isset($state['sort_order']) && strtoupper($state['sort_order']) === 'ASC') ? 'ASC' : 'DESC';
$allowedSortColumns = ['request_number', 'client_name', 'document_type', 'date', 'grand_total', 'status'];
if (!in_array($sortBy, $allowedSortColumns)) {
    $sortBy = 'date';
}

$filters = [
    'sort_by' => $sortBy,
    'sort_order' => $sortOrder,
];
$appliedFilters = [];

if (!empty($state['request_number'])) {
    $filters['request_number'] = $state['request_number'];
    $appliedFilters[] = 'Request No: ' . htmlspecialchars($state['request_number']);
}
if (!empty($state['client_account_code'])) {
    $filters['client_account_code'] = $state['client_account_code'];
    $appliedFilters[] = 'Client Code: ' . htmlspecialchars($state['client_account_code']);
}
if (!empty($state['document_type_filter'])) {
    $filters['document_type'] = $state['document_type_filter'];
    $appliedFilters[] = 'Doc Type: ' . htmlspecialchars(ucfirst(str_replace('_', ' ', $state['document_type_filter'])) );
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

$requestsData = listClientRequests($pdo, $filters, $page, $pageSize);
$requests = $requestsData['data'];
$totalRecords = $requestsData['total_records'];
$totalPages = $requestsData['total_pages'];

if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message_request'])) {
    $errors[] = $_SESSION['error_message_request'];
    unset($_SESSION['error_message_request']);
}

function buildClientRequestQuery($currentGlobalState, $newParams = []) {
    $merged = array_merge($currentGlobalState, $newParams);
    if (isset($newParams['sort_by']) && !isset($newParams['page'])) {
        $merged['page'] = 1;
    }
    return http_build_query($merged);
}

$allClients = listClients($pdo, [], 1, 1000)['data'];
?>
<style>
.custom-tooltip {
visibility: hidden;
width: 250px;
background-color: #333;
color: #fff;
text-align: left;
border-radius: 6px;
padding: 10px;
position: absolute;
z-index: 1010;
opacity: 0;
transition: opacity 0.3s;
white-space: pre-wrap;
font-size: 0.9em;
box-shadow: 0 2px 5px rgba(0,0,0,0.3);
pointer-events: none;
}
.copy-icon {
cursor: pointer;
margin-left: 8px;
color: #0A58CA;
font-size: 1em;
font-family: "Apple Color Emoji", "Segoe UI Emoji", "Segoe UI Symbol", "Noto Color Emoji";
}
.copy-icon:hover {
color: #0056b3;
}
.copied-popup-notify {
position: fixed;
top: 70px;
left: 50%;
transform: translateX(-50%);
background-color: #1E7E34;
color: white;
padding: 15px 20px;
border-radius: 5px;
box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
z-index: 1005;
display: none;
max-width: 300px;
text-align: center;
}
.info-cell-content {
display: flex;
align-items: center;
justify-content: space-between;
width: 100%;
}
.info-text {
white-space: nowrap;
overflow: hidden;
text-overflow: ellipsis;
flex-grow: 1;
margin-right: 5px;
}
.client-info-cell {
position: relative;
}
</style>
<h1>Client Requests (Quotes, Estimates, Pro Forma)</h1>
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
    <?php if (hasRole('client_requests_add')): ?>
    <a href="add_request.php?type=quote" class="button button-left">Add Quote</a>
    <a href="add_request.php?type=estimate" class="button button-left">Add Estimate</a>
    <a href="add_request.php?type=pro_forma" class="button button-left">Add Pro Forma</a>
    <?php endif; ?>
    <button type="button" class="button button-right" id="toggle-filters-button-requests">Toggle Filters</button>
</div>
<form class="filter-form" method="GET" action="client_requests.php" id="filter-form-requests" style="display:none;">
<input type="hidden" name="page_size" value="<?php echo htmlspecialchars($pageSize); ?>">
<input type="hidden" name="sort_by" value="<?php echo htmlspecialchars($sortBy); ?>">
<input type="hidden" name="sort_order" value="<?php echo htmlspecialchars($sortOrder); ?>">
<input type="hidden" name="page" value="1">
<div>
<label for="f_request_number">Request No.:</label>
<input type="text" id="f_request_number" name="request_number" value="<?php echo htmlspecialchars($state['request_number'] ?? ''); ?>">
</div>
<div>
<label for="f_client_account_code_req">Client Code:</label>
<input type="text" id="f_client_account_code_req" name="client_account_code" value="<?php echo htmlspecialchars($state['client_account_code'] ?? ''); ?>">
</div>
<div>
<label for="f_document_type_filter">Document Type:</label>
<select id="f_document_type_filter" name="document_type_filter">
<option value="">All</option>
<option value="quote" <?php echo (($state['document_type_filter'] ?? '') == 'quote') ? 'selected' : ''; ?>>Quote</option>
<option value="estimate" <?php echo (($state['document_type_filter'] ?? '') == 'estimate') ? 'selected' : ''; ?>>Estimate</option>
<option value="pro_forma" <?php echo (($state['document_type_filter'] ?? '') == 'pro_forma') ? 'selected' : ''; ?>>Pro Forma Invoice</option>
</select>
</div>
<div>
<label for="f_date_from_req">Date From:</label>
<input type="date" id="f_date_from_req" name="date_from" value="<?php echo htmlspecialchars($state['date_from'] ?? ''); ?>">
</div>
<div>
<label for="f_date_to_req">Date To:</label>
<input type="date" id="f_date_to_req" name="date_to" value="<?php echo htmlspecialchars($state['date_to'] ?? ''); ?>">
</div>
<div>
<label for="f_status_filter">Status:</label>
<select id="f_status_filter" name="status_filter">
<option value="">All</option>
<option value="draft" <?php echo (($state['status_filter'] ?? '') == 'draft') ? 'selected' : ''; ?>>Draft</option>
<option value="sent" <?php echo (($state['status_filter'] ?? '') == 'sent') ? 'selected' : ''; ?>>Sent</option>
<option value="converted" <?php echo (($state['status_filter'] ?? '') == 'converted') ? 'selected' : ''; ?>>Converted</option>
<option value="cancelled" <?php echo (($state['status_filter'] ?? '') == 'cancelled') ? 'selected' : ''; ?>>Cancelled</option>
</select>
</div>
<div style="margin-top: 10px;">
<button type="submit" class="button">Filter</button>
<a href="client_requests.php?reset_filters=1" class="button">Reset</a>
</div>
</form>
<div class="applied-filters">
    <?php echo !empty($appliedFilters) ? 'Applied Filters: ' . implode(', ', $appliedFilters) : 'No filters applied.'; ?>
</div>
<div class="table-scroll">
<table>
    <thead>
        <tr>
            <?php
            $requestHeaders = [
                'request_number' => 'Number',
                'client_name' => 'Client',
                'document_type' => 'Type',
                'date' => 'Date',
                'grand_total' => 'Total',
                'status' => 'Status',
            ];
            foreach ($requestHeaders as $key => $label) {
                $linkSortOrderValue = 'asc';
                if ($sortBy === $key) {
                    $linkSortOrderValue = (strtoupper($sortOrder) === 'ASC') ? 'desc' : 'asc';
                }
                $currentSortClass = ($sortBy === $key) ? 'sort-' . strtolower($sortOrder) : '';
                echo '<th class="' . $currentSortClass . '">';
                echo '<a href="?' . buildClientRequestQuery($state, [
                    'sort_by' => $key,
                    'sort_order' => $linkSortOrderValue,
                    'page' => 1
                ]) . '">';
                echo htmlspecialchars($label);
                echo '</a></th>';
            }
            ?>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($requests)): ?>
        <?php foreach ($requests as $request): ?>
        <tr id="request-row-<?php echo $request['id']; ?>">
            <td><?php echo htmlspecialchars($request['request_number'] . ($request['revision_number'] > 0 ? '_rev'.$request['revision_number'] : '')); ?></td>
            <td><?php echo htmlspecialchars($request['client_name'] . ' (' . $request['client_account_code'] . ')'); ?></td>
            <td><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $request['document_type']))); ?></td>
            <td><?php echo htmlspecialchars($request['date']); ?></td>
            <td style="text-align: right;"><?php echo number_format($request['grand_total'], 2); ?></td>
            <td><?php echo htmlspecialchars(ucfirst($request['status'])); ?></td>
            <td>
                <?php if (hasRole('client_requests_edit') && $request['status'] == 'draft'): ?>
                <a href="edit_request.php?id=<?php echo $request['id']; ?>" class="button edit-button">Edit</a>
                <?php endif; ?>
                <?php if (hasRole('client_requests_delete') && $request['status'] == 'draft'): ?>
                <form action="client_requests.php" method="POST" style="display:inline;" onsubmit="return confirm('Delete this request?');">
                    <input type="hidden" name="delete_request_id" value="<?php echo $request['id']; ?>">
                    <button type="submit" class="button delete-button">Delete</button>
                </form>
                <?php endif; ?>
                <?php if (hasRole('client_requests_convert') && ($request['status'] == 'draft' || $request['status'] == 'sent')): ?>
                <button type="button" class="button convert-btn" data-request-id="<?php echo $request['id']; ?>">Convert</button>
                <?php endif; ?>
                <?php if (hasRole('client_requests_add')): ?>
                <a href="add_request.php?duplicate_id=<?php echo $request['id']; ?>&type=<?php echo $request['document_type']; ?>" class="button">Duplicate</a>
                <?php endif; ?>
                <button type="button" class="button print-request-btn button-orange"
                    data-request-id="<?php echo $request['id']; ?>"
                    >Print</button>
                <?php if (hasRole('documents_view')): ?>
                <a href="documents.php?entity_type=client_request&entity_id=<?php echo $request['id']; ?>" class="button">Documents</a>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php else: ?>
        <tr><td colspan="<?php echo count($requestHeaders) + 1; ?>">No client requests found.</td></tr>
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
                echo '<a href="?' . buildClientRequestQuery(array_merge($state, ['page' => $page - 1])) . '">« Prev</a>';
            }
            $startRange = max(1, $page - $range);
            $endRange = min($totalPages, $page + $range);
            if ($startRange > 1) {
                echo '<a href="?' . buildClientRequestQuery(array_merge($state, ['page' => 1])) . '">1</a>';
                if ($startRange > 2) echo '<span>...</span>';
            }
            for ($i = $startRange; $i <= $endRange; $i++) {
                $activeClass = ($i == $page) ? 'active' : '';
                echo '<a href="?' . buildClientRequestQuery(array_merge($state, ['page' => $i])) . '" class="' . $activeClass . '">' . $i . '</a>';
            }
            if ($endRange < $totalPages) {
                if ($endRange < $totalPages - 1) echo '<span>...</span>';
                echo '<a href="?' . buildClientRequestQuery(array_merge($state, ['page' => $totalPages])) . '">' . $totalPages . '</a>';
            }
            if ($page < $totalPages) {
                echo '<a href="?' . buildClientRequestQuery(array_merge($state, ['page' => $page + 1])) . '">Next »</a>';
            }
        }
        ?>
    </div>
    <form method="GET" action="client_requests.php" id="page_size_form_requests">
        <?php
        $preservedStateForPageSize = $state;
        unset($preservedStateForPageSize['page_size']);
        unset($preservedStateForPageSize['page']);
        foreach ($preservedStateForPageSize as $key => $val) {
            echo '<input type="hidden" name="' . htmlspecialchars($key) . '" value="' . htmlspecialchars((string)$val) . '">';
        }
        ?>
        <input type="hidden" name="page" value="1">
        <label for="page_size_requests">Show
            <select id="page_size_requests" name="page_size" onchange="document.getElementById('page_size_form_requests').submit()" style="padding: 5px;">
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
        <div id="cr-modal-error" style="color: red; font-weight: bold; display:none;"></div>
        <select id="cr-modal-select" style="width:100%; margin-bottom:15px;"></select>
        <div class="button-group" style="justify-content: flex-end;">
            <button type="button" id="cr-modal-cancel" class="button">Cancel</button>
            <button type="button" id="cr-modal-ok" class="button button-orange">OK</button>
        </div>
    </div>
</div>
<div id="convertModal" class="transaction-modal">
    <div class="transaction-modal-content form-container">
        <span class="transaction-close-modal">×</span>
        <h3>Convert Request</h3>
        <form action="client_requests.php" method="POST" id="convert-form">
            <input type="hidden" name="action" value="convert_request">
            <input type="hidden" name="request_id" id="modal_request_id">
            <div>
                <label>
                    <input type="radio" name="convert_to" value="process" checked> Convert to Process Document
                </label>
            </div>
            <div id="process-options" style="margin-left: 20px; margin-top: 10px; border-left: 2px solid #ddd; padding-left: 15px;">
                <label for="process_type">Process Type:</label>
                <select name="process_type" id="process_type" required>
                    <option value="job_card">Job Card</option>
                    <option value="delivery_note">Delivery Note</option>
                </select>
                <br>
                <?php renderInput('text', 'order_number', 'Order Number :'); ?>
                <br>
                <?php renderInput('text', 'supplier_number', 'Supplier Number :'); ?>
                <br>
            </div>
            <hr style="margin: 20px 0;">
            <div>
                <label>
                    <input type="radio" name="convert_to" value="invoice"> Convert to Invoice
                </label>
            </div>
            <div id="invoice-options" style="display: none; margin-left: 20px; border-left: 2px solid #ddd; padding-left: 15px;">
                <?php renderInput('text', 'order_number_inv', 'Order Number :'); ?>
                <br>
                <?php renderInput('text', 'supplier_number_inv', 'Supplier Number :'); ?>
                <br>
                <?php renderInput('date', 'due_date', 'Due Date :', date('Y-m-d', strtotime('+30 days'))); ?>
                <br>
            </div>
            <div class="button-group" style="margin-top: 20px;">
                <button type="submit" class="button">Confirm Conversion</button>
                <button type="button" class="button close-convert-modal">Cancel</button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const messageContainer = document.getElementById('message-container');
    if (messageContainer) {
        setTimeout(() => { messageContainer.style.display = 'none'; }, 7000);
        messageContainer.addEventListener('click', () => { messageContainer.style.display = 'none'; });
    }
    var toggleFiltersBtn = document.getElementById('toggle-filters-button-requests');
    var filterForm = document.getElementById('filter-form-requests');
    var sessionKey = 'clientRequestsFilterFormVisible';
    function setFilterFormDisplayRequests(isVisible) {
        filterForm.style.display = isVisible ? 'block' : 'none';
        sessionStorage.setItem(sessionKey, isVisible ? 'true' : 'false');
    }
    function areFiltersAppliedRequests() {
        var fields = ['f_request_number', 'f_client_account_code_req', 'f_document_type_filter', 'f_date_from_req', 'f_date_to_req', 'f_status_filter'];
        for (var i = 0; i < fields.length; i++) {
            var f = document.getElementById(fields[i]);
            if (f && (f.value || '').trim() !== '') return true;
        }
        return false;
    }
    var savedStateDisplay = sessionStorage.getItem(sessionKey);
    if (savedStateDisplay === null) {
        setFilterFormDisplayRequests(areFiltersAppliedRequests());
    } else {
        setFilterFormDisplayRequests(savedStateDisplay === 'true');
    }
    if (toggleFiltersBtn) {
        toggleFiltersBtn.addEventListener('click', function() {
            var currentlyVisible = (filterForm.style.display !== 'none' && filterForm.style.display !== '');
            setFilterFormDisplayRequests(!currentlyVisible);
        });
    }
    const urlParams = new URLSearchParams(window.location.search);
    const highlightId = urlParams.get('highlight_id');
    if (highlightId) {
        const targetRow = document.getElementById('request-row-' + highlightId);
        if (targetRow) {
            targetRow.classList.add('highlighted-row');
            targetRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
    const printButtons = document.querySelectorAll('.print-request-btn');
    printButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const requestId = this.dataset.requestId;
            fetch('client_requests.php?action=list_client_request_layouts')
                .then(r => r.json())
                .then(data => {
                    if (!data.success || !data.layouts || data.layouts.length === 0) {
                        alert(data.message || 'No layouts found for Client Requests.');
                        return;
                    }
                    if (data.layouts.length === 1) {
                        openRequestPdfInNewTab(requestId, data.layouts[0]);
                    } else {
                        showLayoutModal(requestId, data.layouts);
                    }
                })
                .catch(err => {
                    console.error('Error fetching layout list:', err);
                    alert('An error occurred while trying to find layouts.');
                });
        });
    });
    function openRequestPdfInNewTab(requestId, layoutName) {
        fetch('documents/' + layoutName + '?_=' + Date.now())
            .then(response => {
                if (!response.ok) {
                    throw new Error('Layout file not found or not accessible: ' + layoutName);
                }
                return response.json();
            })
            .then(layoutData => {
                layoutData.type = 'client_request';
                layoutData.dialogData = {
                    request_id: requestId
                };
                if (!layoutData.orientation) {
                    layoutData.orientation = 'P';
                }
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
    function showLayoutModal(requestId, layouts) {
        const overlay = document.getElementById('printLayoutModal');
        const select = document.getElementById('cr-modal-select');
        const cancelBtn = document.getElementById('cr-modal-cancel');
        const okBtn = document.getElementById('cr-modal-ok');
        select.innerHTML = '';
        layouts.forEach(layout => {
            const option = document.createElement('option');
            option.value = layout;
            option.textContent = layout;
            select.appendChild(option);
        });
        overlay.style.display = 'flex';
        okBtn.onclick = () => { overlay.style.display = 'none'; openRequestPdfInNewTab(requestId, select.value); };
        cancelBtn.onclick = () => { overlay.style.display = 'none'; };
    }
    const convertModal = document.getElementById('convertModal');
    document.querySelectorAll('.convert-btn').forEach(button => {
        button.addEventListener('click', function() {
            const requestId = this.dataset.requestId;
            document.getElementById('modal_request_id').value = requestId;
            convertModal.style.display = 'flex';
        });
    });
    convertModal.querySelectorAll('.transaction-close-modal, .close-convert-modal').forEach(btn => {
        btn.addEventListener('click', () => {
            convertModal.style.display = 'none';
        });
    });
    window.addEventListener('click', function(e) {
        const printModal = document.getElementById('printLayoutModal');
        if (e.target === convertModal) {
            convertModal.style.display = 'none';
        }
        if (e.target === printModal) {
            printModal.style.display = 'none';
        }
    });
    document.getElementById('cr-modal-cancel').addEventListener('click', () => {
        document.getElementById('printLayoutModal').style.display = 'none';
    });
    document.querySelector('#printLayoutModal .transaction-close-modal').addEventListener('click', () => {
        document.getElementById('printLayoutModal').style.display = 'none';
    });
    const radios = convertModal.querySelectorAll('input[name="convert_to"]');
    const processOptions = document.getElementById('process-options');
    const invoiceOptions = document.getElementById('invoice-options');
    function toggleOptions() {
        if (document.querySelector('#convertModal input[name="convert_to"]:checked').value === 'process') {
            processOptions.style.display = 'block';
            invoiceOptions.style.display = 'none';
            processOptions.querySelectorAll('select, input').forEach(el => el.disabled = false);
            invoiceOptions.querySelectorAll('select, input').forEach(el => el.disabled = true);
        } else {
            processOptions.style.display = 'none';
            invoiceOptions.style.display = 'block';
            processOptions.querySelectorAll('select, input').forEach(el => el.disabled = true);
            invoiceOptions.querySelectorAll('select, input').forEach(el => el.disabled = false);
        }
    }
    radios.forEach(radio => radio.addEventListener('change', toggleOptions));
    toggleOptions();
});
</script>
<style>
.highlighted-row td {
background-color: #fff3cd !important;
}
.transaction-modal {
display: none;
position: fixed;
z-index: 1000;
left: 0; top: 0;
width: 100%; height: 100%;
overflow: auto;
background-color: rgba(0,0,0,0.4);
align-items: flex-start;
justify-content: center;
padding-top: 5%;
}
.transaction-modal-content {
background-color: #fefefe;
margin: 0;
padding: 20px;
border: 1px solid #888;
width: 50%;
border-radius: 4px;
position: relative;
max-width: 500px;
}
.transaction-close-modal {
color: #aaa;
float: right;
font-size: 28px;
font-weight: bold;
position: absolute;
right: 15px;
top: 10px;
cursor: pointer;
}
.transaction-close-modal:hover,
.transaction-close-modal:focus {
color: black;
text-decoration: none;
cursor: pointer;
}
.credit-button {
    background-color: var(--color-danger);
}
.credit-button:hover {
    background-color: var(--color-danger-hover);
}
</style>
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/model.css">
<?php require_once('components/footer.php'); ?>
