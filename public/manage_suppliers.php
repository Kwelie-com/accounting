<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');
require_once('components/form_component.php');
$supplierConfig = require_once(CONFIG_PATH . 'supplier/config.php');

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['success_message'], $_SESSION['error_message'], $_SESSION['error_message_supplier']);
}
if (!$isHtmx) {
    require_once('components/header.php');
}

$errors = [];
$success = '';

if (!checkRole(['suppliers_view'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied to view suppliers.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $_SESSION['error_message'] = $_SESSION['error_message'] ?? 'Access denied to view suppliers.';
    header('Location: index.php');
    exit;
}

function restoreSuppliersStateFromSession(): array {
    if (!isset($_SESSION['manage_suppliers_state'])) {
        $_SESSION['manage_suppliers_state'] = [];
    }
    $merged = $_SESSION['manage_suppliers_state'];
    foreach ($_GET as $key => $value) {
        if ($value !== '') {
            $merged[$key] = $value;
        } else {
            unset($merged[$key]);
        }
    }
    $_SESSION['manage_suppliers_state'] = $merged;
    return $merged;
}

if (isset($_GET['reset_filters']) && $_GET['reset_filters'] === '1') {
    unset($_SESSION['manage_suppliers_state']);
    header('Location: manage_suppliers.php');
    exit;
}

$state = restoreSuppliersStateFromSession();
$_GET = $state;

$allowedPageSizes = [5, 10, 20, 50, 100];
$pageSize = isset($state['page_size']) && in_array((int)$state['page_size'], $allowedPageSizes)
    ? (int)$state['page_size'] : 20;
$page = isset($state['page']) && is_numeric($state['page']) && $state['page'] > 0 ? (int)$state['page'] : 1;
$sortBy = $state['sort_by'] ?? 'supplier_name';
$sortOrder = (isset($state['sort_order']) && strtolower($state['sort_order']) === 'desc') ? 'DESC' : 'ASC';
$allowedSortColumns = ['supplier_account_code', 'supplier_name', 'contact_person', 'email', 'phone', 'supplier_information', 'created_at'];
if (!in_array($sortBy, $allowedSortColumns)) {
    $sortBy = 'supplier_name';
}

$filters = [
    'page_size' => $pageSize,
    'sort_by' => $sortBy,
    'sort_order' => $sortOrder,
];

$appliedFilters = [];
if (!empty($state['supplier_account_code'])) {
    $filters['supplier_account_code'] = $state['supplier_account_code'];
    $appliedFilters[] = 'Supplier Code: ' . htmlspecialchars($state['supplier_account_code']);
}
if (!empty($state['supplier_name'])) {
    $filters['supplier_name'] = $state['supplier_name'];
    $appliedFilters[] = 'Supplier Name: ' . htmlspecialchars($state['supplier_name']);
}
if (!empty($state['email'])) {
    $filters['email'] = $state['email'];
    $appliedFilters[] = 'Email: ' . htmlspecialchars($state['email']);
}
if (!empty($state['phone'])) {
    $filters['phone'] = $state['phone'];
    $appliedFilters[] = 'Phone: ' . htmlspecialchars($state['phone']);
}
if (!empty($state['supplier_information_filter'])) {
    $filters['supplier_information'] = $state['supplier_information_filter'];
    $appliedFilters[] = 'Information: ' . htmlspecialchars($state['supplier_information_filter']);
}

$suppliersData = listSuppliers($pdo, $filters, $page, $pageSize);
$suppliers = $suppliersData['data'];
$totalRecords = $suppliersData['total_records'];
$totalPages = $suppliersData['total_pages'];

if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
if (isset($_SESSION['error_message_supplier'])) {
    $errors[] = $_SESSION['error_message_supplier'];
    unset($_SESSION['error_message_supplier']);
}

function buildSupplierQuery($params, $exclude = []) {
    foreach ($exclude as $key) {
        unset($params[$key]);
    }
    return http_build_query($params);
}

$highlightId = isset($_GET['highlight_id']) ? $_GET['highlight_id'] : null;
if ($highlightId === null && !empty($_SESSION['highlight_id'])) {
    $highlightId = $_SESSION['highlight_id'];
    unset($_SESSION['highlight_id']);
}
?>
<?php if (!$isHtmx): ?>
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
    .supplier-info-cell {
        position: relative;
    }
    .highlighted-row td {
        background-color: #fff3cd !important;
    }
</style>

<h1>Manage Suppliers</h1>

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

<div id="copied-popup-notify" class="copied-popup-notify">Supplier Information Copied!</div>
<div id="custom-tooltip-display" class="custom-tooltip"></div>

<div class="button-container">
    <?php if (hasRole('suppliers_add')): ?>
        <button type="button" class="button button-left" onclick="openModal()" hx-get="add_supplier.php" hx-target="#modal-host" hx-swap="innerHTML">Add New Supplier</button>
    <?php endif; ?>
    <button type="button" class="button button-right" id="toggle-filters-button">Toggle Filters</button>
</div>

<form class="filter-form" method="GET" action="manage_suppliers.php" id="filter-form" style="display:none;">
    <div>
        <label for="f_supplier_account_code">Supplier Code:</label>
        <input type="text" id="f_supplier_account_code" name="supplier_account_code" value="<?php echo htmlspecialchars($state['supplier_account_code'] ?? ''); ?>">
    </div>
    <div>
        <label for="f_supplier_name">Supplier Name:</label>
        <input type="text" id="f_supplier_name" name="supplier_name" value="<?php echo htmlspecialchars($state['supplier_name'] ?? ''); ?>">
    </div>
    <div>
        <label for="f_email">Email:</label>
        <input type="text" id="f_email" name="email" value="<?php echo htmlspecialchars($state['email'] ?? ''); ?>">
    </div>
    <div>
        <label for="f_phone">Phone:</label>
        <input type="text" id="f_phone" name="phone" value="<?php echo htmlspecialchars($state['phone'] ?? ''); ?>">
    </div>
    <div>
        <label for="f_supplier_information_filter">Information:</label>
        <input type="text" id="f_supplier_information_filter" name="supplier_information_filter" value="<?php echo htmlspecialchars($state['supplier_information_filter'] ?? ''); ?>">
    </div>
    <div style="margin-top: 10px;">
        <button type="submit" class="button">Filter</button>
        <a href="manage_suppliers.php?reset_filters=1" class="button">Reset</a>
    </div>
</form>

<div class="applied-filters">
    <?php echo !empty($appliedFilters) ? 'Applied Filters: ' . implode(', ', $appliedFilters) : 'No filters applied.'; ?>
</div>

<div id="app-modal" class="app-modal">
    <div class="app-modal-content">
        <button type="button" class="app-modal-close" aria-label="Close">&times;</button>
        <div id="modal-host"></div>
    </div>
</div>
<?php endif; ?>

<div id="suppliers-table-fragment" hx-get="manage_suppliers.php" hx-trigger="refresh" hx-target="this" hx-swap="innerHTML" hx-select="#suppliers-table-fragment">
<div class="table-scroll">
<table>
    <thead>
        <tr>
            <?php
            $headers = [
                'supplier_account_code' => 'Supplier Code',
                'supplier_name' => 'Name',
                'contact_person' => 'Contact',
                'email' => 'Email',
                'phone' => 'Phone',
                'supplier_information' => 'Information'
            ];
            foreach ($headers as $key => $label) {
                $currentSortClass = ($sortBy === $key) ? 'sort-' . strtolower($sortOrder) : '';
                echo '<th class="' . $currentSortClass . '">';
                echo '<a href="?' . buildSupplierQuery(array_merge($state, [
                    'sort_by' => $key,
                    'sort_order' => ($sortBy === $key && $sortOrder === 'ASC') ? 'desc' : 'asc',
                    'page' => 1
                ])) . '">';
                echo htmlspecialchars($label);
                echo '</a></th>';
            }
            ?>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($suppliers)): ?>
            <?php foreach ($suppliers as $supplier): ?>
                <?php $rowHighlightClass = ($highlightId !== null && (string)$supplier['id'] === (string)$highlightId) ? ' class="highlighted-row"' : ''; ?>
                <tr id="supplier-row-<?php echo $supplier['id']; ?>"<?php echo $rowHighlightClass; ?>>
                    <td><?php echo htmlspecialchars($supplier['supplier_account_code'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($supplier['supplier_name'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($supplier['contact_person'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($supplier['email'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($supplier['phone'] ?? ''); ?></td>
                    <td class="supplier-info-cell" data-tooltip-content="<?php echo htmlspecialchars($supplier['supplier_information'] ?? ''); ?>" style="max-width: 200px;">
                        <div class="info-cell-content">
                            <span class="info-text">
                                <?php
                                $fullInfo = $supplier['supplier_information'] ?? '';
                                $lines = explode("\n", $fullInfo);
                                echo htmlspecialchars(trim($lines[0]));
                                ?>
                            </span>
                            <?php if(!empty(trim($fullInfo))): ?>
                                <span class="copy-icon" title="Copy Information" data-clipboard-text="<?php echo htmlspecialchars($fullInfo); ?>">📋</span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td>
                        <a href="supplier_history.php?id=<?php echo $supplier['id']; ?>" class="button">History</a>
                        <?php if (hasRole('suppliers_edit')): ?>
                            <?php $editUrl = 'edit_supplier.php?id=' . (int)$supplier['id']; ?>
                            <a href="<?php echo htmlspecialchars($editUrl); ?>" class="button edit-button" onclick="openEditModal(event, '<?php echo htmlspecialchars($editUrl, ENT_QUOTES); ?>')">Edit</a>
                        <?php endif; ?>
                        <?php if (hasRole('suppliers_delete')): ?>
                            <form action="delete_supplier.php?id=<?php echo $supplier['id']; ?>" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this supplier? This may fail if transactions exist on their AP account.');">
                                <button type="submit" class="button delete-button">Delete</button>
                            </form>
                        <?php endif; ?>
                        <a href="supplier_statement.php?supplier_id=<?php echo $supplier['id']; ?>" class="button button-orange">Statement</a>
                        <?php if (hasRole('documents_view')): ?>
                        <a href="documents.php?entity_type=supplier&entity_id=<?php echo $supplier['id']; ?>" class="button">Documents</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="<?php echo count($headers) + 1; ?>">No suppliers found.</td></tr>
        <?php endif; ?>
    </tbody>
</table>
</div>
<?php if ($isHtmx && $highlightId !== null): ?>
<script>
(function(){var r=document.getElementById('supplier-row-'+<?php echo json_encode((string)$highlightId); ?>);if(r){r.scrollIntoView({behavior:'smooth',block:'center'});}})();
</script>
<?php endif; ?>
</div>

<?php if (!$isHtmx): ?>
<div class="pagination-controls">
    <div class="pagination">
        <?php
        if ($totalPages > 1) {
            $range = 2;
            if ($page > 1) {
                echo '<a href="?' . buildSupplierQuery(array_merge($state, ['page' => $page - 1])) . '">« Prev</a>';
            }
            $startRange = max(1, $page - $range);
            $endRange = min($totalPages, $page + $range);
            if ($startRange > 1) {
                echo '<a href="?' . buildSupplierQuery(array_merge($state, ['page' => 1])) . '">1</a>';
                if ($startRange > 2) echo '<span>...</span>';
            }
            for ($i = $startRange; $i <= $endRange; $i++) {
                $activeClass = ($i == $page) ? 'active' : '';
                echo '<a href="?' . buildSupplierQuery(array_merge($state, ['page' => $i])) . '" class="' . $activeClass . '">' . $i . '</a>';
            }
            if ($endRange < $totalPages) {
                if ($endRange < $totalPages - 1) echo '<span>...</span>';
                echo '<a href="?' . buildSupplierQuery(array_merge($state, ['page' => $totalPages])) . '">' . $totalPages . '</a>';
            }
            if ($page < $totalPages) {
                echo '<a href="?' . buildSupplierQuery(array_merge($state, ['page' => $page + 1])) . '">Next »</a>';
            }
        }
        ?>
    </div>
    <form method="GET" action="manage_suppliers.php" id="page_size_form_suppliers">
        <?php
        $currentParams = $state;
        unset($currentParams['page_size'], $currentParams['page']);
        foreach ($currentParams as $key => $val) {
            echo '<input type="hidden" name="' . htmlspecialchars($key) . '" value="' . htmlspecialchars($val) . '">';
        }
        ?>
        <input type="hidden" name="page" value="1">
        <label for="page_size_suppliers">Show
            <select id="page_size_suppliers" name="page_size" onchange="document.getElementById('page_size_form_suppliers').submit()" style="padding: 5px;">
                <?php foreach ($allowedPageSizes as $sz): ?>
                    <option value="<?php echo $sz; ?>" <?php echo ($sz == $pageSize) ? 'selected' : ''; ?>><?php echo $sz; ?></option>
                <?php endforeach; ?>
            </select>
            results per page
        </label>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const messageContainer = document.getElementById('message-container');
    if (messageContainer) {
        setTimeout(() => { messageContainer.style.display = 'none'; }, 7000);
        messageContainer.addEventListener('click', () => { messageContainer.style.display = 'none'; });
    }

    var toggleFiltersBtn = document.getElementById('toggle-filters-button');
    var filterForm = document.getElementById('filter-form');

    function setFilterFormDisplay(isVisible) {
        filterForm.style.display = isVisible ? 'block' : 'none';
        sessionStorage.setItem('supplierFilterFormVisible', isVisible ? 'true' : 'false');
    }

    function areFiltersAppliedSupplier() {
        var fields = ['f_supplier_account_code', 'f_supplier_name', 'f_email', 'f_phone', 'f_supplier_information_filter'];
        for (var i = 0; i < fields.length; i++) {
            var f = document.getElementById(fields[i]);
            if (f && (f.value || '').trim() !== '') return true;
        }
        return false;
    }

    var savedState = sessionStorage.getItem('supplierFilterFormVisible');
    if (savedState === null) {
        setFilterFormDisplay(areFiltersAppliedSupplier());
    } else {
        setFilterFormDisplay(savedState === 'true');
    }

    if (toggleFiltersBtn) {
        toggleFiltersBtn.addEventListener('click', function() {
            var currentlyVisible = (filterForm.style.display !== 'none' && filterForm.style.display !== '');
            setFilterFormDisplay(!currentlyVisible);
        });
    }

    const urlParams = new URLSearchParams(window.location.search);
    const highlightId = urlParams.get('highlight_id');
    if (highlightId) {
        const targetRow = document.getElementById('supplier-row-' + highlightId);
        if (targetRow) {
            targetRow.classList.add('highlighted-row');
            targetRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    bindSupplierRowInteractions();
});

function bindSupplierRowInteractions() {
    const tooltipElement = document.getElementById('custom-tooltip-display');
    if (!tooltipElement) { return; }
    document.querySelectorAll('.supplier-info-cell').forEach(cell => {
        cell.addEventListener('mouseenter', function(event) {
            const content = this.dataset.tooltipContent;
            if (content && content.trim() !== '') {
                tooltipElement.innerHTML = content.replace(/\n/g, '<br>');
                tooltipElement.style.visibility = 'visible';
                tooltipElement.style.opacity = '1';

                const rect = this.getBoundingClientRect();
                let top = rect.top + window.scrollY - tooltipElement.offsetHeight - 10;
                let left = rect.left + window.scrollX + (rect.width / 2) - (tooltipElement.offsetWidth / 2);

                if (top < window.scrollY) { top = rect.bottom + window.scrollY + 10; }
                if (left < window.scrollX) {
                    left = window.scrollX + 5;
                } else if (left + tooltipElement.offsetWidth > window.innerWidth + window.scrollX) {
                    left = window.innerWidth + window.scrollX - tooltipElement.offsetWidth - 5;
                }

                tooltipElement.style.top = top + 'px';
                tooltipElement.style.left = left + 'px';
            }
        });
        cell.addEventListener('mouseleave', function() {
            tooltipElement.style.visibility = 'hidden';
            tooltipElement.style.opacity = '0';
        });
    });

    document.querySelectorAll('.copy-icon').forEach(icon => {
        icon.addEventListener('click', function(event) {
            event.stopPropagation();
            const textToCopy = this.dataset.clipboardText;
            navigator.clipboard.writeText(textToCopy).then(function() {
                const popup = document.getElementById('copied-popup-notify');
                if (popup) {
                    popup.style.display = 'block';
                    setTimeout(() => { popup.style.display = 'none'; }, 2000);
                }
            }, function(err) {
                console.error('Could not copy text: ', err);
                alert('Failed to copy information.');
            });
        });
    });
}

document.addEventListener('htmx:afterSwap', function(e) {
    if (e.target && e.target.id === 'suppliers-table-fragment') {
        bindSupplierRowInteractions();
    }
});

document.addEventListener('refreshSuppliers', function () {
    if (window.htmx) {
        var el = document.getElementById('suppliers-table-fragment');
        if (el) { window.htmx.trigger(el, 'refresh'); }
    }
});

function openEditModal(event, url) {
  if (event && event.preventDefault) { event.preventDefault(); }
  if (typeof openModal === 'function') { openModal(); }
  if (window.htmx && window.htmx.ajax) {
    window.htmx.ajax('GET', url, { target: '#modal-host', swap: 'innerHTML' });
  }
}
</script>
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/modal.css?v=<?php echo filemtime(__DIR__ . '/css/modal.css'); ?>">
<script src="js/modal.js?v=<?php echo filemtime(__DIR__ . '/js/modal.js'); ?>" defer></script>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>