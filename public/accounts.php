<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'accounts.php');
require_once('components/account_functions.php');

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['success_message'], $_SESSION['error_message'], $_SESSION['import_message']);
}
if (!$isHtmx) {
    require_once('components/header.php');
}

$errors = [];

if (!checkRole(['accounts'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Manage Accounts</h1>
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

function renderTable($data, $columns, $actions = [], $moduleInfo = [], $highlightCode = null) {
    echo '<table>';
    echo '<thead><tr>';
    foreach ($columns as $column) {
        $header = $column['header'] ?? '';
        echo '<th>' . htmlspecialchars((string)$header) . '</th>';
    }
    echo '<th>Actions</th>';
    echo '</tr></thead>';
    echo '<tbody>';

    foreach ($data as $row) {
        $rowId = 'account-row-' . htmlspecialchars($row['code'] ?? '');

        $extraClass = '';
        if ($highlightCode !== null && isset($row['code']) && $row['code'] === $highlightCode) {
            $extraClass = 'highlighted-row';
        } elseif (!empty($row['row_class'])) {
            $extraClass = htmlspecialchars($row['row_class']);
        }

        echo '<tr id="' . $rowId . '"' . ($extraClass ? ' class="' . $extraClass . '"' : '') . '>';

        foreach ($columns as $column) {
            $cellData = $row[$column['field']] ?? '';

            if ($column['field'] === 'account_type') {
                $cellData = strtoupper($cellData);
            }
            if ($column['field'] === 'is_system') {
                $cellData = $cellData ? 'Yes' : 'No';
            }
            if ($column['field'] === 'parent') {
                $cellData = $cellData ?: '';
            }
            if ($column['field'] === 'name' && isset($row['depth'])) {
                $indent = str_repeat('&nbsp;&nbsp;&nbsp;', $row['depth']);
                $cellData = $indent . htmlspecialchars((string)$cellData);
            } else {
                $cellData = htmlspecialchars((string)$cellData);
            }
            echo '<td>' . $cellData . '</td>';
        }

echo '<td>';
$isSystemRow = isset($row['is_system']) && $row['is_system'];
foreach ($actions as $action) {
    if ($isSystemRow && empty($action['allow_system'])) {
        continue;
    }
    if (hasRole($action['required_role'])) {
        $actionFieldValue = isset($row[$action['field']]) ? urlencode($row[$action['field']]) : '';
        $labelKey = strtolower($action['label']);
        $param = $action['param'] ?? 'id';
        $sep = (strpos($action['url'], '?') !== false) ? '&' : '?';
        $actionUrl = $action['url'] . $sep . $param . '=' . $actionFieldValue;
        $onClick = '';
        if ($labelKey === 'edit') {
            $onClick = 'onclick="openEditModal(event, \'' . htmlspecialchars($actionUrl, ENT_QUOTES) . '\')"';
        } elseif ($labelKey === 'delete') {
            $onClick = 'onclick="storeScrollPosition()"';
        }
        echo '<a class="' . htmlspecialchars($action['class'] ?? 'button') . '" href="'
            . htmlspecialchars($actionUrl) . '" '
            . $onClick . '>'
            . htmlspecialchars($action['label'])
            . '</a> ';
    }
}
do_action('ACCOUNTS_ACTIONS_COLUMN', ['account' => $row]);
echo '</td>';
        echo '</tr>';
    }

    echo '</tbody>';
    echo '</table>';
}

$accounts = listAccounts($pdo);
if (empty($accounts)) {
    $_SESSION['error_message'] = 'No accounts found in the database.';
}

$accountTypeOrder = ['asset', 'liability', 'equity', 'revenue', 'expense'];

foreach ($accounts as &$acct) {
    switch (strtolower($acct['account_type'])) {
        case 'asset':
            $acct['row_class'] = 'account-asset';
            break;
        case 'liability':
            $acct['row_class'] = 'account-liability';
            break;
        case 'equity':
            $acct['row_class'] = 'account-equity';
            break;
        case 'revenue':
            $acct['row_class'] = 'account-revenue';
            break;
        case 'expense':
            $acct['row_class'] = 'account-expense';
            break;
        default:
            $acct['row_class'] = '';
            break;
    }
    $acct['is_system'] = isset($acct['is_system']) ? (int)$acct['is_system'] : 0;
    if (!empty($acct['parent']) && strtolower($acct['parent']) === 'n/a') {
        $acct['parent'] = null;
    }
}
unset($acct);

$groupedByType = [];
foreach ($accountTypeOrder as $type) {
    $groupedByType[$type] = array_filter($accounts, function($a) use ($type) {
        return strtolower($a['account_type']) === $type;
    });
    usort($groupedByType[$type], function($a, $b) {
        return strcmp($a['code'], $b['code']);
    });
}

$sortedAccounts = [];
foreach ($accountTypeOrder as $type) {
    $typeAccounts = array_values($groupedByType[$type]);
    $tree = buildAccountTree($typeAccounts, null);
    traverseAccountTree($tree, $sortedAccounts);
}

$columns = [
    ['header' => 'Code', 'field' => 'code'],
    ['header' => 'Name', 'field' => 'name'],
    ['header' => 'Description', 'field' => 'description'],
    ['header' => 'Account Type', 'field' => 'account_type'],
    ['header' => 'Parent', 'field' => 'parent']
];

$actions = [
    ['label' => 'Edit', 'url' => 'edit_account.php', 'field' => 'code', 'class' => 'button edit-button', 'required_role' => 'accounts_edit'],
    ['label' => 'Documents', 'url' => 'documents.php?entity_type=account', 'field' => 'code', 'param' => 'entity_id', 'allow_system' => true, 'class' => 'button', 'required_role' => 'documents_view'],
    ['label' => 'Delete', 'url' => 'delete_account.php', 'field' => 'code', 'class' => 'button delete-button', 'required_role' => 'accounts_delete']
];

$highlightCode = isset($_GET['highlight_code']) ? $_GET['highlight_code'] : null;
if ($highlightCode === null && !empty($_SESSION['highlight_code'])) {
    $highlightCode = $_SESSION['highlight_code'];
    unset($_SESSION['highlight_code']);
}
?>
<?php if (!$isHtmx): ?>
<h1>Manage Accounts</h1>
<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
            <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<div class="button-container">
    <?php if (hasRole('accounts_add')): ?>
        <button type="button" class="button" onclick="openModal()" hx-get="add_account.php" hx-target="#modal-host" hx-swap="innerHTML">Add New Account</button>
    <?php endif; ?>
    <?php if (hasRole('accounts_import')): ?>
        <a href="import_accounts.php" class="button">Import Accounts</a>
    <?php endif; ?>
    <?php if (hasRole('accounts_export')): ?>
        <a href="export_accounts.php" class="button">Export Accounts</a>
        <?php do_action('ACCOUNTS_PAGE_BUTTONS'); ?>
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

if (isset($_SESSION['import_message'])):
?>
    <div class="modal import-result">
        <span class="close-modal">&times;</span>
        <p><?php echo nl2br(htmlspecialchars($_SESSION['import_message'])); ?></p>
    </div>
<?php
unset($_SESSION['import_message']);
endif;
endif;
?>
<div id="accounts-table-fragment" hx-get="accounts.php" hx-trigger="refresh" hx-target="this" hx-swap="innerHTML" hx-select="#accounts-table-fragment">
<?php
if (!empty($sortedAccounts)) {
    echo '<div class="table-scroll">';
    renderTable($sortedAccounts, $columns, $actions, null, $highlightCode);
    echo '</div>';
} else {
    echo '<p>No accounts to display. Please add some accounts.</p>';
}
?>
<?php if ($isHtmx && $highlightCode !== null): ?>
<script>
(function(){var r=document.getElementById('account-row-'+<?php echo json_encode((string)$highlightCode); ?>);if(r){r.scrollIntoView({behavior:'smooth',block:'center'});}})();
</script>
<?php endif; ?>
</div>
<?php if (!$isHtmx): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const savedScroll = localStorage.getItem('accountScrollPos');
    if (savedScroll) {
        localStorage.removeItem('accountScrollPos');
        window.scrollTo(0, parseInt(savedScroll, 10));
    }
    if (urlParams.has('highlight_code')) {
        const code = urlParams.get('highlight_code');
        const targetRow = document.getElementById('account-row-' + code);
        if (targetRow) {
            targetRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
});
function storeScrollPosition() {
  localStorage.setItem('accountScrollPos', window.scrollY);
}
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
