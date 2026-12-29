<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');

if (!checkRole(['suppliers_view'])) {
    $_SESSION['error_message'] = "Access denied.";
    header('Location: manage_suppliers.php');
    exit;
}

$errors = [];
$suppliers = listSuppliers($pdo, [], 1, 10000)['data'];
$supplierOptions = [];
foreach ($suppliers as $s) {
    $supplierOptions[$s['id']] = $s['supplier_name'] . ' (' . $s['supplier_account_code'] . ')';
}

$selectedId = filter_input(INPUT_GET, 'supplier_id', FILTER_VALIDATE_INT) ?: 0;
$amount = '';
$date = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedId = (int)($_POST['supplier_id'] ?? 0);
    $amount = $_POST['amount'] ?? '';
    $date = trim($_POST['ob_date'] ?? '');
    $amount = floatval($amount);

    if (!$selectedId) {
        $errors[] = 'Please select a supplier.';
    }
    if ($amount === 0.0) {
        $errors[] = 'Opening balance amount cannot be zero.';
    }
    if (empty($date)) {
        $errors[] = 'Date is required.';
    } elseif (!getFinancialPeriodIdByDate($pdo, $date)) {
        $errors[] = "The date ({$date}) does not fall within an open financial period.";
    }

    if (empty($errors)) {
        $result = createSupplierOpeningBalance($pdo, $selectedId, $amount, $date, $_SESSION['user_id']);
        if ($result['success']) {
            $_SESSION['success_message'] = $result['message'];
            header('Location: supplier_opening_balance.php?supplier_id=' . $selectedId);
            exit;
        } else {
            $errors[] = $result['message'];
        }
    }
}

$selectedSupplier = null;
$selectedBalance = 0.0;
if ($selectedId) {
    $selectedSupplier = getSupplier($pdo, $selectedId);
    if ($selectedSupplier) {
        $selectedBalance = getSupplierBalance($pdo, $selectedId);
    }
}

require_once('components/header.php');
require_once('components/form_component.php');
?>
<style>
.form-container { max-width: 640px; }
.ob-summary { background-color: #f8f9fa; border: 1px solid #dee2e6; border-radius: 5px; padding: 15px; margin-bottom: 20px; }
.ob-summary h3 { margin-top: 0; }
.form-group { margin-bottom: 15px; }
.form-group label { display: block; margin-bottom: 5px; font-weight: bold; }
.form-group input, .form-group select { width: 100%; padding: 8px; box-sizing: border-box; }
.ob-hint { color: #5b6b66; font-size: 13px; margin-top: 4px; }
</style>

<h1>Supplier Opening Balance</h1>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>

<div class="form-container">
    <?php if ($selectedSupplier): ?>
    <div class="ob-summary">
        <h3><?php echo htmlspecialchars($selectedSupplier['supplier_name']); ?></h3>
        <p><strong>AP Account:</strong> <?php echo htmlspecialchars($selectedSupplier['supplier_account_code']); ?></p>
        <p><strong>Current AP balance:</strong> R<?php echo number_format($selectedBalance, 2); ?> <?php echo $selectedBalance > 0 ? '(you owe the supplier)' : ($selectedBalance < 0 ? '(supplier owes you)' : '(settled)'); ?></p>
    </div>
    <?php endif; ?>

    <form action="supplier_opening_balance.php" method="POST">
        <div class="form-group">
            <label for="supplier_id">Supplier *</label>
            <select id="supplier_id" name="supplier_id" required>
                <option value="">— Select a supplier —</option>
                <?php foreach ($supplierOptions as $id => $label): ?>
                <option value="<?php echo (int)$id; ?>" <?php if ($id === $selectedId) echo 'selected'; ?>><?php echo htmlspecialchars($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="amount">Opening Balance (R) *</label>
            <input type="number" id="amount" name="amount" step="0.01" value="<?php echo htmlspecialchars((string)$amount); ?>" required>
            <div class="ob-hint">Positive = you owe the supplier. Negative = the supplier owes you.</div>
        </div>
        <div class="form-group">
            <label for="ob_date">Date *</label>
            <input type="date" id="ob_date" name="ob_date" value="<?php echo htmlspecialchars($date); ?>" required>
            <div class="ob-hint">Must fall within an open financial period.</div>
        </div>
        <div class="button-group" style="margin-top: 15px;">
            <button type="submit" class="button">Record Opening Balance</button>
            <a href="manage_suppliers.php" class="button">Cancel</a>
        </div>
    </form>
</div>

<?php require_once('components/footer.php'); ?>