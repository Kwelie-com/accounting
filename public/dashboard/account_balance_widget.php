<?php
/**
 * Widget Name: Account Watchlist
 * Description: Balances for the key control accounts (cash, receivables, payables).
 * Required Role: accounts
 */

if (!defined('CORE_PATH')) {
    require_once(__DIR__ . '/../components/auth.php');
}
require_once(CORE_PATH . 'accounts.php');

$accounts_to_watch = [
    CASH_BANK_ACC_CODE,
    ACCOUNTS_RECEIVABLE_ACC_CODE,
    ACCOUNTS_PAYABLE_ACC_CODE,
];

$balances = [];
foreach ($accounts_to_watch as $code) {
    $account = getAccount($pdo, $code);
    if ($account) {
        $balances[] = [
            'name' => $account['name'],
            'balance' => calculateAccountBalance($pdo, $code),
        ];
    }
}
?>
<?php if (empty($balances)): ?>
    <div class="w-empty">No watchlist accounts configured.</div>
<?php else: ?>
    <table class="w-list">
        <tbody>
            <?php foreach ($balances as $item): ?>
                <tr>
                    <td><?php echo htmlspecialchars($item['name']); ?></td>
                    <td class="num" style="<?php echo $item['balance'] < 0 ? 'color:var(--color-danger);font-weight:700;' : ''; ?>">
                        <?php echo number_format($item['balance'], 2); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div class="dash-widget-footer">
        <a href="accounts.php" class="button button-sm">Chart of Accounts</a>
    </div>
<?php endif; ?>