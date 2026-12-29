<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');
$errors = [];
$success = '';

$invoiceId = filter_input(INPUT_GET, 'invoice_id', FILTER_VALIDATE_INT);
if (!$invoiceId) {
    $_SESSION['error_message_invoice'] = 'Invalid invoice ID for payment.';
    header('Location: supplier_invoices.php');
    exit;
}

if (!checkRole(['supplier_payments_add'])) {
    $_SESSION['error_message_invoice'] = $_SESSION['error_message'] ?? "Access denied to record supplier payments.";
    header('Location: supplier_invoices.php');
    exit;
}

$invoice = getSupplierInvoice($pdo, $invoiceId);
if (!$invoice) {
    $_SESSION['error_message_invoice'] = 'Supplier invoice not found.';
    header('Location: supplier_invoices.php');
    exit;
}

if (in_array($invoice['status'], ['draft', 'cancelled', 'debited'])) {
    $_SESSION['error_message_invoice'] = 'Cannot record a payment against an invoice that is a draft, cancelled, or already debited.';
    header('Location: supplier_invoices.php?highlight_id=' . $invoiceId);
    exit;
}

$grandTotal = floatval($invoice['grand_total']);
$amountPaid = floatval($invoice['amount_paid']);
$balanceDue = $grandTotal - $amountPaid;

$defaultPayAcct = defined('CASH_BANK_ACC_CODE') ? CASH_BANK_ACC_CODE : '1130';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = floatval($_POST['amount'] ?? 0);
    $paymentDate = trim($_POST['payment_date'] ?? '');
    $paymentAccount = trim($_POST['payment_account_code'] ?? $defaultPayAcct);
    $notes = trim($_POST['notes'] ?? '');

    if ($amount <= 0) {
        $errors[] = "Payment amount must be greater than zero.";
    }
    if ($amount > $balanceDue + 0.009) {
        $errors[] = "Payment amount cannot exceed the balance due (" . number_format($balanceDue, 2) . ").";
    }
    if (empty($paymentDate)) {
        $errors[] = "Payment date is required.";
    } elseif (!getFinancialPeriodIdByDate($pdo, $paymentDate)) {
        $errors[] = "The payment date ({$paymentDate}) does not fall within an open financial period.";
    }

    if (empty($errors)) {
        $result = recordSupplierPayment($pdo, [
            'invoice_id' => $invoiceId,
            'amount' => $amount,
            'payment_date' => $paymentDate,
            'payment_account_code' => $paymentAccount,
            'notes' => $notes,
        ], $_SESSION['user_id']);
        if ($result['success']) {
            $_SESSION['success_message'] = $result['message'];
            header('Location: supplier_invoices.php?highlight_id=' . $invoiceId);
            exit;
        } else {
            $errors[] = $result['message'];
        }
    }
}
require_once('components/header.php');
require_once('components/form_component.php');
$supplierConfig = require_once(CONFIG_PATH . 'supplier/config.php');
$paymentAccounts = $pdo->query("SELECT code, name FROM accounts WHERE LOWER(account_type) = 'asset' ORDER BY code ASC")->fetchAll(PDO::FETCH_ASSOC);
?>
<style>
.form-container { max-width: 100% !important; width: 100%; }
.invoice-summary { background-color: #f8f9fa; border: 1px solid #dee2e6; border-radius: 5px; padding: 15px; margin-bottom: 20px; }
.invoice-summary h3 { margin-top: 0; }
.form-row { display: flex; gap: 15px; flex-wrap: wrap; }
.form-row > div { flex: 1; min-width: 200px; }
.form-group { margin-bottom: 15px; }
.form-group label { display: block; margin-bottom: 5px; font-weight: bold; }
.form-group input, .form-group select, .form-group textarea { width: 100%; padding: 8px; box-sizing: border-box; }
</style>

<h1>Record Supplier Payment for Invoice #<?php echo htmlspecialchars($invoice['bill_number']); ?></h1>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>

<div class="form-container">
    <div class="invoice-summary">
        <h3>Invoice Details</h3>
        <p><strong>Supplier:</strong> <?php echo htmlspecialchars($invoice['supplier_name'] . ' (' . $invoice['supplier_account_code'] . ')'); ?></p>
        <p><strong>Their Invoice Ref:</strong> <?php echo htmlspecialchars($invoice['supplier_invoice_ref'] ?: '—'); ?></p>
        <p><strong>Invoice Date:</strong> <?php echo htmlspecialchars($invoice['date']); ?></p>
        <p><strong>Grand Total:</strong> <?php echo number_format($grandTotal, 2); ?></p>
        <p><strong>Already Paid:</strong> <?php echo number_format($amountPaid, 2); ?></p>
        <p><strong>Balance Due:</strong> <?php echo number_format($balanceDue, 2); ?></p>
        <p class="applied-filters" style="margin-top:10px;">Recording a payment posts <strong>DR supplier-AP / CR cash-bank</strong> for the amount, and updates the invoice's paid status.</p>
    </div>

    <hr style="margin: 20px 0;">

    <form action="record_supplier_payment.php?invoice_id=<?php echo $invoiceId; ?>" method="POST">
        <div class="form-row">
            <div class="form-group">
                <label for="amount">Payment Amount *</label>
                <input type="number" id="amount" name="amount" step="0.01" min="0.01" max="<?php echo htmlspecialchars(number_format($balanceDue, 2, '.', '')); ?>" value="<?php echo htmlspecialchars(number_format($balanceDue, 2, '.', '')); ?>" required>
            </div>
            <div class="form-group">
                <label for="payment_date">Payment Date *</label>
                <input type="date" id="payment_date" name="payment_date" value="<?php echo htmlspecialchars(date('Y-m-d')); ?>" required>
            </div>
        </div>
        <div class="form-group">
            <label for="payment_account_code">Pay From (Cash/Bank Account) *</label>
            <select id="payment_account_code" name="payment_account_code" required>
                <?php foreach ($paymentAccounts as $pa): ?>
                <option value="<?php echo htmlspecialchars($pa['code']); ?>" <?php if ($pa['code'] === $defaultPayAcct) echo 'selected'; ?>><?php echo htmlspecialchars($pa['code'] . ' - ' . $pa['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="notes">Notes</label>
            <textarea id="notes" name="notes" rows="3"></textarea>
        </div>
        <div class="button-group" style="margin-top: 15px;">
            <button type="submit" class="button">Record Payment</button>
            <a href="supplier_invoices.php?highlight_id=<?php echo $invoiceId; ?>" class="button">Cancel</a>
        </div>
    </form>
</div>

<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>