<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'users.php');
require_once('components/form_component.php');
$isHtmx = is_htmx_request();
if (!$isHtmx) {
    require_once('components/header.php');
}
$errors = [];
$success = '';

$userId = $_SESSION['user_id'] ?? 0;
$userRoles = $_SESSION['roles'] ?? [];

if (!checkRole(['users'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Manage Users</h1>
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
    if (!csrf_verify()) {
        $errors[] = 'Security token missing or invalid. Please retry the action.';
    } elseif (isset($_POST['authorize_user_id']) && hasRole('users')) {
        $authorizeUserId = (int)$_POST['authorize_user_id'];
        if ($authorizeUserId > 0) {
            $result = updateUser($pdo, $authorizeUserId, ['is_auth' => 1], $_SESSION['user_id']);
            if ($result) {
                $success = 'User has been authorized successfully.';
            } else {
                $errors[] = 'Failed to authorize user.';
            }
        }
    } elseif (isset($_POST['delete_user_id']) && hasRole('users_delete') && saasFeature('user_delete')) {
        $deleteUserId = (int)$_POST['delete_user_id'];
        if ($deleteUserId > 0) {
            $result = deleteUser($pdo, $deleteUserId, $_SESSION['user_id']);
            if ($result) {
                $success = 'User has been deleted successfully.';
            } else {
                $errors[] = 'Failed to delete user.';
            }
        }
    } elseif (isset($_POST['reset_user_id']) && hasRole('users_reset')) {
        $resetUserId = (int)$_POST['reset_user_id'];
        if ($resetUserId > 0) {
            $isTargetAdmin = false;
            if (!saasFeature('admin_reset')) {
                $st = $pdo->prepare("SELECT is_system FROM users WHERE id = ?");
                $st->execute([$resetUserId]);
                $isTargetAdmin = ((int)$st->fetchColumn() === 1);
            }
            if ($isTargetAdmin) {
                $errors[] = 'The administrator password is managed by your KWELIE administrator.';
            } else {
                $newPassword = bin2hex(random_bytes(5));
                $result = updateUser($pdo, $resetUserId, ['password' => $newPassword], $_SESSION['user_id']);
                if ($result) {
                    $success = 'Password reset successfully. New password: ' . htmlspecialchars($newPassword);
                } else {
                    $errors[] = 'Failed to reset password.';
                }
            }
        }
    }
}

$users = listUsers($pdo);
?>
<h1>Manage Users</h1>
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
    <?php
    ?>
    <?php if (hasRole('users_add') && saasFeature('user_add')): ?>
        <button type="button" class="button" onclick="openModal()" hx-get="add_user.php" hx-target="#modal-host" hx-swap="innerHTML">Add User</button>
    <?php endif; ?>
    <?php if (hasRole('roles')): ?>
        <a href="roles.php" class="button">Manage Roles</a>
    <?php endif; ?>
    <?php
    ?>
    <?php if (hasRole('users_add') && !saasFeature('user_add')): ?>
        <button type="button" class="button" onclick="openModal()" hx-get="add_users_saas_modal.php" hx-target="#modal-host" hx-swap="innerHTML">Add Users</button>
    <?php endif; ?>
</div>
<div id="users-table-fragment" hx-get="users.php" hx-trigger="refresh" hx-target="this" hx-swap="innerHTML" hx-select="#users-table-fragment">
<div class="table-scroll">
<table>
<thead>
<tr>
    <th>Username</th>
    <th>Email</th>
    <th>Authorized</th>
    <th>Roles</th>
    <th>Actions</th>
</tr>
</thead>
<tbody>
<?php foreach ($users as $user): ?>
<?php
    $userRolesList = getUserRoles($pdo, $user['id']);
    $isAuth = $user['is_auth'] == 1 ? 'Yes' : 'No';
    $isSystem = isset($user['is_system']) ? (int)$user['is_system'] : 0;
?>
<tr>
    <td><?php echo htmlspecialchars($user['username']); ?></td>
    <td><?php echo htmlspecialchars($user['email']); ?></td>
    <td><?php echo $isAuth; ?></td>
    <td><?php echo htmlspecialchars(implode(', ', $userRolesList)); ?></td>
    <td>
        <?php if ($isSystem !== 1): ?>
            <?php if ($user['is_auth'] == 0 && hasRole('users')): ?>
                <form action="users.php" method="POST" style="display:inline;">
                    <input type="hidden" name="authorize_user_id" value="<?php echo $user['id']; ?>">
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="button">Authorize</button>
                </form>
            <?php endif; ?>
            <?php if (hasRole('users_edit')): ?>
                <a href="edit_user.php?id=<?php echo $user['id']; ?>" class="button edit-button" onclick="openEditModal(event, 'edit_user.php?id=<?php echo $user['id']; ?>')">Edit</a>
            <?php endif; ?>
            <?php if (hasRole('users_delete') && saasFeature('user_delete')): ?>
                <form action="users.php" method="POST" style="display:inline;">
                    <input type="hidden" name="delete_user_id" value="<?php echo $user['id']; ?>">
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="button delete-button" onclick="return confirm('Are you sure you want to delete this user?');">Delete</button>
                </form>
            <?php endif; ?>
            <?php
            $saasHideReset = !saasFeature('admin_reset') && $isSystem === 1;
            ?>
            <?php if (hasRole('users_reset') && !$saasHideReset): ?>
                <form action="users.php" method="POST" style="display:inline;">
                    <input type="hidden" name="reset_user_id" value="<?php echo $user['id']; ?>">
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="button reset-button" onclick="return confirm('Are you sure you want to reset this user\'s password?');">Reset Password</button>
                </form>
            <?php endif; ?>
        <?php do_action('USERS_PAGE_ACTIONS_COLUMN', ['user' => $user]); ?>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>
<?php if (!$isHtmx): ?>
<div id="app-modal" class="app-modal">
    <div class="app-modal-content">
        <button type="button" class="app-modal-close" aria-label="Close">&times;</button>
        <div id="modal-host"></div>
    </div>
</div>
<link rel="stylesheet" href="css/modal.css?v=<?php echo filemtime(__DIR__ . '/css/modal.css'); ?>">
<script src="js/modal.js?v=<?php echo filemtime(__DIR__ . '/js/modal.js'); ?>" defer></script>
<script>
function openEditModal(event, url) {
    if (event && event.preventDefault) { event.preventDefault(); }
    if (typeof openModal === 'function') { openModal(); }
    if (window.htmx && window.htmx.ajax) {
        window.htmx.ajax('GET', url, { target: '#modal-host', swap: 'innerHTML' });
    }
}
</script>
<?php endif; ?>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<?php if (!$isHtmx): ?>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>
