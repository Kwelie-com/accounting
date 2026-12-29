<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'accounts.php');
$bankModuleConfig = require_once(MODULES_PATH . 'Bank/config.php');

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['success_message'], $_SESSION['error_message']);
}
$bankAccountParent = $bankModuleConfig['bank_account_parent'] ?? '1130';

$errors = [];
$success = '';

if (!checkRole(['bank_accounts_add'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied. You do not have permission to add bank accounts.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $_SESSION['error_message'] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to add bank accounts.';
    unset($_SESSION['error_message']);
    header('Location: manage_bank_accounts.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('manage_bank_accounts.php');
    $code        = trim($_POST['code']);
    $name        = trim($_POST['name']);
    $description = trim($_POST['description']);
    $accountType = 'Asset';
    $parent      = $bankAccountParent;

    if (empty($code) || empty($name)) {
        $errors[] = 'Code and Name are required.';
    }

    if (empty($errors)) {
        $existingAccount = getAccount($pdo, $code);
        if ($existingAccount) {
            $errors[] = "An account with code [$code] already exists.";
        } else {
            $result = createAccount(
                $pdo,
                $code,
                $name,
                $accountType,
                $userId,
                $description,
                $parent,
                false
            );
            if ($result) {
                $success = "Bank account [$code] $name has been successfully added!";
            } else {
                $errors[] = 'Failed to create bank account. Please try again.';
            }
        }
    }

    if ($success !== '') {
        if ($isHtmx) {
            $_SESSION['highlight_code'] = $code;
            header('HX-Trigger: ' . json_encode([
                'refreshBankAccounts' => '1',
                'closeModal'           => 'Bank account added.',
            ]));
            header('Content-Type: text/html; charset=utf-8');
            echo '<div class="success"><p>' . htmlspecialchars($success) . '</p></div>';
            exit;
        }
        $_SESSION['success_message'] = $success;
        header('Location: manage_bank_accounts.php?highlight_code=' . urlencode($code));
        exit;
    }

}

if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');

$code        = isset($_POST['code']) ? $_POST['code'] : '';
$name        = isset($_POST['name']) ? $_POST['name'] : '';
$description = isset($_POST['description']) ? $_POST['description'] : '';
?>
<?php if (!$isHtmx): ?>
<h1>Add Bank Account</h1>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!$isHtmx && $success): ?>
<div class="success">
    <p><?php echo htmlspecialchars($success); ?></p>
    <a href="manage_bank_accounts.php" class="button">Back to Manage Bank Accounts</a>
</div>
<?php endif; ?>

<?php if (!$isHtmx || empty($success)): ?>
<div class="form-container">
    <form action="add_bank_account.php" method="POST" <?php echo $isHtmx ? 'hx-post="add_bank_account.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <?php renderInput('text', 'code', 'Code', htmlspecialchars($code), true); ?>
        <?php renderInput('text', 'name', 'Name', htmlspecialchars($name), true); ?>
        <?php renderTextarea('description', 'Description', htmlspecialchars($description)); ?>
        <div class="button-group">
            <button type="submit" class="button">Add Bank Account</button>
            <?php if (!$isHtmx): ?>
            <a href="manage_bank_accounts.php" class="button">Back</a>
            <?php endif; ?>
        </div>
    </form>
</div>
<?php endif; ?>

<?php if (!$isHtmx): ?>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>