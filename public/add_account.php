<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'accounts.php');

$isHtmx = is_htmx_request();

$errors = [];

function buildAccountTree(array $accounts, ?string $parentCode = null): array {
    $children = array_filter($accounts, function($acc) use ($parentCode) {
        return $acc['parent'] === $parentCode;
    });

    usort($children, function($a, $b) {
        return strcmp($a['code'], $b['code']);
    });

    $branch = [];
    foreach ($children as $child) {
        if (!empty($child['module_id']) && $child['module_id'] != 0) {
            $branch[] = $child;
        } else {
            $child['children'] = buildAccountTree($accounts, $child['code']);
            $branch[] = $child;
        }
    }
    return $branch;
}

function traverseAccountTree(array $tree, array &$sortedList, int $depth = 0): void {
    foreach ($tree as $node) {
        $node['depth'] = $depth;
        $sortedList[] = $node;

        if (!empty($node['children'])) {
            traverseAccountTree($node['children'], $sortedList, $depth + 1);
        }
    }
}

function renderAccountOptions(array $tree, int $level = 0, ?string $selectedValue = null): void {
    foreach ($tree as $account) {
        $indent = str_repeat('&nbsp;&nbsp;&nbsp;', $level);

        $codeSafe  = htmlspecialchars($account['code']);
        $nameSafe  = htmlspecialchars($account['name']);
        $typeSafe  = htmlspecialchars(strtolower($account['account_type']));

        $moduleOwned = (!empty($account['module_id']) && $account['module_id'] != 0);
        $ownedAttr = $moduleOwned ? ' data-module-owned="1"' : '';
        $disabled  = $moduleOwned ? ' disabled' : '';

        $selectedAttr = ($selectedValue !== null && (string)$account['code'] === (string)$selectedValue) ? ' selected' : '';

        echo '<option value="' . $codeSafe . '" data-account-type="' . $typeSafe . '"' . $ownedAttr . $disabled . $selectedAttr . '>';
        echo $indent . $nameSafe . ' (' . $codeSafe . ')';
        echo '</option>';

        if (!empty($account['module_id']) && $account['module_id'] != 0) {
            continue;
        }
        if (!empty($account['children'])) {
            renderAccountOptions($account['children'], $level + 1, $selectedValue);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('accounts.php');
    if (!checkRole(['accounts_add'])) {
        $errors[] = 'Access denied. You do not have permission to add accounts.';
    } else {
        $code = trim($_POST['code']);
        $name = trim($_POST['name']);
        $description = trim($_POST['description']);
        $account_type = trim($_POST['account_type']);
        $parent = trim($_POST['parent']) ?: null;
        $isSystem = false;

        if (empty($code) || empty($name) || empty($account_type)) {
            $errors[] = 'Code, Name, and Account Type are required.';
        }
        if (empty($parent)) {
            $errors[] = 'Parent Account is required.';
        }

        $validAccountTypes = ['asset', 'liability', 'equity', 'revenue', 'expense'];
        if (!in_array(strtolower($account_type), $validAccountTypes)) {
            $errors[] = 'Invalid Account Type selected.';
        }

        if ($parent !== null) {
            $parentAccount = getAccount($pdo, $parent);
            if (!$parentAccount) {
                $errors[] = "Parent account [$parent] does not exist.";
            } else {
                if (!empty($parentAccount['module_id']) && $parentAccount['module_id'] != 0) {
                    $errors[] = 'The selected Parent Account cannot be chosen because it is linked to a module.';
                } elseif (strtolower($parentAccount['account_type']) !== strtolower($account_type)) {
                    $errors[] = 'The selected Parent Account type ('
                        . htmlspecialchars($parentAccount['account_type'])
                        . ') does not match the chosen Account Type ('
                        . htmlspecialchars($account_type) . ').';
                }
            }
        }

        if (empty($errors)) {
            $existingAccount = getAccount($pdo, $code);
            if ($existingAccount) {
                $errors[] = "An account with code [$code] already exists.";
            }
        }

        if (empty($errors)) {
            $result = createAccount($pdo, $code, $name, $account_type, $_SESSION['user_id'], $description, $parent, $isSystem);
            if ($result) {
                if ($isHtmx) {
                    $_SESSION['highlight_code'] = $code;
                    header('HX-Trigger: ' . json_encode([
                        'refreshAccounts' => '1',
                        'closeModal'        => 'Account added.',
                    ]));
                    header('Content-Type: text/html; charset=utf-8');
                    echo '<div class="success"><p>' . htmlspecialchars("Account [$code] $name has been successfully added!") . '</p></div>';
                    exit;
                }
                $_SESSION['success_message'] = "Account [$code] $name has been successfully added!";
                header('Location: accounts.php?highlight_code=' . urlencode($code) . '#account-row-' . urlencode($code));
                exit;
            } else {
                $errors[] = 'Failed to create account. Please try again.';
            }
        }

    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');
$codeValue = isset($_POST['code']) ? $_POST['code'] : '';
$nameValue = isset($_POST['name']) ? $_POST['name'] : '';
$descriptionValue = isset($_POST['description']) ? $_POST['description'] : '';
$accountTypeValue = isset($_POST['account_type']) ? $_POST['account_type'] : '';
$parentValue = isset($_POST['parent']) ? $_POST['parent'] : '';

if (!checkRole(['accounts_add'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to add accounts.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Add New Account</h1>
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

$accountTypes = [
    'asset' => 'Asset',
    'liability' => 'Liability',
    'equity' => 'Equity',
    'revenue' => 'Revenue',
    'expense' => 'Expense'
];

$accounts = listAccounts($pdo);
$accountTree = buildAccountTree($accounts);

?>
<?php if (!$isHtmx): ?>
<h1>Add New Account</h1>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?>
        <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!$isHtmx && isset($_SESSION['success_message'])): ?>
<div class="success">
    <p><?php echo htmlspecialchars($_SESSION['success_message']); ?></p>
</div>
<?php unset($_SESSION['success_message']); ?>
<?php endif; ?>

<div class="form-container">
    <form action="add_account.php" method="POST" <?php echo $isHtmx ? 'hx-post="add_account.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <?php

        renderInput('text', 'code', 'Code', $codeValue, true);
        renderInput('text', 'name', 'Name', $nameValue, true);
        renderTextarea('description', 'Description', $descriptionValue);
        renderSelect('account_type', 'Account Type', $accountTypes, $accountTypeValue, true);

        echo '<label for="parent">Parent Account</label>';
        echo '<select id="parent" name="parent" required disabled>';
        echo '<option value="">Select an Account Type first...</option>';
        renderAccountOptions($accountTree, 0, $parentValue);
        echo '</select>';
        ?>
        <div class="button-group">
            <button type="submit">Add Account</button>
            <?php if (!$isHtmx): ?>
            <a href="accounts.php" class="button">Back to Manage Accounts</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<script>
(function () {
    var typeSelect = document.getElementById('account_type');
    var parentSelect = document.getElementById('parent');
    if (!typeSelect || !parentSelect) return;

    function applyFilter() {
        var chosen = (typeSelect.value || '').toLowerCase();
        var opts = parentSelect.options;
        for (var i = 0; i < opts.length; i++) {
            var o = opts[i];
            if (!o.value) { continue; }
            var moduleOwned = o.getAttribute('data-module-owned') === '1';
            var typeOk = (o.getAttribute('data-account-type') || '').toLowerCase() === chosen;
            var selectable = typeOk && !moduleOwned && !!chosen;
            o.disabled = !selectable;
            o.style.display = selectable ? '' : 'none';
        }
        parentSelect.disabled = !chosen;
        var sel = parentSelect.options[parentSelect.selectedIndex];
        if (sel && (sel.disabled || sel.style.display === 'none')) { parentSelect.value = ''; }
    }

    typeSelect.addEventListener('change', applyFilter);
    applyFilter();
})();
</script>

<?php if (!$isHtmx): ?>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>
