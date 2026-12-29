<?php
/**
 * Widget Name: Recent Transactions
 * Description: The five most recent transaction lines with their debit and credit accounts.
 * Required Role: transactions
 */

if (!defined('CORE_PATH')) {
    require_once(__DIR__ . '/../components/auth.php');
}
require_once(CORE_PATH . 'transactions.php');

$recent = [];
try {
    $stmt = $pdo->prepare(
        "SELECT t.transaction_date, t.description, t.amount,
                ad.name AS debit_name, ac.name AS credit_name
         FROM transactions t
         LEFT JOIN accounts ad ON ad.code = t.debit_account
         LEFT JOIN accounts ac ON ac.code = t.credit_account
         WHERE t.is_deleted = 0
         ORDER BY t.transaction_date DESC, t.id DESC
         LIMIT 5"
    );
    $stmt->execute();
    $recent = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $recent = [];
}
?>
<?php if (empty($recent)): ?>
    <div class="w-empty">No transactions yet.</div>
<?php else: ?>
    <table class="w-list">
        <thead>
            <tr><th>Date</th><th>Details</th><th class="num">Amount</th></tr>
        </thead>
        <tbody>
            <?php foreach ($recent as $row):
                $flow = $row['debit_name'] . ' → ' . $row['credit_name'];
                $detail = trim((string)$row['description']);
                if ($detail === '') { $detail = $flow; }
            ?>
                <tr>
                    <td class="nowrap muted"><?php echo htmlspecialchars(substr((string)$row['transaction_date'], 0, 10)); ?></td>
                    <td class="ellipsis" title="<?php echo htmlspecialchars($detail . ' (' . $flow . ')'); ?>">
                        <?php echo htmlspecialchars($detail); ?>
                        <div class="muted"><?php echo htmlspecialchars($flow); ?></div>
                    </td>
                    <td class="num"><?php echo number_format((float)$row['amount'], 2); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div class="dash-widget-footer">
        <a href="transactions.php" class="button button-sm">All Transactions</a>
    </div>
<?php endif; ?>