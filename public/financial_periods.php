<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'financial_periods.php');

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['success_message'], $_SESSION['error_message']);
}
if (!$isHtmx) {
    require_once('components/header.php');
}

$errors = [];
$success = '';

if (!checkRole(['financial_period'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Manage Financial Periods</h1>
    <?php if (!empty($errors)): ?>
        <div class="alert">
            <?php foreach ($errors as $error): ?>
                <p><?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php require_once('components/footer.php'); ?>
    <?php
    exit;
}

function handleOperationResult($result, &$errors, &$success, $defaultError) {
    if (is_array($result) && array_key_exists('success', $result) && array_key_exists('message', $result)) {
        if ($result['success']) {
            $success = $result['message'];
        } else {
            $errors[] = $result['message'];
        }
    } else {
        $errors[] = $defaultError . ' Operation returned unexpected result.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['delete_period_id']) && hasRole('financial_period_delete')) {
        $periodId = (int)$_POST['delete_period_id'];
        if ($periodId > 0) {
            $result = deleteFinancialPeriod($pdo, $periodId, $_SESSION['user_id']);
            handleOperationResult($result, $errors, $success, 'Failed to delete financial period.');
        } else {
            $errors[] = 'Invalid financial period ID for deletion.';
        }
    } elseif (isset($_POST['reopen_period_id']) && hasRole('financial_period_reopen')) {
        $periodId = (int)$_POST['reopen_period_id'];
        if ($periodId > 0) {
            $result = reopenFinancialPeriod($pdo, $periodId, $_SESSION['user_id']);
            handleOperationResult($result, $errors, $success, 'Failed to reopen financial period.');
        } else {
            $errors[] = 'Invalid financial period ID for reopening.';
        }
    }
}

$financialPeriods = listFinancialPeriods($pdo, ['is_deleted' => 0]);
?>
<?php if (!$isHtmx): ?>
<h1>Manage Financial Periods</h1>
<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
            <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="success">
        <p><?php echo htmlspecialchars($success); ?></p>
    </div>
<?php endif; ?>
<div class="button-container">
    <?php if (hasRole('financial_period_add')): ?>
        <button type="button" class="button" onclick="openModal()" hx-get="add_financial_period.php" hx-target="#modal-host" hx-swap="innerHTML">Add Financial Period</button>
    <?php endif; ?>
</div>

<div id="app-modal" class="app-modal">
    <div class="app-modal-content">
        <button type="button" class="app-modal-close" aria-label="Close">&times;</button>
        <div id="modal-host"></div>
    </div>
</div>
<?php endif; ?>

<div id="financial-periods-table-fragment" hx-get="financial_periods.php" hx-trigger="refresh" hx-target="this" hx-swap="innerHTML" hx-select="#financial-periods-table-fragment">
<div class="table-scroll">
<table>
    <thead>
        <tr>
            <th>Name</th>
            <th>Start Date</th>
            <th>End Date</th>
            <th>Status</th>
            <th>Closed At</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($financialPeriods)): ?>
            <?php foreach ($financialPeriods as $period): ?>
                <tr>
                    <td><?php echo htmlspecialchars($period['name']); ?></td>
                    <td><?php echo htmlspecialchars($period['start_date']); ?></td>
                    <td><?php echo htmlspecialchars($period['end_date']); ?></td>
                    <td><?php echo (!empty($period['closed_at']) || !empty($period['is_closed'])) ? '<span style="color: var(--color-status-closed); font-weight:bold;">Closed</span>' : '<span style="color: var(--color-status-open);">Open</span>'; ?></td>
                    <td><?php echo !empty($period['closed_at']) ? htmlspecialchars($period['closed_at']) : '-'; ?></td>
                    <td>
                        <?php if (hasRole('financial_period_update')): ?>
                            <a href="update_financial_period.php?id=<?php echo $period['id']; ?>" class="button edit-button">Edit</a>
                        <?php endif; ?>

                        <?php if ($period['is_closed'] && hasRole('financial_period_reopen')): ?>
                            <form action="financial_periods.php" method="POST" style="display:inline;">
                                <input type="hidden" name="reopen_period_id" value="<?php echo $period['id']; ?>">
                                <button type="submit" class="button reopen-button">Reopen</button>
                            </form>
                        <?php elseif (!$period['is_closed'] && hasRole('financial_period_close')): ?>
                            <a href="year_end.php?period_id=<?php echo htmlspecialchars($period['id']); ?>" class="button close-button">Close</a>
                        <?php endif; ?>

                        <?php if (hasRole('financial_period_delete')): ?>
                            <form action="financial_periods.php" method="POST" style="display:inline;">
                                <input type="hidden" name="delete_period_id" value="<?php echo $period['id']; ?>">
                                <button type="submit" class="button delete-button" onclick="return confirm('Are you sure you want to delete this financial period?');">Delete</button>
                            </form>
                        <?php endif; ?>
                        <?php do_action('FINANCIAL_PERIODS_ACTIONS_COLUMN', ['period' => $period]); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="6">No financial periods available.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>
</div>
</div>

<?php if (!$isHtmx): ?>
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/modal.css?v=<?php echo filemtime(__DIR__ . '/css/modal.css'); ?>">
<script src="js/modal.js?v=<?php echo filemtime(__DIR__ . '/js/modal.js'); ?>" defer></script>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>