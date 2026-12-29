<?php
/**
 * Widget Name: Top Accounts by Balance
 * Description: The five accounts carrying the largest absolute balance, with their type.
 * Required Role: accounts
 */

if (!defined('CORE_PATH')) {
    require_once(__DIR__ . '/../components/auth.php');
}
require_once(CORE_PATH . 'accounts.php');

$topAccounts = [];
try {
    $openingExclude = "AND t.journal_entry_id NOT IN (SELECT id FROM journal_entries WHERE is_opening = 1 AND is_deleted = 0)";
    $stmt = $pdo->prepare(
        "SELECT a.code, a.name, a.account_type,
                COALESCE((SELECT SUM(t.amount) FROM transactions t
                          WHERE t.is_deleted = 0 AND t.debit_account = a.code $openingExclude), 0)
              - COALESCE((SELECT SUM(t.amount) FROM transactions t
                          WHERE t.is_deleted = 0 AND t.credit_account = a.code $openingExclude), 0) AS net
         FROM accounts a
         ORDER BY ABS(
                COALESCE((SELECT SUM(t.amount) FROM transactions t
                          WHERE t.is_deleted = 0 AND t.debit_account = a.code $openingExclude), 0)
              - COALESCE((SELECT SUM(t.amount) FROM transactions t
                          WHERE t.is_deleted = 0 AND t.credit_account = a.code $openingExclude), 0)
         ) DESC"
    );
    $stmt->execute();
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $net = (float)$row['net'];
        if ($net == 0.0) continue;
        $debitNormal = in_array(strtolower($row['account_type']), ['asset', 'expense'], true);
        $topAccounts[] = [
            'name'    => $row['name'],
            'type'    => $row['account_type'],
            'balance' => $debitNormal ? $net : -$net,
        ];
        if (count($topAccounts) === 5) break;
    }
} catch (Exception $e) {
    $topAccounts = [];
}
?>
<?php if (empty($topAccounts)): ?>
    <div class="w-empty">No account balances yet.</div>
<?php else: ?>
    <table class="w-list">
        <thead>
            <tr><th>Account</th><th>Type</th><th class="num">Balance</th></tr>
        </thead>
        <tbody>
            <?php foreach ($topAccounts as $acct): ?>
                <tr>
                    <td class="ellipsis" title="<?php echo htmlspecialchars($acct['name']); ?>"><?php echo htmlspecialchars($acct['name']); ?></td>
                    <td class="muted"><?php echo htmlspecialchars(ucfirst((string)$acct['type'])); ?></td>
                    <td class="num" style="<?php echo $acct['balance'] < 0 ? 'color:var(--color-danger);font-weight:700;' : ''; ?>">
                        <?php echo number_format($acct['balance'], 2); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div class="dash-widget-footer">
        <a href="accounts.php" class="button button-sm">Chart of Accounts</a>
    </div>
<?php endif; ?>