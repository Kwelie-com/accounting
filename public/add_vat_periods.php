<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'vat_periods.php');

$isHtmx = is_htmx_request();

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('vat_periods.php');
    if (!checkRole(['vat_period_add'])) {
        $errors[] = $_SESSION['error_message'];
    } else {
        $name = trim($_POST['name']);
        $start_date = trim($_POST['start_date']);
        $end_date = trim($_POST['end_date']);

        if (empty($name) || empty($start_date) || empty($end_date)) {
            $errors[] = 'All fields are required.';
        } elseif (strtotime($start_date) > strtotime($end_date)) {
            $errors[] = 'Start date cannot be after end date.';
        }

        $existingPeriods = listVATPeriods($pdo);
        foreach ($existingPeriods as $period) {
            if ((strtotime($start_date) <= strtotime($period['end_date'])) && (strtotime($end_date) >= strtotime($period['start_date']))) {
                $errors[] = 'The date range overlaps with an existing VAT period.';
                break;
            }
        }

        if (empty($errors)) {
            $vatPeriodId = createVATPeriod($pdo, $name, $start_date, $end_date, $_SESSION['user_id']);
            if ($vatPeriodId) {
                if ($isHtmx) {
                    header('HX-Trigger: ' . json_encode([
                        'refreshVatPeriods' => '1',
                        'closeModal'         => 'VAT Period added.',
                    ]));
                    header('Content-Type: text/html; charset=utf-8');
                    echo '<div class="success"><p>' . htmlspecialchars('VAT Period added successfully.') . '</p></div>';
                    exit;
                }
                $_SESSION['success_message'] = 'VAT Period added successfully.';
                header('Location: vat_periods.php');
                exit;
            } else {
                $errors[] = 'Failed to add VAT Period.';
            }
        }
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}

if (!checkRole(['vat_period_add'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
    ?>
    <h1>Add VAT Period</h1>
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
?>
<?php if (!$isHtmx): ?>
<h1>Add VAT Period</h1>
<?php endif; ?>
<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
            <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<div class="form-container">
    <form action="add_vat_periods.php" method="POST" <?php echo $isHtmx ? 'hx-post="add_vat_periods.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <label for="name">VAT Period Name</label>
        <input type="text" id="name" name="name" value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>" required>

        <label for="start_date">Start Date</label>
        <input type="date" id="start_date" name="start_date" value="<?php echo isset($_POST['start_date']) ? htmlspecialchars($_POST['start_date']) : ''; ?>" required>

        <label for="end_date">End Date</label>
        <input type="date" id="end_date" name="end_date" value="<?php echo isset($_POST['end_date']) ? htmlspecialchars($_POST['end_date']) : ''; ?>" required>

        <div class="button-group">
            <button type="submit">Add VAT Period</button>
            <?php if (!$isHtmx): ?>
            <a href="vat_periods.php" class="button">Back</a>
            <?php endif; ?>
        </div>
    </form>
</div>
<?php if (!$isHtmx): ?>
<?php require_once('components/footer.php'); ?>
<?php endif;