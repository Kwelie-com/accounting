<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'financial_periods.php');

$isHtmx = is_htmx_request();
if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');

$errors = [];
$success = '';

if (!checkRole(['financial_period_add'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Unauthorized access.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Add Financial Period</h1>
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('financial_periods.php');
    $name = trim($_POST['name']);
    $startDate = trim($_POST['start_date']);
    $endDate = trim($_POST['end_date']);

    if (empty($name) || empty($startDate) || empty($endDate)) {
        $errors[] = 'Name, Start Date, and End Date are required.';
    }

    if (strtotime($startDate) === false || strtotime($endDate) === false) {
        $errors[] = 'Invalid date format.';
    }

    if (strtotime($startDate) > strtotime($endDate)) {
        $errors[] = 'Start Date cannot be after End Date.';
    }

    if (empty($errors)) {
        $result = createFinancialPeriod($pdo, $name, $startDate, $endDate, $_SESSION['user_id']);
        if (!empty($result['success'])) {
            if ($isHtmx) {
                header('HX-Trigger: ' . json_encode([
                    'refreshFinancialPeriods' => '1',
                    'closeModal'               => 'Financial period added.',
                ]));
                header('Content-Type: text/html; charset=utf-8');
                echo '<div class="success"><p>' . htmlspecialchars('Financial period added successfully.') . '</p></div>';
                exit;
            }
            $success = 'Financial period added successfully.';
        } else {
            $errors[] = $result['message'] ?? 'Failed to add financial period.';
        }
    }
}
?>
<?php if (!$isHtmx): ?>
<h1>Add Financial Period</h1>
<?php endif; ?>
<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
            <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if (!$isHtmx && $success): ?>
    <div class="success">
        <p><?php echo htmlspecialchars($success); ?></p>
        <a href="financial_periods.php" class="button">Back to Financial Periods</a>
    </div>
<?php else: ?>
    <div class="form-container">
        <form action="add_financial_period.php" method="POST" <?php echo $isHtmx ? 'hx-post="add_financial_period.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
            <?php echo csrf_field(); ?>
            <?php
            renderInput('text', 'name', 'Name', $_POST['name'] ?? '', true);
            renderInput('date', 'start_date', 'Start Date', $_POST['start_date'] ?? '', true);
            renderInput('date', 'end_date', 'End Date', $_POST['end_date'] ?? '', true);
            ?>
            <div class="button-group">
                <button type="submit">Add Financial Period</button>
                <?php if (!$isHtmx): ?>
                <a href="financial_periods.php" class="button">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
<?php endif; ?>
<?php if (!$isHtmx): ?>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>