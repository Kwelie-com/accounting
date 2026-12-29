<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_clients.php');
$errors = [];
$success = '';

$invoiceId = filter_input(INPUT_GET, 'invoice_id', FILTER_VALIDATE_INT);
if (!$invoiceId) {
    $_SESSION['error_message_invoice'] = 'Invalid invoice ID for credit note.';
    header('Location: client_invoices.php');
    exit;
}

if (!checkRole(['client_invoices_credit_note'])) {
    $_SESSION['error_message_invoice'] = $_SESSION['error_message'] ?? "Access denied to create credit notes.";
    header('Location: client_invoices.php');
    exit;
}

$invoice = getClientInvoice($pdo, $invoiceId);
if (!$invoice) {
    $_SESSION['error_message_invoice'] = 'Invoice not found.';
    header('Location: client_invoices.php');
    exit;
}

if (in_array($invoice['status'], ['draft', 'cancelled', 'credited'])) {
    $_SESSION['error_message_invoice'] = 'Cannot create a credit note for an invoice that is a draft, already cancelled, or already credited.';
    header('Location: client_invoices.php?highlight_id=' . $invoiceId);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reason = trim($_POST['reason'] ?? '');
    $creditNoteDate = date('Y-m-d');

    if (empty($reason)) {
        $errors[] = "A reason for the credit note is required.";
    }

    if (!getFinancialPeriodIdByDate($pdo, $creditNoteDate)) {
        $errors[] = "Cannot create credit note: Today's date ({$creditNoteDate}) does not fall within an open financial period.";
    }

    $invoiceHasVat = isset($invoice['vat_total']) && floatval($invoice['vat_total']) > 0;
    if ($invoiceHasVat && !isDateInOpenVATPeriod($pdo, $creditNoteDate)) {
        $errors[] = "Cannot create credit note: Today's date ({$creditNoteDate}) does not fall within an open VAT period, which is required for invoices with VAT.";
    }

    if (empty($errors)) {
        $result = createCreditNoteFromInvoice($pdo, $invoiceId, $reason, $_SESSION['user_id']);
        if ($result['success']) {
            $_SESSION['success_message'] = $result['message'];
            header('Location: client_invoices.php?highlight_id=' . $invoiceId);
            exit;
        } else {
            $errors[] = $result['message'];
        }
    }
}

require_once('components/header.php');
require_once('components/form_component.php');
?>
<style>
.form-container {
    max-width: 100% !important;
    width: 100%;
}
.invoice-summary {
    background-color: #f8f9fa;
    border: 1px solid #dee2e6;
    border-radius: 5px;
    padding: 15px;
    margin-bottom: 20px;
}
.invoice-summary h3 {
    margin-top: 0;
}
</style>

<h1>Create Credit Note for Invoice #<?php echo htmlspecialchars($invoice['invoice_number']); ?></h1>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>

<div class="form-container">
    <div class="invoice-summary">
        <h3>Original Invoice Details</h3>
        <p><strong>Client:</strong> <?php echo htmlspecialchars($invoice['client_name']); ?></p>
        <p><strong>Date:</strong> <?php echo htmlspecialchars($invoice['date']); ?></p>
        <p><strong>Total:</strong> <?php echo number_format($invoice['grand_total'], 2); ?></p>

        <h4 style="margin-top: 20px; margin-bottom: 10px;">Items on Invoice:</h4>
        <div class="table-scroll">
        <table style="width:100%;">
            <thead>
                <tr>
                    <th>Description</th>
                    <th style="width:80px; text-align:right;">Qty</th>
                    <th style="width:100px; text-align:right;">Unit Price</th>
                    <th style="width:100px; text-align:right;">Line Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($invoice['items'] as $item): ?>
                <tr>
                    <td><?php echo htmlspecialchars($item['description']); ?></td>
                    <td style="text-align:right;"><?php echo htmlspecialchars($item['quantity']); ?></td>
                    <td style="text-align:right;"><?php echo number_format($item['unit_price'], 2); ?></td>
                    <td style="text-align:right;"><?php echo number_format($item['line_total'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>

    <hr style="margin: 20px 0;">

    <form action="add_credit_note.php?invoice_id=<?php echo $invoiceId; ?>" method="POST">
        <?php renderTextarea('reason', 'Reason for Credit Note', '', true); ?>
        <div class="button-group" style="margin-top: 15px;">
            <button type="submit" class="button delete-button">Create Credit Note</button>
            <a href="client_invoices.php?highlight_id=<?php echo $invoiceId; ?>" class="button">Cancel</a>
        </div>
    </form>
</div>

<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>
