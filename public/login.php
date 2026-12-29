<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'users.php');
require_once(CORE_PATH . 'updater.php');
require_once(CORE_PATH . 'system_settings.php');
require_once(CORE_PATH . 'csrf.php');

function safe_return_to(?string $url): ?string {
    if ($url === null || $url === '') return null;
    $url = trim($url);
    if ($url[0] === '/' && strncmp($url, '//', 2) !== 0) {
        return $url;
    }
    return null;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('login.php');
    if (isset($_POST['reset_password'])) {
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (empty($new_password) || empty($confirm_password)) {
            $errors[] = 'Both password fields are required.';
        } elseif ($new_password !== $confirm_password) {
            $errors[] = 'Passwords do not match.';
        } else {
            $user_id = $_SESSION['user_id'];
            if (updateUserPassword($pdo, $user_id, $new_password)) {
                $stmt = $pdo->prepare("UPDATE users SET is_reset = 0 WHERE id = :id");
                $stmt->execute([':id' => $user_id]);

                header('Location: index.php');
                exit;
            } else {
                $errors[] = 'Failed to update password. Please try again.';
            }
        }
    } else {
        $username = trim($_POST['username']);
        $password = $_POST['password'];
        if (authenticateUser($pdo, $username, $password)) {
            regenerate_session();
            $_SESSION['last_activity'] = time();
            $user = getUserByUsername($pdo, $username);
            $_SESSION['username'] = $username;
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['roles'] = getUserRoles($pdo, $user['id']);

            if (isset($user['has_seen_quickstart']) && $user['has_seen_quickstart'] == 0) {
                $_SESSION['show_quickstart'] = true;
            }

            if (in_array('admin', $_SESSION['roles'])) {
                $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'last_update_check'");
                $stmt->execute();
                $lastCheck = $stmt->fetchColumn();

                $isFirstCheck = !$lastCheck;

                $autoCheckEnabled = setting_get($pdo, 'auto_update_check', '1') === '1';
                if ($autoCheckEnabled && ($isFirstCheck || (time() - (int)$lastCheck > 86400))) {
                    $updateInfo = checkForUpdates($pdo);
                    $_SESSION['update_info'] = $updateInfo;

                    if ($isFirstCheck) {
                        $_SESSION['flash_message'] = 'System successfully checked for updates. You will be notified if a new version becomes available.';
                    }

                    if (!empty($updateInfo['update_available'])) {
                        $autoApplyToken = updater_maybe_auto_apply($pdo, $updateInfo);
                        if ($autoApplyToken !== null) {
                            $_SESSION['update_info']['auto_apply_token'] = $autoApplyToken;
                        }
                    }

                    $stmt = $pdo->prepare("INSERT OR REPLACE INTO system_settings (setting_key, setting_value) VALUES ('last_update_check', ?)");
                    $stmt->execute([time()]);
                }
            }

            $userTempDir = __DIR__ . '/temp/' . $username;
            if (is_dir($userTempDir)) {
                $files = glob($userTempDir . '/*');
                foreach ($files as $f) {
                    if (is_file($f)) {
                        @unlink($f);
                    }
                }
            }
            session_write_close();
            if ($user['is_reset'] == 1) {
                header('Location: login.php?reset=1');
                exit;
            } else {
                $returnTo = safe_return_to($_POST['return_to'] ?? null);
                header('Location: ' . ($returnTo !== null ? $returnTo : 'index.php'));
                exit;
            }
        } else {
            $errors[] = 'Invalid username, password, or your account is not yet authorized.';
        }
    }
}

require_once('components/header.php');

?>
<h1>Login</h1>
<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach($errors as $error): ?>
            <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (isset($_GET['reset']) && $_GET['reset'] == 1): ?>
    <div class="form-container">
        <h2 style="text-align:center;">KWELIE double entry accounting system</h2>
        <img src="css/kwelie_logo.png" alt="donnotec_logo" width="300" height="160" style="display: block;margin-left: auto;margin-right: auto;width: 50%;">
        <form action="login.php" method="POST">
            <?php echo csrf_field(); ?>
            <label for="new_password">New Password</label>
            <input type="password" id="new_password" name="new_password" required>

            <label for="confirm_password">Confirm New Password</label>
            <input type="password" id="confirm_password" name="confirm_password" required>

            <button type="submit" name="reset_password">Reset Password</button>
        </form>
    </div>
<?php else: ?>
    <div class="form-container">
        <h2 style="text-align:center;">KWELIE double entry accounting system</h2>
        <img src="css/kwelie_logo.png" alt="donnotec_logo" width="300" height="160" style="display: block;margin-left: auto;margin-right: auto;width: 50%;">
        <form action="login.php" method="POST">
            <?php echo csrf_field(); ?>
            <?php $returnToGet = safe_return_to($_GET['return_to'] ?? null); if ($returnToGet !== null): ?>
            <input type="hidden" name="return_to" value="<?php echo htmlspecialchars($returnToGet, ENT_QUOTES); ?>">
            <?php endif; ?>
            <label for="username">Username</label>
            <input type="text" id="username" name="username" required>

            <label for="password">Password</label>
            <input type="password" id="password" name="password" required>

            <button type="submit">Login</button>
        </form>
    </div>
<?php endif; ?>

<?php require_once('components/footer.php'); ?>
