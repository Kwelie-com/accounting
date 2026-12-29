<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'accounts.php');

$isHtmx = is_htmx_request();
$errors = [];

if (!isset($_GET['id']) || empty(trim($_GET['id']))) {
    if ($isHtmx) {
        echo '<div class="alert"><p>Invalid account ID.</p></div>';
        exit;
    }
    $_SESSION['error_message'] = "Invalid account ID.";
    header('Location: accounts.php');
    exit;
}
$accountId = trim($_GET['id']);
$account = getAccount($pdo, $accountId);
if (!$account) {
    if ($isHtmx) {
        echo '<div class="alert"><p>Account not found.</p></div>';
        exit;
    }
    $_SESSION['error_message'] = "Account not found.";
    header('Location: accounts.php');
    exit;
}
$currentCode = $account['code'];
$currentName = $account['name'];
$currentDescription = $account['description'];
$currentAccountType = $account['account_type'];
$currentParent = $account['parent'];
$accountTypes = [
    'asset' => 'Asset',
    'liability' => 'Liability',
    'equity' => 'Equity',
    'income' => 'Income',
    'expense' => 'Expense'
];
$parentAccounts = ['' => 'None'];
$accounts = listAccounts($pdo);
foreach ($accounts as $acct) {
    if ($acct['code'] !== $currentCode) {
        $parentAccounts[$acct['code']] = $acct['name'] . ' (' . $acct['code'] . ')';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('accounts.php');
    if (!checkRole(['accounts_edit'])) {
        $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to edit accounts.';
    } else {
        $code = trim($_POST['code']);
        $name = trim($_POST['name']);
        $description = trim($_POST['description']);
        if (empty($code) || empty($name)) {
            $errors[] = 'Code, Name, and Account Type are required.';
        }
        if (empty($errors)) {
            $result = updateAccount($pdo, $code, $name, $description, $_SESSION['user_id']);
            if ($result) {
                if ($isHtmx) {
                    $_SESSION['highlight_code'] = $code;
                    header('HX-Trigger: ' . json_encode([
                        'refreshAccounts' => '1',
                        'closeModal'        => 'Account updated.',
                    ]));
                    header('Content-Type: text/html; charset=utf-8');
                    echo '<div class="success"><p>' . htmlspecialchars("Account [$code] has been successfully updated!") . '</p></div>';
                    exit;
                }
                $_SESSION['success_message'] = "Account [$code] has been successfully updated!";
                header('Location: accounts.php?highlight_code=' . urlencode($code) . '#account-row-' . urlencode($code));
                exit;
            } else {
                $errors[] = 'Failed to update account. Please try again.';
            }
        }
        $currentCode = $code;
        $currentName = $name;
        $currentDescription = $description;
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');

if (!checkRole(['accounts_edit'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to edit accounts.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Edit Account</h1>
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
?>
<?php if (!$isHtmx): ?>
<h1>Edit Account</h1>
<?php endif; ?>
<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?>
        <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<div class="form-container">
    <form action="edit_account.php?id=<?php echo urlencode($accountId); ?>" method="POST" <?php echo $isHtmx ? 'hx-post="edit_account.php?id=' . urlencode($accountId) . '" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <?php
        renderInput('text', 'code', 'Code', htmlspecialchars($currentCode), true, ['disabled' => 'disabled']);
        echo "<input type=\"hidden\" name=\"code\" value=\"" .  htmlspecialchars($currentCode) . "\">";
        renderInput('text', 'name', 'Name', htmlspecialchars($currentName), true, ['disabled' => 'disabled']);
        echo "<input type=\"hidden\" name=\"name\" value=\"" . htmlspecialchars($currentName) . "\">";
        renderTextarea('description', 'Description', htmlspecialchars($currentDescription));
        renderSelect('account_type', 'Account Type', $accountTypes, $currentAccountType, true, ['disabled' => 'disabled']);
        renderSelect('parent', 'Parent Account', $parentAccounts, $currentParent, false, ['disabled' => 'disabled']);
        ?>
        <?php do_action('EDIT_ACCOUNT_FORM_BOTTOM', ['account_code' => $accountId, 'account_data' => $account]); ?>
        <div class="button-group">
            <button type="submit">Save Changes</button>
            <?php if (!$isHtmx): ?>
            <a href="accounts.php" class="button">Back to Manage Accounts</a>
            <?php endif; ?>
        </div>
    </form>
</div>
<?php if (!$isHtmx): ?>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>
