<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');

$errors = [];
$success = '';

$docType = $_GET['type'] ?? 'goods_receipt';
if (!in_array($docType, ['goods_receipt', 'supplier_delivery_note'])) {
    $docType = 'goods_receipt';
}
$docTypeLabel = ucfirst(str_replace('_', ' ', $docType));

if (!checkRole(['goods_receipts_add'])) {
    $_SESSION['error_message_gr'] = $_SESSION['error_message'] ?? "Access denied to add a new $docTypeLabel.";
    header('Location: goods_receipts.php');
    exit;
}

$formData = $_SESSION['add_gr_form_data'] ?? [];
unset($_SESSION['add_gr_form_data']);

$supplierId = $formData['supplier_id'] ?? '';
$date = $formData['date'] ?? date('Y-m-d');
$receivedBy = $formData['received_by'] ?? '';
$notes = $formData['notes'] ?? '';
$purchaseRequestId = $formData['purchase_request_id'] ?? '';
$sourceRequest = null;

$fromRequestId = filter_input(INPUT_GET, 'from_request_id', FILTER_VALIDATE_INT);
if ($fromRequestId && empty($_POST)) {
    $sourceRequest = getPurchaseRequest($pdo, $fromRequestId);
    if ($sourceRequest) {
        $supplierId = $sourceRequest['supplier_id'];
        $purchaseRequestId = $fromRequestId;
        $notes = $sourceRequest['notes'] ?? '';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $supplierId = trim($_POST['supplier_id']);
    $date = trim($_POST['date']);
    $receivedBy = trim($_POST['received_by']);
    $notes = trim($_POST['notes']);
    $postedPurchaseRequestId = filter_input(INPUT_POST, 'purchase_request_id', FILTER_VALIDATE_INT);
    if ($postedPurchaseRequestId) {
        $purchaseRequestId = $postedPurchaseRequestId;
    }

    if (empty($supplierId) && $purchaseRequestId) {
        $srcRequest = getPurchaseRequest($pdo, (int)$purchaseRequestId);
        if ($srcRequest) {
            $supplierId = (string)$srcRequest['supplier_id'];
        }
    }

    if (empty($supplierId) || empty($date)) {
        $errors[] = "Supplier and Date are required fields.";
    }

    $data = [
        'supplier_id' => $supplierId,
        'purchase_request_id' => $purchaseRequestId ?: null,
        'document_type' => $docType,
        'date' => $date,
        'received_by' => $receivedBy,
        'notes' => $notes
    ];

    if (empty($errors)) {
        $result = createGoodsReceipt($pdo, $data, $_SESSION['user_id']);
        if ($result['success']) {
            $_SESSION['success_message'] = $result['message'];
            header('Location: goods_receipts.php?highlight_id=' . $result['id']);
            exit;
        } else {
            $errors[] = $result['message'];
            $_SESSION['add_gr_form_data'] = $_POST;
        }
    } else {
        $_SESSION['add_gr_form_data'] = $_POST;
    }
}

require_once('components/header.php');
require_once('components/form_component.php');
$supplierConfig = require_once(CONFIG_PATH . 'supplier/config.php');

$suppliers = listSuppliers($pdo, [], 1, 10000)['data'];
$supplierOptions = [];
foreach ($suppliers as $s) {
    $supplierOptions[$s['id']] = $s['supplier_name'] . ' (' . $s['supplier_account_code'] . ')';
}

if ($purchaseRequestId && !$sourceRequest) {
    $sourceRequest = getPurchaseRequest($pdo, (int)$purchaseRequestId);
}
?>
<style>
.form-container { max-width: 100% !important; width: 100%; }
.top-info-flex { display: flex; flex-wrap: wrap; gap: 15px; margin-bottom: 15px; }
.top-info-flex > div { flex: 1; min-width: 200px; }
.top-info-flex label { display: block; margin-bottom: 5px; }
.top-info-flex input, .top-info-flex select { width: 100%; box-sizing: border-box; }
</style>
<h1>Add New <?php echo $docTypeLabel; ?></h1>
<?php if (!empty($errors)): ?>
<div class="alert">
<?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>
<div class="form-container">
<form action="add_goods_receipt.php?type=<?php echo $docType; ?>" method="POST" id="gr-form">
<?php if ($purchaseRequestId): ?>
<input type="hidden" name="purchase_request_id" value="<?php echo (int)$purchaseRequestId; ?>">
<?php endif; ?>
<div class="top-info-flex">
<div><?php renderSelect('supplier_id', 'Supplier', $supplierOptions, htmlspecialchars($supplierId), true, ($purchaseRequestId ? ['disabled' => 'disabled'] : [])); ?></div>
<div><?php renderInput('date', 'date', 'Date', htmlspecialchars($date), true); ?></div>
<div><?php renderInput('text', 'received_by', 'Received By (Signed)', htmlspecialchars($receivedBy)); ?></div>
</div>
<?php if ($sourceRequest && !empty($sourceRequest['items'])): ?>
<h3>Items Received (from Purchase Order <?php echo htmlspecialchars($sourceRequest['request_number']); ?>)</h3>
<p class="applied-filters">A full receipt is recorded (received quantity = ordered quantity). Linked from PO: <?php echo htmlspecialchars($sourceRequest['request_number']); ?></p>
<div class="table-scroll">
<table style="width:100%;">
<thead>
<tr>
<th>Description</th>
<th style="width:100px;">Ordered Qty</th>
<th style="width:120px;">Unit Price</th>
<th style="width:100px;">Line Total</th>
</tr>
</thead>
<tbody>
<?php foreach ($sourceRequest['items'] as $item): ?>
<tr>
<td><?php echo htmlspecialchars($item['description']); ?></td>
<td><?php echo htmlspecialchars(number_format($item['quantity'], 2)); ?></td>
<td><?php echo htmlspecialchars(number_format($item['unit_price'], 2)); ?></td>
<td><?php echo htmlspecialchars(number_format($item['line_total'], 2)); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php elseif ($purchaseRequestId): ?>
<p>No items found on the source purchase order.</p>
<?php else: ?>
<p class="applied-filters">Standalone <?php echo $docTypeLabel; ?> (not linked to a purchase order). No line items are recorded — link a purchase order via the Convert action to capture received items.</p>
<?php endif; ?>
<?php renderTextarea('notes', 'Notes', htmlspecialchars($notes)); ?>
<div class="button-group">
<button type="submit" class="button">Create <?php echo $docTypeLabel; ?></button>
<a href="goods_receipts.php" class="button">Cancel</a>
</div>
</form>
</div>
<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>