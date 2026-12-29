<?php

if (isset($_GET['action']) && $_GET['action'] === 'list_client_process_layouts') {
    header('Content-Type: application/json; charset=utf-8');
    require_once(__DIR__ . '/components/auth.php');
    $layoutsDir = __DIR__ . '/documents';
    function findClientProcessLayouts($dir) {
        $results = [];
        if (!is_dir($dir)) {
            return $results;
        }
        $files = scandir($dir);
        foreach ($files as $f) {
            if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'layout') {
                $fullPath = $dir . '/' . $f;
                $jsonData = @json_decode(file_get_contents($fullPath), true);
                if (is_array($jsonData) && isset($jsonData['type']) && $jsonData['type'] === 'client_process') {
                    $results[] = $f;
                }
            }
        }
        return $results;
    }
    $cpLayouts = findClientProcessLayouts($layoutsDir);
    if (count($cpLayouts) === 0) {
        echo json_encode(['success' => false, 'message' => 'No layouts found for Client Processes.']);
        exit;
    }
    echo json_encode(['success' => true, 'layouts' => $cpLayouts]);
    exit;
}


require_once('components/auth.php');
require_once(CORE_PATH . 'core_clients.php');

$errors = [];
$success = '';

if (!checkRole(['client_processes_view'])) {
    $_SESSION['error_message'] = $_SESSION['error_message'] ?? 'Access denied to view client processes.';
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'delete_process' && checkRole(['client_processes_delete'])) {
        $processId = filter_input(INPUT_POST, 'process_id', FILTER_VALIDATE_INT);
        if ($processId) {
            $result = deleteClientProcess($pdo, $processId, $_SESSION['user_id']);
            $_SESSION[$result['success'] ? 'success_message' : 'error_message_process'] = $result['message'];
        } else {
            $_SESSION['error_message_process'] = 'Invalid process ID for deletion.';
        }
        header('Location: client_processes.php');
        exit;
    }
    elseif ($_POST['action'] === 'convert_to_invoice' && checkRole(['client_processes_convert'])) {
        $processId = filter_input(INPUT_POST, 'process_id', FILTER_VALIDATE_INT);
        $process = getClientProcess($pdo, $processId);

        if (!$process) {
            $_SESSION['error_message_process'] = 'Process document not found for conversion.';
            header('Location: client_processes.php');
            exit;
        }

        $conversionDate = date('Y-m-d');
        $invoiceWillHaveVat = false;
        $originalRequest = null;

        if (!empty($process['client_request_id'])) {
            $originalRequest = getClientRequest($pdo, $process['client_request_id']);
            if ($originalRequest && isset($originalRequest['vat_total']) && floatval($originalRequest['vat_total']) > 0) {
                $invoiceWillHaveVat = true;
            }
        }

        if (!getFinancialPeriodIdByDate($pdo, $conversionDate)) {
            $_SESSION['error_message_process'] = "Cannot convert: Today's date ({$conversionDate}) is not in an open financial period.";
            header('Location: client_processes.php?highlight_id=' . $processId);
            exit;
        }

        if ($invoiceWillHaveVat && !isDateInOpenVATPeriod($pdo, $conversionDate)) {
            $_SESSION['error_message_process'] = "Cannot convert: Today's date ({$conversionDate}) is not in an open VAT period, which is required for documents with VAT.";
            header('Location: client_processes.php?highlight_id=' . $processId);
            exit;
        }

        if ($originalRequest && ($originalRequest['document_type'] === 'quote' || $originalRequest['document_type'] === 'pro_forma')) {
            $data = [
                'client_id' => $process['client_id'],
                'client_request_id' => $process['client_request_id'],
                'client_process_id' => $processId,
                'date' => $conversionDate,
                'due_date' => date('Y-m-d', strtotime('+30 days')),
                'attention_name' => $process['attention_name'],
                'attention_number' => $process['attention_number'],
                'notes' => $process['notes'],
                'order_number' => $process['order_number'],
                'supplier_number' => $process['supplier_number'],
                'items' => $originalRequest['items']
            ];
            $result = createClientInvoice($pdo, $data, $_SESSION['user_id']);
            if ($result['success']) {
                $_SESSION['success_message'] = $result['message'];
                header('Location: client_invoices.php?highlight_id=' . $result['id']);
            } else {
                $_SESSION['error_message_process'] = $result['message'];
                header('Location: client_processes.php?highlight_id=' . $processId);
            }
            exit;
        } else {
            header('Location: add_invoice.php?from_process_id=' . $processId);
            exit;
        }
    }
}
require_once('components/header.php');
require_once('components/form_component.php');
$clientConfig = require_once(CONFIG_PATH . 'client/config.php');

function restoreClientProcessesStateFromSession(): array {
    $sessionStateKey = 'client_processes_state';
    $effectiveState = $_SESSION[$sessionStateKey] ?? [];
    $allPossibleKeys = [
        'page_size', 'page', 'sort_by', 'sort_order',
        'process_number', 'client_account_code', 'document_type_filter',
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
    unset($_SESSION['client_processes_state']);
    header('Location: client_processes.php');
    exit;
}

$state = restoreClientProcessesStateFromSession();
$allowedPageSizes = [5, 10, 20, 50, 100];
$pageSize = isset($state['page_size']) && in_array((int)$state['page_size'], $allowedPageSizes) ? (int)$state['page_size'] : 20;
$page = isset($state['page']) && is_numeric($state['page']) && $state['page'] > 0 ? (int)$state['page'] : 1;
$sortBy = $state['sort_by'] ?? 'date';
$sortOrder = (isset($state['sort_order']) && strtoupper($state['sort_order']) === 'ASC') ? 'ASC' : 'DESC';
$allowedSortColumns = ['process_number', 'client_name', 'document_type', 'date', 'status'];
if (!in_array($sortBy, $allowedSortColumns)) {
    $sortBy = 'date';
}

$filters = [
    'sort_by' => $sortBy,
    'sort_order' => $sortOrder,
];
$appliedFilters = [];

$processesData = listClientProcesses($pdo, $filters, $page, $pageSize);
$processes = $processesData['data'];
$totalRecords = $processesData['total_records'];
$totalPages = $processesData['total_pages'];

if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message_process'])) {
    $errors[] = $_SESSION['error_message_process'];
    unset($_SESSION['error_message_process']);
}

function buildClientProcessQuery($params) {
    return http_build_query($params);
}
?>
<h1>Client Processes (Job Cards, Delivery Notes)</h1>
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
    <?php if (hasRole('client_processes_add')): ?>
    <a href="add_process_document.php?type=job_card" class="button button-left">Add Job Card</a>
    <a href="add_process_document.php?type=delivery_note" class="button button-left">Add Delivery Note</a>
    <?php endif; ?>
    <button type="button" class="button button-right" id="toggle-filters-button-processes">Toggle Filters</button>
</div>
<form class="filter-form" method="GET" action="client_processes.php" id="filter-form-processes" style="display:none;">
    <div style="margin-top: 10px;">
        <button type="submit" class="button">Filter</button>
        <a href="client_processes.php?reset_filters=1" class="button">Reset</a>
    </div>
</form>
<div class="applied-filters">
    <?php echo !empty($appliedFilters) ? 'Applied Filters: ' . implode(', ', $appliedFilters) : 'No filters applied.'; ?>
</div>
<div class="table-scroll">
<table>
    <thead>
        <tr>
            <th>Process Number</th>
            <th>Type</th>
            <th>Client</th>
            <th>Original Request</th>
            <th>Date</th>
            <th>Status</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($processes)): ?>
        <?php foreach ($processes as $process): ?>
        <tr id="process-row-<?php echo $process['id']; ?>">
            <td><?php echo htmlspecialchars($process['process_number']); ?></td>
            <td><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $process['document_type']))); ?></td>
            <td><?php echo htmlspecialchars($process['client_name'] . ' (' . $process['client_account_code'] . ')'); ?></td>
            <td>
                <?php if (!empty($process['client_request_id']) && !empty($process['request_number'])): ?>
                <a href="client_requests.php?highlight_id=<?php echo $process['client_request_id']; ?>"><?php echo htmlspecialchars($process['request_number']); ?></a>
                <?php else: ?>
                <span style="color: #888;">Manual</span>
                <?php endif; ?>
            </td>
            <td><?php echo htmlspecialchars($process['date']); ?></td>
            <td><?php echo htmlspecialchars(ucfirst($process['status'])); ?></td>
            <td>
                <?php if (hasRole('client_processes_delete') && ($process['status'] === 'draft' || $process['status'] === 'active')): ?>
                <form action="client_processes.php" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this process document?');">
                    <input type="hidden" name="action" value="delete_process">
                    <input type="hidden" name="process_id" value="<?php echo $process['id']; ?>">
                    <button type="submit" class="button delete-button">Delete</button>
                </form>
                <?php endif; ?>
                <?php if (hasRole('client_processes_convert') && ($process['status'] === 'draft' || $process['status'] === 'active')): ?>
                <form action="client_processes.php" method="POST" style="display:inline;">
                    <input type="hidden" name="action" value="convert_to_invoice">
                    <input type="hidden" name="process_id" value="<?php echo $process['id']; ?>">
                    <button type="submit" class="button">Convert to Invoice</button>
                </form>
                <?php endif; ?>
                <button type="button" class="button print-process-btn" data-process-id="<?php echo $process['id']; ?>">Print</button>
                <?php if (hasRole('documents_view')): ?>
                <a href="documents.php?entity_type=client_process&entity_id=<?php echo $process['id']; ?>" class="button">Documents</a>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php else: ?>
        <tr><td colspan="7">No client processes found.</td></tr>
        <?php endif; ?>
    </tbody>
</table>
</div>
<div class="pagination-controls">
</div>
<div id="printProcessLayoutModal" class="transaction-modal">
    <div class="transaction-modal-content form-container">
        <span class="transaction-close-modal">×</span>
        <h2>Select a Layout</h2>
        <div id="cp-modal-error" style="color: red; font-weight: bold; display:none;"></div>
        <select id="cp-modal-select" style="width:100%; margin-bottom:15px;"></select>
        <div class="button-group" style="justify-content: flex-end;">
            <button type="button" id="cp-modal-cancel" class="button">Cancel</button>
            <button type="button" id="cp-modal-ok" class="button button-orange">OK</button>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const messageContainer = document.getElementById('message-container');
    if (messageContainer) {
        setTimeout(() => { messageContainer.style.display = 'none'; }, 7000);
        messageContainer.addEventListener('click', () => {
            messageContainer.style.display = 'none';
        });
    }
    const toggleFiltersBtn = document.getElementById('toggle-filters-button-processes');
    const filterForm = document.getElementById('filter-form-processes');
    if (toggleFiltersBtn) {
        toggleFiltersBtn.addEventListener('click', () => {
            filterForm.style.display = filterForm.style.display === 'none' ? 'block' : 'none';
        });
    }
    const urlParams = new URLSearchParams(window.location.search);
    const highlightId = urlParams.get('highlight_id');
    if (highlightId) {
        const targetRow = document.getElementById('process-row-' + highlightId);
        if (targetRow) {
            targetRow.classList.add('highlighted-row');
            targetRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
    document.querySelectorAll('.print-process-btn').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const processId = this.dataset.processId;
            fetch('client_processes.php?action=list_client_process_layouts')
                .then(r => r.json())
                .then(data => {
                    if (!data.success || !data.layouts || data.layouts.length === 0) {
                        alert(data.message || 'No layouts found for Client Processes.');
                        return;
                    }
                    if (data.layouts.length === 1) {
                        openProcessPdfInNewTab(processId, data.layouts[0]);
                    } else {
                        showProcessLayoutModal(processId, data.layouts);
                    }
                })
                .catch(err => {
                    console.error('Error fetching layout list:', err);
                    alert('An error occurred while trying to find layouts.');
                });
        });
    });
    function openProcessPdfInNewTab(processId, layoutName) {
        fetch('documents/' + layoutName + '?_=' + Date.now())
            .then(response => {
                if (!response.ok) {
                    throw new Error('Layout file not found or not accessible: ' + layoutName);
                }
                return response.json();
            })
            .then(layoutData => {
                layoutData.type = 'client_process';
                layoutData.dialogData = {
                    process_id: processId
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
    function showProcessLayoutModal(processId, layouts) {
        const overlay = document.getElementById('printProcessLayoutModal');
        const select = document.getElementById('cp-modal-select');
        const cancelBtn = document.getElementById('cp-modal-cancel');
        const okBtn = document.getElementById('cp-modal-ok');
        select.innerHTML = '';
        layouts.forEach(layout => {
            const option = document.createElement('option');
            option.value = layout;
            option.textContent = layout;
            select.appendChild(option);
        });
        overlay.style.display = 'flex';
        okBtn.onclick = () => { overlay.style.display = 'none'; openProcessPdfInNewTab(processId, select.value); };
        cancelBtn.onclick = () => { overlay.style.display = 'none'; };
    }
    document.querySelectorAll('.transaction-modal .transaction-close-modal, .transaction-modal .close-modal').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.target.closest('.transaction-modal').style.display = 'none';
        });
    });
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
</style>
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/model.css">
<?php require_once('components/footer.php'); ?>
