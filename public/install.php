<?php
require_once(__DIR__ . '/components/config.php');
require_once(REAL_CONFIG_PATH);
require_once(CORE_PATH . 'initialization.php');

require_once(CORE_PATH . 'saas_policy.php');
if (!saasFeature('install_wizard')) {
    http_response_code(403);
    echo 'Installation is disabled on this system.';
    exit;
}

$alreadyInstalled = false;
if (defined('DB_FILE') && file_exists(DB_FILE)) {
    try {
        $checkPdo = new PDO('sqlite:' . DB_FILE);
        $checkPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $hasUsersTable = $checkPdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")->fetchColumn();
        if ($hasUsersTable === 'users') {
            if ((int)$checkPdo->query("SELECT COUNT(*) FROM users")->fetchColumn() > 0) {
                $alreadyInstalled = true;
            }
        }
    } catch (Throwable $e) {
    }
}

$errors = [];
$successMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['install_submit']) && !$alreadyInstalled) {
    $masterUser     = trim($_POST['master_username'] ?? '');
    $masterPass     = trim($_POST['master_password'] ?? '');
    $masterPassConf = trim($_POST['master_password_conf'] ?? '');
    $masterEmail    = trim($_POST['master_email'] ?? '');

    if (!$masterUser || !$masterPass || !$masterPassConf || !$masterEmail) {
        $errors[] = "All fields are required.";
    } elseif ($masterPass !== $masterPassConf) {
        $errors[] = "Passwords do not match.";
    } else {
        if (initializeDatabase($masterUser, $masterPass, $masterEmail)) {
            $successMsg = "Installation completed!";
        } else {
            $errors[] = "Failed to initialize database. Check logs or permissions.";
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>KWELIE Installation</title>
</head>
<body>
    <h1>KWELIE Installation</h1>

    <?php if (!empty($errors)): ?>
        <div style="color:red;">
            <ul>
                <?php foreach($errors as $e) echo "<li>".htmlspecialchars($e)."</li>"; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (!empty($successMsg)): ?>
        <div style="color:green;"><?php echo $successMsg; ?></div>
        <p><a href="index.php">Go to Dashboard</a></p>
    <?php elseif ($alreadyInstalled): ?>
        <p>This system is already installed. To reconfigure, remove the database file
           (<code><?php echo defined('DB_FILE') ? htmlspecialchars(DB_FILE) : ''; ?></code>)
           and run install again, or log in with your administrator account.</p>
        <p><a href="index.php">Go to Dashboard</a></p>
    <?php else: ?>
        <p>Welcome! Please configure your (admin) user:</p>
        <form method="POST" action="install.php">
            <label for="master_username">Administrator Username:</label>
            <input type="text" name="master_username" id="master_username" required>
            <br><br>
            <label for="master_password">Administrator Password:</label>
            <input type="password" name="master_password" id="master_password" required>
            <button type="button" onclick="togglePasswordVisibility('master_password', this)">Show</button>
            <br><br>
            <label for="master_password_conf">Confirm Password:</label>
            <input type="password" name="master_password_conf" id="master_password_conf" required>
            <button type="button" onclick="togglePasswordVisibility('master_password_conf', this)">Show</button>
            <br><br>
            <label for="master_email">Administrator Email:</label>
            <input type="email" name="master_email" id="master_email" required>
            <br><br>
            <button type="submit" name="install_submit" value="1">Install</button>
        </form>
        <script>
            function togglePasswordVisibility(fieldId, btn) {
                const field = document.getElementById(fieldId);
                if (field.type === 'password') {
                    field.type = 'text';
                    btn.textContent = 'Hide';
                } else {
                    field.type = 'password';
                    btn.textContent = 'Show';
                }
            }
        </script>
    <?php endif; ?>
</body>
</html>
