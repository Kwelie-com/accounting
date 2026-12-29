<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');
require_once('components/header.php');

$supplierId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$supplierId) {
    $_SESSION['error_message_supplier'] = 'Invalid supplier ID.';
    header('Location: manage_suppliers.php');
    exit;
}

if (!checkRole(['suppliers_view'])) {
    $_SESSION['error_message_supplier'] = $_SESSION['error_message'] ?? 'Access denied to view supplier history.';
    header('Location: manage_suppliers.php');
    exit;
}

$supplier = getSupplier($pdo, $supplierId);
if (!$supplier) {
    $_SESSION['error_message_supplier'] = 'Supplier not found.';
    header('Location: manage_suppliers.php');
    exit;
}

$history = getSupplierHistory($pdo, $supplierId);
$ledger = getSupplierLedger($pdo, $supplierId);
$ledgerTotalDebit = 0.0;
$ledgerTotalCredit = 0.0;
foreach ($ledger as $lrow) {
    $ledgerTotalDebit += $lrow['debit'];
    $ledgerTotalCredit += $lrow['credit'];
}
$ledgerClosingBalance = $ledgerTotalCredit - $ledgerTotalDebit;
?>

<h1>History for Supplier: <?php echo htmlspecialchars($supplier['supplier_name']); ?></h1>

<div class="button-container">
    <a href="manage_suppliers.php" class="button">Back to Manage Suppliers</a>
    <a href="supplier_statement.php?supplier_id=<?php echo $supplierId; ?>" class="button">View Statement</a>
</div>

<?php if (isset($_SESSION['error_message_supplier'])): ?>
<div class="alert"><p><?php echo htmlspecialchars($_SESSION['error_message_supplier']); unset($_SESSION['error_message_supplier']); ?></p></div>
<?php endif; ?>

<h2>Ledger</h2>
<p>Every transaction line on this supplier's AP account, oldest first. A positive balance means we owe the supplier.</p>
<div class="table-scroll">
<table>
    <thead>
        <tr>
            <th>Date</th>
            <th>Description</th>
            <th>Debit</th>
            <th>Credit</th>
            <th>Balance</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($ledger)): ?>
            <?php foreach ($ledger as $lrow): ?>
                <tr>
                    <td><?php echo htmlspecialchars($lrow['date']); ?></td>
                    <td><?php echo htmlspecialchars($lrow['description']); ?></td>
                    <td><?php echo $lrow['debit'] > 0 ? number_format($lrow['debit'], 2) : ''; ?></td>
                    <td><?php echo $lrow['credit'] > 0 ? number_format($lrow['credit'], 2) : ''; ?></td>
                    <td><?php echo number_format($lrow['balance'], 2); ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="subtotal">
                <td colspan="2">Totals</td>
                <td><?php echo number_format($ledgerTotalDebit, 2); ?></td>
                <td><?php echo number_format($ledgerTotalCredit, 2); ?></td>
                <td><?php echo number_format($ledgerClosingBalance, 2); ?></td>
            </tr>
        <?php else: ?>
            <tr>
                <td colspan="5">No ledger entries yet. New transactions on this supplier's AP account will appear here automatically; use "Rebuild ledger" in Settings to backfill existing ones.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>
</div>

<h2>Activity</h2>
<div class="table-scroll">
<table>
    <thead>
        <tr>
            <th>Timestamp</th>
            <th>User</th>
            <th>Action</th>
            <th>Entity</th>
            <th>Details</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($history)): ?>
            <?php foreach ($history as $log): ?>
                <tr>
                    <td><?php echo htmlspecialchars($log['created_at']); ?></td>
                    <td><?php echo htmlspecialchars($log['username'] ?? 'System'); ?></td>
                    <td><?php echo htmlspecialchars(ucfirst($log['action'])); ?></td>
                    <td><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $log['entity']))); ?></td>
                    <td><?php echo htmlspecialchars($log['additional_info']); ?></td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="5">No history found for this supplier.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>
</div>

<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>