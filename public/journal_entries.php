<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'journal_entries.php');
require_once(CORE_PATH . 'transactions.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'documents.php');

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['flash_message'], $_SESSION['error_message']);
}
$errors = [];
$success = [];

$userId = $_SESSION['user_id'] ?? 0;

function restoreJournalEntriesStateFromSession(): array {
    if (!isset($_SESSION['journal_entries_state'])) {
        $_SESSION['journal_entries_state'] = [];
    }
    $merged = $_SESSION['journal_entries_state'];
    foreach ($_GET as $key => $value) {
        if ($value !== '') {
            $merged[$key] = $value;
        } else {
            unset($merged[$key]);
        }
    }
    $_SESSION['journal_entries_state'] = $merged;
    return $merged;
}

function buildQuery($params, $exclude = []) {
    foreach ($exclude as $key) {
        unset($params[$key]);
    }
    return http_build_query($params);
}

if (isset($_GET['reset_filters']) && $_GET['reset_filters'] === '1') {
    unset($_SESSION['journal_entries_state']);
    header('Location: journal_entries.php');
    exit;
}

$state = restoreJournalEntriesStateFromSession();
$_GET = $state;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('journal_entries.php');
    if (isset($_POST['delete_journal_entry_id']) && hasRole('journal_entries_delete')) {
        $journalEntryId = (int)$_POST['delete_journal_entry_id'];
        if ($journalEntryId > 0) {
            $txList  = listTransactions($pdo, ['journal_entry_id' => $journalEntryId]);
            $activeTx = array_filter($txList['transactions'] ?? [], function ($t) {
                return isset($t['is_deleted']) && $t['is_deleted'] == 0;
            });
            if (count($activeTx) > 0) {
                $n   = count($activeTx);
                $msg = 'Cannot delete this journal entry: it still has ' . $n . ' active transaction'
                     . ($n === 1 ? '' : 's') . '. Delete the transaction' . ($n === 1 ? '' : 's')
                     . ' first (open the journal entry and remove each line), then retry deleting the journal entry.';
                $errors[] = $msg;
            } else {
                $result = deleteJournalEntry($pdo, $journalEntryId, $userId);
                if ($result) {
                    $success[] = 'Journal entry has been deleted successfully.';
                } else {
                    $errors[] = 'Cannot delete this journal entry: it is in a closed financial period or a closed VAT period, or it is a system-generated opening/closing entry.';
                }
            }
        }
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}

if (!checkRole(['journal_entries'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = 'Access denied. You do not have permission to view this page.';
    echo '<h1>Manage Journal Entries</h1>';
    if (!empty($errors)) {
        echo '<div class="alert">';
        foreach ($errors as $error) {
            echo '<p>' . htmlspecialchars($error) . '</p>';
        }
        echo '</div>';
    }
    require_once('components/footer.php');
    exit;
}

$filters = [];
$appliedFilters = [];

if (isset($state['id']) && $state['id'] !== '') {
    $filters['id'] = $state['id'];
    $appliedFilters[] = 'ID: ' . htmlspecialchars($state['id']);
}
if (isset($state['description']) && $state['description'] !== '') {
    $filters['description'] = $state['description'];
    $appliedFilters[] = 'Description: ' . htmlspecialchars($state['description']);
}
if (isset($state['start_date']) && isset($state['end_date']) && $state['start_date'] !== '' && $state['end_date'] !== '') {
    $filters['start_date'] = $state['start_date'];
    $filters['end_date']   = $state['end_date'];
    $appliedFilters[] = 'Date Range: ' . htmlspecialchars($state['start_date']) . ' to ' . htmlspecialchars($state['end_date']);
}
if (isset($state['financial_period_id']) && $state['financial_period_id'] !== '') {
    $filters['financial_period_id'] = $state['financial_period_id'];
    $appliedFilters[] = 'Financial Period: ' . htmlspecialchars($state['financial_period_id']);
}
if (isset($state['created_by']) && $state['created_by'] !== '') {
    $filters['created_by'] = $state['created_by'];
    $appliedFilters[] = 'Created By: ' . htmlspecialchars($state['created_by']);
}

$allowedSortColumns = ['id','description','date','financial_period_id','created_by'];
$sortBy    = $state['sort_by']    ?? 'date';
$sortOrder = (isset($state['sort_order']) && strtolower($state['sort_order']) === 'asc') ? 'ASC' : 'DESC';
if (!in_array($sortBy, $allowedSortColumns)) {
    $sortBy = 'date';
}

$allowedPageSizes = [5, 10, 20, 50, 100];
$pageSize = isset($state['page_size']) && in_array((int)$state['page_size'], $allowedPageSizes)
    ? (int)$state['page_size'] : 20;
if (!in_array($pageSize, $allowedPageSizes)) {
    $pageSize = 20;
}
$page = isset($state['page']) && is_numeric($state['page']) && $state['page'] > 0
    ? (int)$state['page'] : 1;

$sqlWhere   = ['is_deleted = 0'];
$sqlParams  = [];

if (isset($filters['id'])) {
    $sqlWhere[] = 'id = :id';
    $sqlParams[':id'] = $filters['id'];
}
if (isset($filters['description'])) {
    $sqlWhere[] = 'description LIKE :description';
    $sqlParams[':description'] = '%' . $filters['description'] . '%';
}
if (isset($filters['start_date']) && isset($filters['end_date'])) {
    $sqlWhere[] = 'date BETWEEN :start_date AND :end_date';
    $sqlParams[':start_date'] = $filters['start_date'];
    $sqlParams[':end_date']   = $filters['end_date'];
}
if (isset($filters['financial_period_id'])) {
    $sqlWhere[] = 'financial_period_id = :financial_period_id';
    $sqlParams[':financial_period_id'] = $filters['financial_period_id'];
}
if (isset($filters['created_by'])) {
    $sqlWhere[] = 'created_by = :created_by';
    $sqlParams[':created_by'] = $filters['created_by'];
}

$whereClause = '';
if (!empty($sqlWhere)) {
    $whereClause = 'WHERE ' . implode(' AND ', $sqlWhere);
}

$countSQL = "SELECT COUNT(*) FROM journal_entries $whereClause";
$countStmt= $pdo->prepare($countSQL);
foreach ($sqlParams as $k => $v) {
    $countStmt->bindValue($k, $v);
}
$countStmt->execute();
$totalRecords = $countStmt->fetchColumn();
$totalPages   = ceil($totalRecords / $pageSize);

$orderSQL = "ORDER BY $sortBy $sortOrder";
$offset   = ($page - 1) * $pageSize;
$limitSQL = "LIMIT :limit OFFSET :offset";

$dataSQL = "SELECT * FROM journal_entries $whereClause $orderSQL $limitSQL";
$dataStmt = $pdo->prepare($dataSQL);
foreach ($sqlParams as $k => $v) {
    $dataStmt->bindValue($k, $v);
}
$dataStmt->bindValue(':limit', (int)$pageSize, PDO::PARAM_INT);
$dataStmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
$dataStmt->execute();
$journalEntries = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<?php if (!$isHtmx): ?>

<h1>Manage Journal Entries</h1>
<?php
if (!empty($errors)) {
    echo '<div class="alert">';
    foreach ($errors as $error) {
        echo '<p>' . htmlspecialchars($error) . '</p>';
    }
    echo '</div>';
}
if (!empty($success)) {
    echo '<div class="success">';
    foreach ($success as $msg) {
        echo '<p>' . htmlspecialchars($msg) . '</p>';
    }
    echo '</div>';
}
?>
<div class="button-container">
    <?php if (hasRole('journal_entries_add')): ?>
        <button type="button" class="button" onclick="openModal()" hx-get="add_journal_entry.php" hx-target="#modal-host" hx-swap="innerHTML">Add Journal Entry</button>
    <?php endif; ?>

    <button type="button" class="button button-right" id="toggle-filters-button">Toggle Filters</button>
</div>

<form class="filter-form" method="GET" action="journal_entries.php" id="filter-form"
      hx-get="journal_entries.php" hx-target="#journal-entries-table-fragment" hx-swap="innerHTML" hx-select="#journal-entries-table-fragment">
    <div>
        <label for="id">ID:</label>
        <input type="number" name="id" id="id"
               value="<?php echo htmlspecialchars($state['id'] ?? ''); ?>">
    </div>
    <div>
        <label for="description">Description:</label>
        <input type="text" name="description" id="description"
               value="<?php echo htmlspecialchars($state['description'] ?? ''); ?>">
    </div>
    <div>
        <label for="start_date">Start Date:</label>
        <input type="date" name="start_date" id="start_date"
               value="<?php echo htmlspecialchars($state['start_date'] ?? ''); ?>">
    </div>
    <div>
        <label for="end_date">End Date:</label>
        <input type="date" name="end_date" id="end_date"
               value="<?php echo htmlspecialchars($state['end_date'] ?? ''); ?>">
    </div>
    <div>
        <label for="financial_period_id">Financial Period:</label>
        <input type="number" name="financial_period_id" id="financial_period_id"
               value="<?php echo htmlspecialchars($state['financial_period_id'] ?? ''); ?>">
    </div>
    <div>
        <label for="created_by">Created By (User ID):</label>
        <input type="number" name="created_by" id="created_by"
               value="<?php echo htmlspecialchars($state['created_by'] ?? ''); ?>">
    </div>
    <div style="margin-top: 10px;">
        <button type="submit" class="button">Filter</button>
        <a href="journal_entries.php?reset_filters=1" class="button">Reset</a>
    </div>
</form>
<?php endif; ?>

<div id="journal-entries-table-fragment" hx-boost="true" hx-target="#journal-entries-table-fragment" hx-swap="innerHTML" hx-select="#journal-entries-table-fragment">
<?php
if ($isHtmx && (!empty($errors) || !empty($success))) {
    if (!empty($errors)) {
        echo '<div class="alert">';
        foreach ($errors as $error) {
            echo '<p>' . htmlspecialchars($error) . '</p>';
        }
        echo '</div>';
    }
    if (!empty($success)) {
        echo '<div class="success">';
        foreach ($success as $msg) {
            echo '<p>' . htmlspecialchars($msg) . '</p>';
        }
        echo '</div>';
    }
}
?>
<div class="applied-filters">
    <?php
    if (!empty($appliedFilters)) {
        echo 'Applied Filters: ' . implode(', ', $appliedFilters);
    } else {
        echo 'No filters applied.';
    }
    ?>
</div>

<div class="table-scroll">
<table>
    <thead>
    <tr>
        <?php
        $headers = [
            'id'                  => 'ID',
            'description'         => 'Description',
            'date'                => 'Date',
            'financial_period_id' => 'Financial Period',
            'created_by'          => 'Created By'
        ];
        foreach ($headers as $key => $label) {
            $currentSort = ($sortBy === $key) ? 'sort-' . strtolower($sortOrder) : '';
            echo '<th class="' . $currentSort . '" style="position:relative;">';
            echo '<a href="?' . buildQuery(array_merge($state, [
                'sort_by' => $key,
                'sort_order' => ($sortBy === $key && $sortOrder === 'ASC') ? 'desc' : 'asc',
                'page' => 1
            ])) . '">';
            echo htmlspecialchars($label);
            echo '</a>';
            echo '</th>';
        }
        ?>
        <th>Actions</th>
    </tr>
    </thead>
    <tbody>
    <?php if (!empty($journalEntries)): ?>
        <?php foreach ($journalEntries as $entry): ?>
            <tr>
                <td><?php echo htmlspecialchars($entry['id']); ?></td>
                <td>
                    <?php echo htmlspecialchars($entry['description']); ?>
                    <?php if (!empty($entry['is_closing'])): ?>
                        <span class="badge badge-closing" style="margin-left:5px;">CLOSING</span>
                    <?php endif; ?>
                    <?php if (!empty($entry['is_opening'])): ?>
                        <span class="badge badge-opening" style="margin-left:5px;">OPENING</span>
                    <?php endif; ?>
                </td>
                <td><?php echo htmlspecialchars($entry['date']); ?></td>
                <td><?php echo htmlspecialchars($entry['financial_period_id']); ?></td>
                <td><?php echo htmlspecialchars($entry['created_by']); ?></td>
<td hx-boost="false">
    <?php ?>
    <?php if (hasRole('journal_entries_update')): ?>
        <a href="edit_journal_entry.php?id=<?php echo htmlspecialchars($entry['id']); ?>" class="button edit-button">Edit</a>
    <?php endif; ?>

    <?php if (hasRole('documents_view')): ?>
        <?php $docEntityType = document_entity_type_for_je($pdo, $entry); ?>
        <a href="documents.php?entity_type=<?php echo htmlspecialchars($docEntityType); ?>&entity_id=<?php echo htmlspecialchars($entry['id']); ?>" class="button">Documents</a>
    <?php endif; ?>

    <?php
    $hookHandled = do_action('JOURNAL_ENTRIES_ACTIONS_COLUMN', ['entry' => $entry]);

    if (!$hookHandled) {
        $periodClosed = isFinancialPeriodClosed($pdo, (int)$entry['financial_period_id']);
        $vatClosed    = isDateInClosedVATPeriod($pdo, $entry['date']);
        $isSystemJE = !empty($entry['is_closing']) || !empty($entry['is_opening']) || (int)$entry['module_id'] === -1;
        if (hasRole('journal_entries_delete') && !$isSystemJE && !$periodClosed && !$vatClosed) {
    ?>
            <form action="journal_entries.php" method="POST" style="display:inline;"
                hx-post="journal_entries.php" hx-target="#journal-entries-table-fragment" hx-swap="innerHTML" hx-select="#journal-entries-table-fragment"
                hx-confirm="Are you sure you want to delete this journal entry?">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="delete_journal_entry_id" value="<?php echo htmlspecialchars($entry['id']); ?>">
                <button type="submit" class="button delete-button">Delete</button>
            </form>
    <?php
        }
    }
    ?>
    <?php ?>
</td>
            </tr>
        <?php endforeach; ?>
    <?php else: ?>
        <tr><td colspan="6">No journal entries found.</td></tr>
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
            echo '<a href="?' . buildQuery(array_merge($state, ['page' => $page - 1])) . '">&laquo; Prev</a>';
        }
        if ($start > 1) {
            echo '<a href="?' . buildQuery(array_merge($state, ['page' => 1])) . '">1</a>';
            if ($start > 2) {
                echo '<span>...</span>';
            }
        }
        for ($i = $start; $i <= $end; $i++) {
            if ($i == $page) {
                echo '<a href="?' . buildQuery(array_merge($state, ['page' => $i])) . '" class="active">' . $i . '</a>';
            } else {
                echo '<a href="?' . buildQuery(array_merge($state, ['page' => $i])) . '">' . $i . '</a>';
            }
        }
        if ($end < $totalPages) {
            if ($end < $totalPages - 1) {
                echo '<span>...</span>';
            }
            echo '<a href="?' . buildQuery(array_merge($state, ['page' => $totalPages])) . '">' . $totalPages . '</a>';
        }
        if ($page < $totalPages) {
            echo '<a href="?' . buildQuery(array_merge($state, ['page' => $page + 1])) . '">Next &raquo;</a>';
        }
        ?>
    </div>
    <form method="GET" action="journal_entries.php" id="page_size_form">
        <?php
        $currentParams = $state;
        unset($currentParams['page_size'], $currentParams['page']);
        foreach ($currentParams as $key => $val) {
            echo '<input type="hidden" name="' . htmlspecialchars($key) . '" value="' . htmlspecialchars($val) . '">';
        }
        ?>
        <input type="hidden" name="page" value="1">
        <label for="page_size">Show
            <select id="page_size" name="page_size" onchange="document.getElementById('page_size_form').submit()" style="padding: 5px;">
                <?php
                foreach ([5, 10, 20, 50, 100] as $sz) {
                    $selected = ($sz === $pageSize) ? 'selected' : '';
                    echo '<option value="' . $sz . '" ' . $selected . '>' . $sz . '</option>';
                }
                ?>
            </select>
            results per page
        </label>
    </form>
</div>
</div>
<?php if (!$isHtmx): ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var toggleBtn = document.getElementById('toggle-filters-button');
    var filterForm = document.getElementById('filter-form');

    function setFilterFormDisplay(isVisible) {
        filterForm.style.display = isVisible ? 'block' : 'none';
        sessionStorage.setItem('journalEntriesFilterFormVisible', isVisible ? 'true' : 'false');
    }

    function areFiltersApplied() {
        var fields = ['id','description','start_date','end_date','financial_period_id','created_by'];
        for (var i=0; i<fields.length; i++){
            var el = document.getElementById(fields[i]);
            if(el && el.value && el.value.trim() !== '') {
                return true;
            }
        }
        return false;
    }

    var savedState = sessionStorage.getItem('journalEntriesFilterFormVisible');
    if (savedState === null) {
        if (areFiltersApplied()) {
            setFilterFormDisplay(true);
        } else {
            setFilterFormDisplay(false);
        }
    } else {
        setFilterFormDisplay(savedState === 'true');
    }

    if(toggleBtn && filterForm) {
        toggleBtn.addEventListener('click', function() {
            var currentlyVisible = (filterForm.style.display !== 'none' && filterForm.style.display !== '');
            setFilterFormDisplay(!currentlyVisible);
        });
    }

    if (sessionStorage.getItem('journalEntriesScrollPosition')) {
        window.scrollTo(0, parseInt(sessionStorage.getItem('journalEntriesScrollPosition'), 10));
    }
    window.addEventListener('scroll', function() {
        sessionStorage.setItem('journalEntriesScrollPosition', window.scrollY);
    });
});
</script>
<style>
.highlighted-row td {
    background-color: #fff3cd !important;
}
</style>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<div id="app-modal" class="app-modal">
    <div class="app-modal-content">
        <button type="button" class="app-modal-close" aria-label="Close">&times;</button>
        <div id="modal-host"></div>
    </div>
</div>
<link rel="stylesheet" href="css/modal.css?v=<?php echo filemtime(__DIR__ . '/css/modal.css'); ?>">
<script src="js/modal.js?v=<?php echo filemtime(__DIR__ . '/js/modal.js'); ?>" defer></script>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>
