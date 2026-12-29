<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'audit_logs.php');

$isHtmx = is_htmx_request();

if (!isset($_SESSION['user_error'])) { $_SESSION['user_error'] = []; }
if (!isset($_SESSION['form_data']))  { $_SESSION['form_data']  = []; }
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('audit_logs.php');
    if (!checkRole(['audit_logs_add'])) {
        $errors[] = 'Access denied. You do not have permission to add audit logs.';
    } else {
        $action = trim($_POST['action'] ?? '');
        $entity = trim($_POST['entity'] ?? '');
        $rawEntityId = trim($_POST['entity_id'] ?? '');
        $entityId = (int)$rawEntityId;
        $additionalInfo = trim($_POST['additional_info'] ?? '');

        if (empty($action) || empty($entity) || $entityId <= 0) {
            $errors[] = 'Action, Entity, and valid Entity ID are required.';
        } elseif (strlen($action) > 100) {
            $errors[] = 'Action must be less than 100 characters.';
        } elseif (strlen($entity) > 100) {
            $errors[] = 'Entity must be less than 100 characters.';
        } elseif (strlen($additionalInfo) > 255) {
            $errors[] = 'Additional Info must be less than 255 characters.';
        }

        if (empty($errors)) {
            $userId = $_SESSION['user_id'];
            $result = createAuditLog($pdo, $userId, $action, $entity, $entityId, $additionalInfo, 0);
            if ($result) {
                if ($isHtmx) {
                    header('HX-Trigger: ' . json_encode([
                        'refreshAuditLogs' => '1',
                        'closeModal'       => 'Audit log added.',
                    ]));
                    header('Content-Type: text/html; charset=utf-8');
                    echo '<div class="success"><p>' . htmlspecialchars("Audit log '{$action}' added successfully.") . '</p></div>';
                    $_SESSION['form_data'] = [];
                    exit;
                }
                $_SESSION['success_message'] = "Audit log '{$action}' added successfully.";
                $_SESSION['form_data'] = [];
                header('Location: audit_logs.php');
                exit;
            } else {
                $errors[] = 'Failed to add audit log.';
            }
        }

        if (!empty($errors)) {
            $_SESSION['user_error'] = $errors;
            $_SESSION['form_data'] = [
                'action'          => $action,
                'entity'          => $entity,
                'entity_id'        => $rawEntityId,
                'additional_info'  => $additionalInfo,
            ];
            if (!$isHtmx) {
                header('Location: add_audit_logs.php');
                exit;
            }
        }
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}

if (!checkRole(['audit_logs_add'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to add audit logs.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Add Audit Log</h1>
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
<h1>Add Audit Log</h1>
<?php endif; ?>
<?php if (!empty($_SESSION['user_error'])): ?>
<div class="alert">
    <?php foreach ($_SESSION['user_error'] as $error): ?>
    <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
</div>
<?php
    unset($_SESSION['user_error']);
endif;
?>
<div class="form-container">
    <form action="add_audit_logs.php" method="POST" <?php echo $isHtmx ? 'hx-post="add_audit_logs.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <label for="action">Action</label>
        <input type="text" id="action" name="action" required value="<?php echo isset($_SESSION['form_data']['action']) ? htmlspecialchars($_SESSION['form_data']['action']) : ''; ?>">

        <label for="entity">Entity</label>
        <input type="text" id="entity" name="entity" required value="<?php echo isset($_SESSION['form_data']['entity']) ? htmlspecialchars($_SESSION['form_data']['entity']) : ''; ?>">

        <label for="entity_id">Entity ID</label>
        <input type="number" id="entity_id" name="entity_id" required min="1" value="<?php echo isset($_SESSION['form_data']['entity_id']) ? htmlspecialchars($_SESSION['form_data']['entity_id']) : ''; ?>">

        <label for="additional_info">Additional Info</label>
        <textarea id="additional_info" name="additional_info"><?php echo isset($_SESSION['form_data']['additional_info']) ? htmlspecialchars($_SESSION['form_data']['additional_info']) : ''; ?></textarea>

        <div class="button-group">
            <button type="submit">Add Audit Log</button>
            <?php if (!$isHtmx): ?>
            <a href="audit_logs.php" class="button">Back</a>
            <?php endif; ?>
        </div>
    </form>
</div>
<?php
    unset($_SESSION['form_data']);
?>
<?php if (!$isHtmx): ?>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>
<?php endif; ?>