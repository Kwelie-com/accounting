<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'users.php');

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['success_message'], $_SESSION['error_message']);
}
if (!$isHtmx) {
    require_once('components/header.php');
}
$errors = [];
$success = [];

if (!checkRole(['roles'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
    ?>
    <h1>Manage Roles</h1>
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
    csrf_require('roles.php');
    if (isset($_POST['delete_role_id']) && hasRole('roles_delete')) {
        $roleId = (int)$_POST['delete_role_id'];
        if ($roleId > 0) {
            $result = deleteRole($pdo, $roleId, $_SESSION['user_id']);
            if ($result) {
                $success = 'Role deleted successfully.';
            } else {
                $errors[] = 'Failed to delete role.';
            }
        }
    }
}

$roles = listRoles($pdo);

if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
?>
<?php if (!$isHtmx): ?>
<h1>Manage Roles</h1>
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
    <?php if (hasRole('roles_add')): ?>
        <button type="button" class="button" onclick="openModal()" hx-get="add_roles.php" hx-target="#modal-host" hx-swap="innerHTML">Add Role</button>
    <?php endif; ?>
</div>

<div id="app-modal" class="app-modal">
    <div class="app-modal-content">
        <button type="button" class="app-modal-close" aria-label="Close">&times;</button>
        <div id="modal-host"></div>
    </div>
</div>
<?php endif; ?>

<div id="roles-table-fragment" hx-get="roles.php" hx-trigger="refresh" hx-target="this" hx-swap="innerHTML" hx-select="#roles-table-fragment">
<table>
<thead>
<tr>
    <th>Role Name</th>
    <th>Actions</th>
</tr>
</thead>
<tbody>
<?php foreach ($roles as $role): ?>
<tr>
    <td><?php echo htmlspecialchars($role['name']); ?></td>
    <td>
        <?php
$roleDeletable = isset($role['is_system']) && $role['is_system'] != 1 && (int)($role['module_id'] ?? 0) === 0;
?>
        <?php if (hasRole('roles_delete') && $roleDeletable): ?>
            <form action="roles.php" method="POST" style="display:inline;">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="delete_role_id" value="<?php echo $role['id']; ?>">
                <button type="submit" class="button delete-button" onclick="return confirm('Are you sure you want to delete this role?');">Delete</button>
            </form>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<?php if (!$isHtmx): ?>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/modal.css?v=<?php echo filemtime(__DIR__ . '/css/modal.css'); ?>">
<script src="js/modal.js?v=<?php echo filemtime(__DIR__ . '/js/modal.js'); ?>" defer></script>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>