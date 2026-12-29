<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_clients.php');

if (!checkRole(['clients_view'])) {
    $_SESSION['error_message'] = "Access denied.";
    header('Location: manage_clients.php');
    exit;
}

$errors = [];
$clients = listClients($pdo, [], 1, 10000)['data'];
$clientOptions = [];
foreach ($clients as $c) {
    $clientOptions[$c['id']] = $c['client_name'] . ' (' . $c['client_account_code'] . ')';
}

$selectedId = filter_input(INPUT_GET, 'client_id', FILTER_VALIDATE_INT) ?: 0;
$amount = '';
$date = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedId = (int)($_POST['client_id'] ?? 0);
    $amount = $_POST['amount'] ?? '';
    $date = trim($_POST['ob_date'] ?? '');
    $amount = floatval($amount);

    if (!$selectedId) {
        $errors[] = 'Please select a client.';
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
        $result = createClientOpeningBalance($pdo, $selectedId, $amount, $date, $_SESSION['user_id']);
        if ($result['success']) {
            $_SESSION['success_message'] = $result['message'];
            header('Location: client_opening_balance.php?client_id=' . $selectedId);
            exit;
        } else {
            $errors[] = $result['message'];
        }
    }
}

$selectedClient = null;
$selectedBalance = 0.0;
if ($selectedId) {
    $selectedClient = getClient($pdo, $selectedId);
    if ($selectedClient) {
        $selectedBalance = getClientBalance($pdo, $selectedClient['client_account_code']);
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

<h1>Client Opening Balance</h1>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>

<div class="form-container">
    <?php if ($selectedClient): ?>
    <div class="ob-summary">
        <h3><?php echo htmlspecialchars($selectedClient['client_name']); ?></h3>
        <p><strong>AR Account:</strong> <?php echo htmlspecialchars($selectedClient['client_account_code']); ?></p>
        <p><strong>Current AR balance:</strong> R<?php echo number_format($selectedBalance, 2); ?> <?php echo $selectedBalance > 0 ? '(client owes you)' : ($selectedBalance < 0 ? '(you owe the client)' : '(settled)'); ?></p>
    </div>
    <?php endif; ?>

    <form action="client_opening_balance.php" method="POST">
        <div class="form-group">
            <label for="client_id">Client *</label>
            <select id="client_id" name="client_id" required>
                <option value="">— Select a client —</option>
                <?php foreach ($clientOptions as $id => $label): ?>
                <option value="<?php echo (int)$id; ?>" <?php if ($id === $selectedId) echo 'selected'; ?>><?php echo htmlspecialchars($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="amount">Opening Balance (R) *</label>
            <input type="number" id="amount" name="amount" step="0.01" value="<?php echo htmlspecialchars((string)$amount); ?>" required>
            <div class="ob-hint">Positive = the client owes you. Negative = you owe the client.</div>
        </div>
        <div class="form-group">
            <label for="ob_date">Date *</label>
            <input type="date" id="ob_date" name="ob_date" value="<?php echo htmlspecialchars($date); ?>" required>
            <div class="ob-hint">Must fall within an open financial period.</div>
        </div>
        <div class="button-group" style="margin-top: 15px;">
            <button type="submit" class="button">Record Opening Balance</button>
            <a href="manage_clients.php" class="button">Cancel</a>
        </div>
    </form>
</div>

<?php require_once('components/footer.php'); ?>