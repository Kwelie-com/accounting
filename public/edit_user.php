<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'users.php');
$isHtmx = is_htmx_request();
$errors = [];
$success = '';

if (!isset($_GET['id']) || empty(trim($_GET['id']))) {
    if ($isHtmx) {
        echo '<div class="alert"><p>Invalid user ID.</p></div>';
        exit;
    }
    $_SESSION['error_message'] = "Invalid user ID.";
    header('Location: users.php');
    exit;
}

$editUserId = (int)$_GET['id'];
$userData = getUser($pdo, $editUserId);

if (!$userData) {
    if ($isHtmx) {
        echo '<div class="alert"><p>User not found.</p></div>';
        exit;
    }
    $_SESSION['error_message'] = "User not found.";
    header('Location: users.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('users.php');
    if (!checkRole(['users_edit'])) {
        $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    } else {
        $email = trim($_POST['email']);
        $isAuth = isset($_POST['is_auth']) ? 1 : 0;
        $roles = $_POST['roles'] ?? [];

        if (empty($email)) {
            $errors[] = 'Email is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please provide a valid email address.';
        } elseif (strlen($email) > 100) {
            $errors[] = 'Email must be less than 100 characters.';
        }

        if ($email !== $userData['email']) {
            $existingEmails = listUsers($pdo, ['email' => $email]);
            if (!empty($existingEmails)) {
                $errors[] = 'An account with this email already exists.';
            }
        }

        if (empty($errors)) {
            $updateData = [
                'email' => $email,
                'is_auth' => $isAuth
            ];
            $result = updateUser($pdo, $editUserId, $updateData, $_SESSION['user_id']);
            if ($result) {
                $removeRolesResult = removeAllUserRoles($pdo, $editUserId, $_SESSION['user_id']);
                if (!$removeRolesResult) {
                    $errors[] = 'Failed to remove existing roles.';
                } else {
                    $assignRolesSuccess = true;
                    foreach ($roles as $roleId) {
                        $assignResult = assignUserRole($pdo, $editUserId, $roleId, $_SESSION['user_id']);
                        if (!$assignResult) {
                            $assignRolesSuccess = false;
                            $errors[] = 'Failed to assign one or more roles.';
                            break;
                        }
                    }

                    if ($assignRolesSuccess) {
                        if ($isHtmx) {
                            header('HX-Trigger: ' . json_encode(['refreshUsers' => '1', 'closeModal' => 'User updated.']));
                            header('Content-Type: text/html; charset=utf-8');
                            echo '<div class="success"><p>User has been updated successfully.</p></div>';
                            exit;
                        }
                        $success = 'User has been updated successfully.';
                        $userData = getUser($pdo, $editUserId);
                    }
                }
            } else {
                $errors[] = 'Failed to update user. Please try again.';
            }
        }
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}

if (!checkRole(['users_edit'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Edit User</h1>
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

$rolesList = getAllRoles($pdo);
$userRolesList = getUserRolesID($pdo, $editUserId);

$isPostError = ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($errors));
$currentEmail = $isPostError ? $email : ($userData['email'] ?? '');
$currentIsAuth = $isPostError ? $isAuth : ($userData['is_auth'] ?? 0);
$currentRoles = $isPostError ? $roles : $userRolesList;
?>
<?php if (!$isHtmx): ?><h1>Edit User</h1><?php endif; ?>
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
    <a href="users.php" class="button">Back to Users</a>
</div>
<?php else: ?>
<div class="form-container">
    <form action="edit_user.php?id=<?php echo $editUserId; ?>" method="POST" <?php echo $isHtmx ? 'hx-post="edit_user.php?id=' . $editUserId . '" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <label for="username">Username</label>
        <p><?php echo htmlspecialchars($userData['username']); ?></p>

        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($currentEmail); ?>" required>

        <label for="is_auth">Authorize User</label>
        <input type="checkbox" id="is_auth" name="is_auth" <?php echo $currentIsAuth == 1 ? 'checked' : ''; ?>>

        <label>Roles</label>
        <?php foreach ($rolesList as $role): ?>
            <label>
                <input type="checkbox" name="roles[]" value="<?php echo $role['id']; ?>" <?php echo in_array($role['id'], $currentRoles) ? 'checked' : ''; ?>>
                <?php echo htmlspecialchars($role['name']); ?>
            </label><br>
        <?php endforeach; ?>
        <?php do_action('EDIT_USER_FORM_BOTTOM', ['user_id' => $editUserId, 'user_data' => $userData]); ?>
        <div class="button-group">
            <button type="submit">Update User</button>
            <?php if (!$isHtmx): ?><a href="users.php" class="button">Back</a><?php endif; ?>
        </div>
    </form>
</div>
<?php endif; ?>
<?php if (!$isHtmx): ?><?php require_once('components/footer.php'); ?><?php endif; ?>
