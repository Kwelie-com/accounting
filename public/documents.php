<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'documents.php');
require_once(CORE_PATH . 'audit_logs.php');

$userId = (int)($_SESSION['user_id'] ?? 0);
$canView = hasRole('documents_view');
$canAdd = hasRole('documents_add');
$canDelete = hasRole('documents_delete');

$curType = trim((string)($_GET['entity_type'] ?? ''));
$curId = trim((string)($_GET['entity_id'] ?? $_GET['id'] ?? ''));
$isEntityView = ($curType !== '' && $curId !== '' && in_array($curType, document_allowed_entity_types(), true));
$errors = [];
if ($isEntityView && !document_entity_exists($pdo, $curType, $curId)) {
    $errors[] = 'That ' . $curType . ' does not exist (it may have been deleted).';
    $isEntityView = false;
}
$entityViewUrl = $isEntityView
    ? 'documents.php?entity_type=' . urlencode($curType) . '&entity_id=' . urlencode($curId)
    : 'documents.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canView) {
        $_SESSION['error_message'] = 'Access denied. You do not have permission to manage documents.';
        header('Location: ' . $entityViewUrl);
        exit;
    }
    csrf_require($entityViewUrl);
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'unassign' && $canAdd) {
        $docId = (int)($_POST['document_id'] ?? 0);
        if (document_unassign($pdo, $docId)) {
            createAuditLog($pdo, $userId, 'document_unassign', 'document', $docId, 'Sent to inbox');
            $_SESSION['success_message'] = 'Document moved to the inbox.';
        } else {
            $_SESSION['error_message'] = 'Document not found.';
        }
    } elseif ($action === 'delete' && $canDelete) {
        $docId = (int)($_POST['document_id'] ?? 0);
        if (document_delete($pdo, $docId)) {
            createAuditLog($pdo, $userId, 'document_delete', 'document', $docId, 'Deleted document');
            $_SESSION['success_message'] = 'Document deleted.';
        } else {
            $_SESSION['error_message'] = 'Document not found.';
        }
    } else {
        $_SESSION['error_message'] = 'Invalid or unauthorized action.';
    }

    $back = 'documents.php';
    if ($action === 'delete') {
        $ctxType = trim((string)($_POST['ctx_entity_type'] ?? ''));
        $ctxId = trim((string)($_POST['ctx_entity_id'] ?? ''));
        if ($ctxType !== '' && $ctxId !== '' && in_array($ctxType, document_allowed_entity_types(), true)) {
            $back = 'documents.php?entity_type=' . urlencode($ctxType) . '&entity_id=' . urlencode($ctxId);
        }
    }
    header('Location: ' . $back);
    exit;
}

require_once('components/header.php');

if (!checkRole(['documents_view'])) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view documents.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Documents</h1>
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

$search = trim((string)($_GET['search'] ?? ''));
$startDate = trim((string)($_GET['start_date'] ?? ''));
$endDate = trim((string)($_GET['end_date'] ?? ''));

$allowedSort = ['original_name', 'file_size', 'created_at'];
$rawSortBy = (string)($_GET['sort_by'] ?? '');
$sortBy = in_array($rawSortBy, $allowedSort, true) ? $rawSortBy : 'created_at';
$sortOrder = (strtolower((string)($_GET['sort_order'] ?? '')) === 'asc') ? 'ASC' : 'DESC';

$pageSize = (int)($_GET['page_size'] ?? 20);
if (!in_array($pageSize, [5, 10, 20, 50, 100], true)) $pageSize = 20;
$page = max(1, (int)($_GET['page'] ?? 1));

$sqlWhere = ['is_deleted = 0'];
$sqlParams = [];
if ($isEntityView) {
    $sqlWhere[] = 'entity_type = :entity_type';
    $sqlWhere[] = 'entity_id = :entity_id';
    $sqlParams[':entity_type'] = $curType;
    $sqlParams[':entity_id'] = $curId;
} else {
    $sqlWhere[] = 'entity_type IS NULL';
}
if ($search !== '') {
    $sqlWhere[] = 'original_name LIKE :search';
    $sqlParams[':search'] = '%' . $search . '%';
}
if ($startDate !== '' && $endDate !== '') {
    $sqlWhere[] = 'date(created_at) BETWEEN :start_date AND :end_date';
    $sqlParams[':start_date'] = $startDate;
    $sqlParams[':end_date'] = $endDate;
}
$whereSQL = implode(' AND ', $sqlWhere);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM documents WHERE $whereSQL");
$countStmt->execute($sqlParams);
$totalRecords = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRecords / $pageSize));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $pageSize;

$dataStmt = $pdo->prepare("SELECT * FROM documents WHERE $whereSQL ORDER BY $sortBy $sortOrder LIMIT :limit OFFSET :offset");
foreach ($sqlParams as $k => $v) $dataStmt->bindValue($k, $v);
$dataStmt->bindValue(':limit', $pageSize, PDO::PARAM_INT);
$dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$dataStmt->execute();
$docs = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

$entityLabel = $isEntityView ? document_entity_label($pdo, $curType, $curId) : '';

$appliedFilters = [];
if ($search !== '') $appliedFilters[] = 'File: ' . htmlspecialchars($search);
if ($startDate !== '' && $endDate !== '') $appliedFilters[] = 'Date: ' . htmlspecialchars($startDate) . ' to ' . htmlspecialchars($endDate);

$docQuery = function (array $overrides = []) use ($curType, $curId): string {
    $state = [];
    if ($curType !== '' && $curId !== '') {
        $state['entity_type'] = $curType;
        $state['entity_id'] = $curId;
    }
    foreach (['search', 'start_date', 'end_date', 'sort_by', 'sort_order', 'page', 'page_size'] as $k) {
        if (isset($_GET[$k]) && $_GET[$k] !== '') $state[$k] = $_GET[$k];
    }
    foreach ($overrides as $k => $v) {
        if ($v === null) unset($state[$k]); else $state[$k] = $v;
    }
    $q = http_build_query($state);
    return $q === '' ? '' : '?' . $q;
};

$uploadUrl = $isEntityView
    ? 'upload_document.php?entity_type=' . urlencode($curType) . '&entity_id=' . urlencode($curId)
    : 'upload_document.php';
?>
<h1><?php echo $isEntityView ? 'Documents — ' . htmlspecialchars($entityLabel) : 'Document Inbox'; ?></h1>

<?php if (isset($_SESSION['success_message'])): ?>
<div class="alert success"><p><?php echo htmlspecialchars($_SESSION['success_message']); ?></p></div>
<?php unset($_SESSION['success_message']); endif; ?>

<?php if (isset($_SESSION['error_message'])): ?>
<div class="alert"><p><?php echo htmlspecialchars($_SESSION['error_message']); ?></p></div>
<?php unset($_SESSION['error_message']); endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?>
    <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="button-container">
    <?php if ($isEntityView): ?>
    <?php
        $entityListPages = [
            'transaction' => ['url' => 'transactions.php', 'label' => 'Transactions'],
            'journal_entry' => ['url' => 'journal_entries.php', 'label' => 'Journal Entries'],
            'account' => ['url' => 'accounts.php', 'label' => 'Accounts'],
        ];
        $backPage = $entityListPages[$curType] ?? ['url' => 'documents.php', 'label' => 'Inbox'];
    ?>
    <a href="<?php echo htmlspecialchars($backPage['url']); ?>" class="button">← Back to <?php echo htmlspecialchars($backPage['label']); ?></a>
    <?php endif; ?>
    <?php if ($canAdd): ?>
    <a href="<?php echo htmlspecialchars($uploadUrl); ?>" class="button">Upload Document</a>
    <?php endif; ?>
    <button type="button" class="button button-right" id="toggle-filters-button">Toggle Filters</button>
</div>

<form class="filter-form" method="GET" action="documents.php" id="filter-form">
    <?php if ($isEntityView): ?>
    <input type="hidden" name="entity_type" value="<?php echo htmlspecialchars($curType); ?>">
    <input type="hidden" name="entity_id" value="<?php echo htmlspecialchars($curId); ?>">
    <?php endif; ?>
    <div>
        <label for="search">File name:</label>
        <input type="text" name="search" id="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search file name…">
    </div>
    <div>
        <label for="start_date">From:</label>
        <input type="date" name="start_date" id="start_date" value="<?php echo htmlspecialchars($startDate); ?>">
    </div>
    <div>
        <label for="end_date">To:</label>
        <input type="date" name="end_date" id="end_date" value="<?php echo htmlspecialchars($endDate); ?>">
    </div>
    <div style="margin-top:10px;">
        <button type="submit" class="button">Filter</button>
        <a href="documents.php<?php echo $isEntityView ? '?entity_type=' . urlencode($curType) . '&entity_id=' . urlencode($curId) : ''; ?>" class="button">Reset</a>
    </div>
</form>

<div class="applied-filters">
    <?php if (!empty($appliedFilters)) { echo 'Applied Filters: ' . implode(', ', $appliedFilters); } else { echo 'No filters applied.'; } ?>
</div>

<div class="table-scroll">
<table>
    <thead>
    <tr>
        <?php
        $headers = [
            'original_name' => 'File',
            'file_size'     => 'Size',
            'created_at'    => 'Uploaded',
        ];
        foreach ($headers as $key => $label) {
            $currentSort = ($sortBy === $key) ? 'sort-' . strtolower($sortOrder) : '';
            echo '<th class="' . $currentSort . '" style="position:relative;">';
            echo '<a href="documents.php' . $docQuery(['sort_by' => $key, 'sort_order' => ($sortBy === $key && $sortOrder === 'ASC') ? 'desc' : 'asc', 'page' => 1]) . '">';
            echo htmlspecialchars($label);
            echo '</a>';
            echo '</th>';
        }
        ?>
        <th>Actions</th>
    </tr>
    </thead>
    <tbody>
    <?php if (empty($docs)): ?>
        <tr><td colspan="4" style="text-align:center; color: var(--color-muted);">
            <?php echo $isEntityView ? 'No documents attached to this ' . htmlspecialchars($curType) . ' yet.' : 'The inbox is empty — upload a document or assign one from here.'; ?>
        </td></tr>
    <?php else: ?>
        <?php foreach ($docs as $d): ?>
        <?php $docId = (int)$d['id']; ?>
        <tr>
            <td>
                <a href="document_view.php?id=<?php echo $docId; ?>" title="View / download">
                    <?php echo htmlspecialchars($d['original_name']); ?>
                </a>
                <?php if (!empty($d['notes'])): ?>
                    <div style="font-size:0.85em; color: var(--color-muted);"><?php echo htmlspecialchars($d['notes']); ?></div>
                <?php endif; ?>
            </td>
            <td><?php echo htmlspecialchars(document_format_size((int)$d['file_size'])); ?></td>
            <td><?php echo htmlspecialchars((string)($d['created_at'] ?? '')); ?></td>
            <td>
                <div class="button-container" style="flex-wrap:wrap;">
                    <a href="document_view.php?id=<?php echo $docId; ?>" class="button button-sm view-button" title="View / download">View</a>

                    <?php if ($canAdd && !$isEntityView): ?>
                    <a href="assign_document.php?document_id=<?php echo $docId; ?>" class="button button-sm"
                       onclick="openModal(); return false;"
                       hx-get="assign_document.php?document_id=<?php echo $docId; ?>" hx-target="#modal-host" hx-swap="innerHTML">Assign</a>
                    <?php endif; ?>

                    <?php if ($canAdd && $isEntityView): ?>
                    <form method="post" action="documents.php" style="display:inline;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="unassign">
                        <input type="hidden" name="document_id" value="<?php echo $docId; ?>">
                        <button type="submit" class="button-sm">Unassign</button>
                    </form>
                    <?php endif; ?>

                    <?php if ($canDelete): ?>
                    <form method="post" action="documents.php" style="display:inline;" onsubmit="return confirm('Delete this document? This cannot be undone.');">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="document_id" value="<?php echo $docId; ?>">
                        <?php if ($isEntityView): ?>
                        <input type="hidden" name="ctx_entity_type" value="<?php echo htmlspecialchars($curType); ?>">
                        <input type="hidden" name="ctx_entity_id" value="<?php echo htmlspecialchars($curId); ?>">
                        <?php endif; ?>
                        <button type="submit" class="delete-button button-sm">Delete</button>
                    </form>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
</table>
</div>

<div class="pagination-controls">
    <div class="pagination">
        <?php
        $range = 2;
        $start = max(1, $page - $range);
        $end   = min($totalPages, $page + $range);

        if ($page > 1) {
            echo '<a href="documents.php' . $docQuery(['page' => $page - 1]) . '">&laquo; Prev</a>';
        }
        if ($start > 1) {
            echo '<a href="documents.php' . $docQuery(['page' => 1]) . '">1</a>';
            if ($start > 2) {
                echo '<span>...</span>';
            }
        }
        for ($i = $start; $i <= $end; $i++) {
            if ($i == $page) {
                echo '<a href="documents.php' . $docQuery(['page' => $i]) . '" class="active">' . $i . '</a>';
            } else {
                echo '<a href="documents.php' . $docQuery(['page' => $i]) . '">' . $i . '</a>';
            }
        }
        if ($end < $totalPages) {
            if ($end < $totalPages - 1) {
                echo '<span>...</span>';
            }
            echo '<a href="documents.php' . $docQuery(['page' => $totalPages]) . '">' . $totalPages . '</a>';
        }
        if ($page < $totalPages) {
            echo '<a href="documents.php' . $docQuery(['page' => $page + 1]) . '">Next &raquo;</a>';
        }
        ?>
    </div>
    <form method="GET" action="documents.php" id="page_size_form">
        <?php
        $currentParams = [];
        if ($curType !== '' && $curId !== '') {
            $currentParams['entity_type'] = $curType;
            $currentParams['entity_id'] = $curId;
        }
        foreach (['search', 'start_date', 'end_date', 'sort_by', 'sort_order'] as $k) {
            if (isset($_GET[$k]) && $_GET[$k] !== '') $currentParams[$k] = $_GET[$k];
        }
        foreach ($currentParams as $key => $val) {
            echo '<input type="hidden" name="' . htmlspecialchars($key) . '" value="' . htmlspecialchars($val) . '">';
        }
        ?>
        <input type="hidden" name="page" value="1">
        <label for="page_size">Show
            <select id="page_size" name="page_size" onchange="document.getElementById('page_size_form').submit()" style="padding: 5px;">
                <?php foreach ([5, 10, 20, 50, 100] as $sz): ?>
                <option value="<?php echo $sz; ?>" <?php echo ($sz === $pageSize) ? 'selected' : ''; ?>><?php echo $sz; ?></option>
                <?php endforeach; ?>
            </select>
            results per page
        </label>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var toggleBtn = document.getElementById('toggle-filters-button');
    var filterForm = document.getElementById('filter-form');

    function setFilterFormDisplay(isVisible) {
        filterForm.style.display = isVisible ? 'block' : 'none';
        sessionStorage.setItem('documentsFilterFormVisible', isVisible ? 'true' : 'false');
    }

    function areFiltersApplied() {
        var fields = ['search', 'start_date', 'end_date'];
        for (var i = 0; i < fields.length; i++) {
            var el = document.getElementById(fields[i]);
            if (el && el.value && el.value.trim() !== '') return true;
        }
        return false;
    }

    var savedState = sessionStorage.getItem('documentsFilterFormVisible');
    if (savedState === null) {
        setFilterFormDisplay(areFiltersApplied());
    } else {
        setFilterFormDisplay(savedState === 'true');
    }

    if (toggleBtn && filterForm) {
        toggleBtn.addEventListener('click', function() {
            var currentlyVisible = (filterForm.style.display !== 'none' && filterForm.style.display !== '');
            setFilterFormDisplay(!currentlyVisible);
        });
    }
});
</script>

<div id="app-modal" class="app-modal">
    <div class="app-modal-content">
        <button type="button" class="app-modal-close" aria-label="Close">&times;</button>
        <div id="modal-host"></div>
    </div>
</div>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/modal.css?v=<?php echo filemtime(__DIR__ . '/css/modal.css'); ?>">
<script src="js/modal.js?v=<?php echo filemtime(__DIR__ . '/js/modal.js'); ?>" defer></script>
<script src="js/entity_picker.js" defer></script>
<?php require_once('components/footer.php'); ?>