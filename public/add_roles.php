<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'users.php');

$isHtmx = is_htmx_request();

if (!isset($_SESSION['user_error'])) {
    $_SESSION['user_error'] = [];
}
if (!isset($_SESSION['user_success'])) {
    $_SESSION['user_success'] = '';
}
if (!isset($_SESSION['form_data'])) {
    $_SESSION['form_data'] = [];
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('roles.php');
    if (!checkRole(['roles_add'])) {
        $errors[] = 'Unauthorized access.';
    } else {
        $roleName = trim($_POST['role_name'] ?? '');
        if (!empty($roleName)) {
            $createResult = createRole($pdo, $roleName, $_SESSION['user_id']);
            if ($createResult['success']) {
                if ($isHtmx) {
                    header('HX-Trigger: ' . json_encode([
                        'refreshRoles' => '1',
                        'closeModal'   => 'Role added.',
                    ]));
                    header('Content-Type: text/html; charset=utf-8');
                    echo '<div class="success"><p>' . htmlspecialchars("Role '{$roleName}' added successfully.") . '</p></div>';
                    $_SESSION['form_data'] = [];
                    exit;
                }
                $_SESSION['success_message'] = "Role '{$roleName}' added successfully.";
                $_SESSION['form_data'] = [];
                header('Location: roles.php');
                exit;
            } else {
                if ($createResult['message'] === 'Role name already exists.') {
                    $errors[] = 'Role name already exists.';
                } else {
                    $errors[] = $createResult['message'];
                }
                $_SESSION['form_data'] = [
                    'role_name' => $roleName
                ];
            }
        } else {
            $errors[] = 'Role name cannot be empty.';
        }

        if (!empty($errors)) {
            $_SESSION['user_error'] = $errors;
            if (!$isHtmx) {
                header('Location: add_roles.php');
                exit;
            }
        }
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}

if (!checkRole(['roles_add'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Unauthorized access.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Add Role</h1>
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
<h1>Add Role</h1>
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
<?php if (!empty($_SESSION['user_success'])): ?>
<div class="success">
    <p><?php echo htmlspecialchars($_SESSION['user_success']); ?></p>
</div>
<?php
    unset($_SESSION['user_success']);
endif;
?>
<div class="form-container">
    <form action="add_roles.php" method="POST" <?php echo $isHtmx ? 'hx-post="add_roles.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <label for="role_name">Role Name</label>
        <input type="text" id="role_name" name="role_name" required value="<?php echo isset($_SESSION['form_data']['role_name']) ? htmlspecialchars($_SESSION['form_data']['role_name']) : ''; ?>">
        <div class="button-group">
            <button type="submit" name="add_role">Add Role</button>
            <?php if (!$isHtmx): ?>
            <a href="roles.php" class="button">Back</a>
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