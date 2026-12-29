<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_clients.php');
require_once('components/header.php');

$clientId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$clientId) {
    $_SESSION['error_message_client'] = 'Invalid client ID.';
    header('Location: manage_clients.php');
    exit;
}

if (!checkRole(['clients_view'])) {
    $_SESSION['error_message_client'] = $_SESSION['error_message'] ?? 'Access denied to view client history.';
    header('Location: manage_clients.php');
    exit;
}

$client = getClient($pdo, $clientId);
if (!$client) {
    $_SESSION['error_message_client'] = 'Client not found.';
    header('Location: manage_clients.php');
    exit;
}

$history = getClientHistory($pdo, $clientId);
$ledger = getClientLedger($pdo, $clientId);
$ledgerTotalDebit = 0.0;
$ledgerTotalCredit = 0.0;
foreach ($ledger as $lrow) {
    $ledgerTotalDebit += $lrow['debit'];
    $ledgerTotalCredit += $lrow['credit'];
}
$ledgerClosingBalance = $ledgerTotalDebit - $ledgerTotalCredit;
?>

<h1>History for Client: <?php echo htmlspecialchars($client['client_name']); ?></h1>

<div class="button-container">
    <a href="manage_clients.php" class="button">Back to Manage Clients</a>
</div>

<h2>Ledger</h2>
<p>Every transaction line on this client's AR account, oldest first. A positive balance means the client owes us.</p>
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
                <td colspan="5">No ledger entries yet. New transactions on this client's AR account will appear here automatically; use "Rebuild ledger" in Settings to backfill existing ones.</td>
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
                <td colspan="5">No history found for this client.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>
</div>

<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>
