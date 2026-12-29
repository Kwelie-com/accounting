<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');

if (!checkRole(['supplier_predefined_items_manage'])) {
    $_SESSION['error_message'] = $_SESSION['error_message'] ?? 'Access denied to manage supplier predefined items.';
    header('Location: index.php');
    exit;
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'add_predefined_item') {
            $desc = trim($_POST['new_item_description'] ?? '');
            $price = floatval($_POST['new_item_price'] ?? 0);
            $expenseCode = trim($_POST['new_item_expense_account_code'] ?? '');
            $result = createSupplierPredefinedItem($pdo, $desc, $price, ($expenseCode !== '' ? $expenseCode : null), $_SESSION['user_id']);
            if ($result['success']) {
                $success = $result['message'];
            } else {
                $errors[] = $result['message'];
            }
        } elseif ($_POST['action'] === 'delete_predefined_item' && isset($_POST['item_id'])) {
            $itemId = intval($_POST['item_id']);
            $result = deleteSupplierPredefinedItem($pdo, $itemId, $_SESSION['user_id']);
            if ($result['success']) {
                $success = $result['message'];
            } else {
                $errors[] = $result['message'];
            }
        }
    }
}
require_once('components/header.php');
require_once('components/form_component.php');
$supplierConfig = require_once(CONFIG_PATH . 'supplier/config.php');

$accountOptions = [];
$acctStmt = $pdo->query("SELECT code, name FROM accounts WHERE LOWER(account_type) IN ('expense','asset') ORDER BY code ASC");
if ($acctStmt) {
    foreach ($acctStmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $accountOptions[$a['code']] = $a['code'] . ' - ' . $a['name'];
    }
}
$defaultExpenseCode = $supplierConfig['default_expense_account_code'] ?? '5000';

$predefinedItems = listSupplierPredefinedItems($pdo);
?>
<style>
    .predefined-item-form-inline {
        display: flex;
        gap: 10px;
        align-items: flex-end;
        margin-bottom: 20px;
        flex-wrap: wrap;
    }
    .predefined-item-form-inline label {
        margin-bottom: 0;
    }
    .predefined-item-form-inline input[type="text"],
    .predefined-item-form-inline input[type="number"],
    .predefined-item-form-inline select {
        margin-bottom: 0;
    }
    .predefined-item-form-inline .form-group {
        display: flex;
        flex-direction: column;
    }
</style>

<h1>Manage Supplier Predefined Items</h1>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($success): ?>
<div class="success">
    <p><?php echo htmlspecialchars($success); ?></p>
</div>
<?php endif; ?>

<div class="form-container" style="max-width: 900px;">
    <h3>Add New Predefined Item</h3>
    <form action="supplier_predefined_items.php" method="POST" class="predefined-item-form-inline">
        <input type="hidden" name="action" value="add_predefined_item">
        <div class="form-group" style="flex-grow: 3;">
            <label for="new_item_description">Description:</label>
            <input type="text" id="new_item_description" name="new_item_description" required>
        </div>
        <div class="form-group" style="flex-grow: 1;">
            <label for="new_item_price">Unit Price (Cost):</label>
            <input type="number" id="new_item_price" name="new_item_price" step="0.01" min="0" required>
        </div>
        <div class="form-group" style="flex-grow: 2;">
            <label for="new_item_expense_account_code">Default Expense/Asset Account:</label>
            <select id="new_item_expense_account_code" name="new_item_expense_account_code">
                <option value="">— None —</option>
                <?php foreach ($accountOptions as $code => $label): ?>
                <option value="<?php echo htmlspecialchars($code); ?>" <?php echo ($code === $defaultExpenseCode) ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($label); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="button" style="align-self: flex-end;">Add Item</button>
    </form>

    <h3>Existing Predefined Items</h3>
    <?php if (!empty($predefinedItems)): ?>
    <div class="table-scroll">
    <table>
        <thead>
            <tr>
                <th>Description</th>
                <th style="width: 120px;">Unit Price</th>
                <th>Default Expense/Asset Account</th>
                <th style="width: 100px;">Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($predefinedItems as $item): ?>
            <tr>
                <td><?php echo htmlspecialchars($item['description']); ?></td>
                <td style="text-align: right;"><?php echo number_format($item['unit_price'], 2); ?></td>
                <td><?php echo htmlspecialchars($item['default_expense_account_code'] ?? '—'); ?></td>
                <td>
                    <form action="supplier_predefined_items.php" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this predefined item?');">
                        <input type="hidden" name="action" value="delete_predefined_item">
                        <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                        <button type="submit" class="button delete-button">Delete</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
    <p>No predefined items found.</p>
    <?php endif; ?>
</div>
<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>