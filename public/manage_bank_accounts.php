<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'accounts.php');
$bankModuleConfig   = require_once(MODULES_PATH . 'Bank/config.php');

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['success_message'], $_SESSION['error_message']);
}
$bankAccountParent = $bankModuleConfig['bank_account_parent'] ?? '1130';

$errors = [];
$success = '';

if (!checkRole(['bank_accounts'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $_SESSION['error_message'] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    header('Location: manage_bank_accounts.php');
    exit;
}

$highlightCode = isset($_GET['highlight_code']) ? $_GET['highlight_code'] : null;
if ($highlightCode === null && !empty($_SESSION['highlight_code'])) {
    $highlightCode = $_SESSION['highlight_code'];
    unset($_SESSION['highlight_code']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_account'])) {
    if (!checkRole(['bank_accounts_delete'])) {
        $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to delete bank accounts.';
    } else {
        $code = trim($_POST['delete_account']);
        $account = getAccount($pdo, $code);
        if (!$account) {
            $errors[] = "Bank account not found.";
        } else {
            $hasTransactions = checkIfAccountHasTransactions($pdo, $code);
            if ($hasTransactions) {
                $errors[] = "Cannot delete bank account [$code] {$account['name']} because it has associated transactions.";
            } else {
                $deleted = deleteAccount($pdo, $code, $_SESSION['user_id']);
                if ($deleted) {
                    $success = "Bank account [$code] has been successfully deleted.";
                } else {
                    $errors[] = "Failed to delete bank account [$code]. Please try again.";
                }
            }
        }
    }
}
if (!$isHtmx) {
    require_once('components/header.php');
}

function getDescendantAccounts(PDO $pdo, $parentCode) {
    $accounts = [];
    $stmt = $pdo->prepare("SELECT * FROM accounts WHERE parent = :parent");
    $stmt->execute([':parent' => $parentCode]);
    $children = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($children as $child) {
        $accounts[] = $child;
        $descendants = getDescendantAccounts($pdo, $child['code']);
        $accounts = array_merge($accounts, $descendants);
    }
    return $accounts;
}

$bankAccounts = getDescendantAccounts($pdo, $bankAccountParent);

function checkIfAccountHasTransactions(PDO $pdo, string $code): bool {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE (debit_account = :code OR credit_account = :code) AND is_deleted = 0");
        $stmt->execute([':code' => $code]);
        $count = $stmt->fetchColumn();
        return $count > 0;
    } catch (PDOException $e) {
        logError($pdo, 'Check Transactions Error: ' . $e->getMessage());
        return false;
    }
}
?>
<?php if (!$isHtmx): ?>
<h1>Manage Bank Accounts</h1>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?>
    <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($success): ?>
<div class="success">
    <p><?php echo htmlspecialchars($success); ?></p>
</div>
<?php endif; ?>

<?php if (hasRole('bank_accounts_add')): ?>
<div class="button-container">
    <button type="button" class="button" onclick="openModal()" hx-get="add_bank_account.php" hx-target="#modal-host" hx-swap="innerHTML">Add Bank Account</button>
</div>
<?php endif; ?>

<div id="app-modal" class="app-modal">
    <div class="app-modal-content">
        <button type="button" class="app-modal-close" aria-label="Close">&times;</button>
        <div id="modal-host"></div>
    </div>
</div>
<?php endif; ?>

<div id="bank-accounts-table-fragment" hx-get="manage_bank_accounts.php" hx-trigger="refresh" hx-target="this" hx-swap="innerHTML" hx-select="#bank-accounts-table-fragment">
<?php if (!empty($bankAccounts)): ?>
    <div class="table-scroll">
    <table>
        <thead>
            <tr>
                <th>Code</th>
                <th>Name</th>
                <th>Description</th>
                <?php if (hasRole('bank_accounts_delete')): ?>
                    <th>Actions</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($bankAccounts as $account): ?>
                <?php $rowHighlightClass = ($highlightCode !== null && (string)$account['code'] === (string)$highlightCode) ? ' class="highlighted-row"' : ''; ?>
                <tr id="bank-account-row-<?php echo htmlspecialchars($account['code']); ?>"<?php echo $rowHighlightClass; ?>>
                    <td><?php echo htmlspecialchars($account['code']); ?></td>
                    <td><?php echo htmlspecialchars($account['name']); ?></td>
                    <td><?php echo htmlspecialchars($account['description']); ?></td>
                    <?php if (hasRole('bank_accounts_delete')): ?>
                        <td>
                            <form action="manage_bank_accounts.php" method="POST" onsubmit="return confirm('Are you sure you want to delete this bank account?');">
                                <input type="hidden" name="delete_account" value="<?php echo htmlspecialchars($account['code']); ?>">
                                <button type="submit" class="button delete-button">Delete</button>
                            </form>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php else: ?>
    <p>No bank accounts found. Please add a bank account.</p>
<?php endif; ?>
<?php if ($isHtmx && $highlightCode !== null): ?>
<script>(function(){var r=document.getElementById('bank-account-row-'+<?php echo json_encode((string)$highlightCode); ?>);if(r){r.scrollIntoView({behavior:'smooth',block:'center'});}})();</script>
<?php endif; ?>
</div>

<?php if (!$isHtmx): ?>
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/modal.css?v=<?php echo filemtime(__DIR__ . '/css/modal.css'); ?>">
<script src="js/modal.js?v=<?php echo filemtime(__DIR__ . '/js/modal.js'); ?>" defer></script>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>