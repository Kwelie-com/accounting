<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'users.php');
$isHtmx = is_htmx_request();

$errors = isset($_SESSION['user_error']) ? $_SESSION['user_error'] : [];
unset($_SESSION['user_error']);
$success = isset($_SESSION['user_success']) ? $_SESSION['user_success'] : '';
unset($_SESSION['user_success']);
if (!isset($_SESSION['form_data'])) {
    $_SESSION['form_data'] = [];
}
if ($isHtmx) {
    $_SESSION['form_data'] = [];
    $errors = [];
    $success = '';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('users.php');
    if (!checkRole(['users_add'])) {
        $errors[] = $_SESSION['error_message'];
    } else {
        $username = trim($_POST['username']);
        $email = trim($_POST['email']);
        $isAuth = isset($_POST['is_auth']) ? 1 : 0;
        $roles = $_POST['roles'] ?? [];

        $errors = [];

        if (empty($username) || empty($email)) {
            $errors[] = 'Username and Email are required.';
        } else {
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
                $errors[] = 'Username can only contain letters, numbers, and underscores.';
            }
            if (strlen($username) > 50) {
                $errors[] = 'Username must be less than 50 characters.';
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please provide a valid email address.';
            }
            if (strlen($email) > 100) {
                $errors[] = 'Email must be less than 100 characters.';
            }
        }

        if (empty($errors)) {
            try {
                $randomBytes = random_bytes(5);
                $generatedPassword = bin2hex($randomBytes);
            } catch (Exception $e) {
                $errors[] = 'Failed to generate a secure password.';
                logError($pdo, 'Password Generation Error: ' . $e->getMessage());
            }

            if (empty($errors)) {
                $createResult = createUser($pdo, $username, $generatedPassword, $email, $_SESSION['user_id']);
                if ($createResult['success']) {
                    $userId = $createResult['user_id'];

                    $stmt = $pdo->prepare("DELETE FROM user_roles WHERE user_id = ?");
                    $stmt->execute([$userId]);

                    $assignRolesSuccess = true;
                    foreach ($roles as $roleId) {
                        $assignResult = assignUserRole($pdo, $userId, $roleId, $_SESSION['user_id']);
                        if (!$assignResult) {
                            $assignRolesSuccess = false;
                            $errors[] = 'Failed to assign one or more roles.';
                            break;
                        }
                    }

                    if ($assignRolesSuccess) {
                        if ($isHtmx) {
                            header('HX-Trigger: ' . json_encode(['refreshUsers' => '1']));
                            header('Content-Type: text/html; charset=utf-8');
                            echo '<div class="success"><p>User created successfully.</p>'
                               . '<p>Generated password: <strong>' . htmlspecialchars($generatedPassword) . '</strong></p>'
                               . '<div class="button-group"><button type="button" class="button" onclick="closeModal()">Done</button></div>'
                               . '</div>';
                            exit;
                        }
                        $_SESSION['user_success'] = ($createResult['message'] === 'User created successfully.' ? 'User created' : 'User updated') . ' successfully. Generated password: <strong>' . htmlspecialchars($generatedPassword) . '</strong>';
                        $_SESSION['form_data'] = [];
                        header('Location: add_user.php');
                        exit;
                    } else {
                        logError($pdo, 'Role Assignment Failed for User ID: ' . $userId);
                    }
                } else {
                    $errors[] = $createResult['message'];
                }
            }
        }

        if (!empty($errors)) {
            if (!$isHtmx) {
                $_SESSION['user_error'] = $errors;
                $_SESSION['form_data'] = [
                    'username' => $username,
                    'email' => $email,
                    'is_auth' => $isAuth,
                    'roles' => $roles
                ];
                header('Location: add_user.php');
                exit;
            }
        }
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}

if (!checkRole(['users_add'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors = [];
    if (isset($_SESSION['error_message'])) {
        $errors[] = $_SESSION['error_message'];
        unset($_SESSION['error_message']);
    }
    ?>
    <h1>Add User</h1>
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

if (!saasFeature('user_add')) {
    if ($isHtmx) {
        echo '<div class="alert"><p>User accounts are added from your KWELIE client area.</p></div>';
        exit;
    }
    ?>
    <h1>Add User</h1>
    <div class="alert"><p>User accounts are added from your KWELIE client area.</p></div>
    <?php require_once('components/footer.php'); ?>
    <?php
    exit;
}

$rolesList = getAllRoles($pdo);
?>
<?php if (!$isHtmx): ?>
<h1>Add User</h1>
<?php endif; ?>
<?php
$hasSuccess = !empty($success);
$hasError = !empty($errors);

if ($hasSuccess):
?>
    <div class="success">
        <p><?php echo $success; ?></p>
        <a href="users.php" class="button">Back to Users</a>
    </div>
    <?php
endif;

if ($hasError):
?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
            <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
    <?php
endif;

$showForm = !$hasSuccess;
?>
<?php if ($showForm): ?>
    <div class="form-container">
        <form action="add_user.php" method="POST" <?php echo $isHtmx ? 'hx-post="add_user.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
            <?php echo csrf_field(); ?>
            <label for="username">Username</label>
            <input type="text" id="username" name="username"
                value="<?php
                    echo isset($_SESSION['form_data']['username']) ? htmlspecialchars($_SESSION['form_data']['username']) : (isset($username) ? htmlspecialchars($username) : '');
                ?>"
                required>

            <label for="email">Email</label>
            <input type="email" id="email" name="email"
                value="<?php
                    echo isset($_SESSION['form_data']['email']) ? htmlspecialchars($_SESSION['form_data']['email']) : (isset($email) ? htmlspecialchars($email) : '');
                ?>"
                required>

            <label for="is_auth">Authorize User</label>
            <input type="checkbox" id="is_auth" name="is_auth"
                <?php
                    $isAuthValue = isset($_SESSION['form_data']['is_auth']) ? $_SESSION['form_data']['is_auth'] : (isset($isAuth) ? $isAuth : 0);
                    echo $isAuthValue ? 'checked' : '';
                ?>>

            <label>Roles</label>
            <?php
                $selectedRoles = isset($_SESSION['form_data']['roles']) ? $_SESSION['form_data']['roles'] : (isset($roles) ? $roles : []);
                foreach ($rolesList as $role):
            ?>
                <label>
                    <input type="checkbox" name="roles[]" value="<?php echo htmlspecialchars($role['id']); ?>"
                        <?php echo in_array($role['id'], $selectedRoles) ? 'checked' : ''; ?>>
                    <?php echo htmlspecialchars($role['name']); ?>
                </label><br>
            <?php endforeach; ?>

            <div class="button-group">
                <button type="submit">Add User</button>
                <?php if (!$isHtmx): ?><a href="users.php" class="button">Back</a><?php endif; ?>
            </div>
        </form>
    </div>
    <?php
        unset($_SESSION['form_data']);
    ?>
<?php endif; ?>

<?php if (!$isHtmx): ?>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>
