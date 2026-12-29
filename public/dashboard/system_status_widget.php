<?php
/**
 * Widget Name: System Status
 * Description: Application version and the last update-check time.
 * Required Role: admin
 */

if (!defined('CORE_PATH')) {
    require_once(__DIR__ . '/../components/auth.php');
}
require_once(CORE_PATH . 'system_settings.php');

$currentVersion = trim((string)@file_get_contents(PRIVATE_PATH . '/data/version.txt'));
$lastCheckRaw   = setting_get($pdo, 'last_update_check', '');
$lastCheck      = $lastCheckRaw !== '' ? (int)$lastCheckRaw : 0;
$checkedRecently = $lastCheck > 0 && (time() - $lastCheck) < 86400;
?>
<div class="w-period-row">
    <div>
        <div class="w-period-name">Version <?php echo htmlspecialchars($currentVersion); ?></div>
        <div class="w-period-dates">KWELIE Double Entry Accounting</div>
    </div>
    <span class="w-status-pill <?php echo $checkedRecently ? 'ok' : 'upd'; ?>">
        <?php echo $checkedRecently ? 'Up to date' : 'Check due'; ?>
    </span>
</div>
<div class="w-period-row">
    <div>
        <div class="w-period-dates">
            <?php if ($lastCheck > 0): ?>
                Last update check: <?php echo htmlspecialchars(date('Y-m-d H:i', $lastCheck)); ?>
            <?php else: ?>
                No update check recorded yet.
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="dash-widget-footer">
    <a href="update_manager.php" class="button button-sm">Update Manager</a>
</div>