<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'users.php');

if (!saasFeature('self_register')) {
    http_response_code(403);
    require_once('components/header.php');
    echo '<h1>Registration disabled</h1>';
    echo '<p>Self-registration is disabled on this system. User accounts are managed by your administrator.</p>';
    echo '<p><a href="login.php">Back to login</a></p>';
    require_once('components/footer.php');
    exit;
}

require_once('components/header.php');

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('register.php');
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirmPassword = $_POST['confirm_password'];

    if (empty($username) || empty($email) || empty($password) || empty($confirmPassword)) {
        $errors[] = 'All fields are required.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    $existingUsers = listUsers($pdo, ['username' => $username]);
    if (!empty($existingUsers)) {
        $errors[] = 'Username is already taken.';
    }

    $existingEmails = listUsers($pdo, ['email' => $email]);
    if (!empty($existingEmails)) {
        $errors[] = 'An account with this email already exists.';
    }

    if (empty($errors)) {
        $userId = createUser($pdo, $username, $password, $email,0);
        if ($userId) {
            $success = 'Registration successful! Your account will be activated after approval.';
        } else {
            $errors[] = 'Registration failed. Please try again.';
        }
    }
}
?>
<h1>Register</h1>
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
        <a href="login.php" class="button">Go to Login</a>
    </div>
<?php else: ?>
    <div class="form-container">
        <h2 style="text-align:center;">KWELIE double entry accounting system</h2>
        <img src="css/kwelie_logo.png" alt="donnotec_logo" width="300" height="160" style="display: block;margin-left: auto;margin-right: auto;width: 50%;">
        <form action="register.php" method="POST">
            <?php echo csrf_field(); ?>
            <label for="username">Username</label>
            <input type="text" id="username" name="username" required>

            <label for="email">Email</label>
            <input type="email" id="email" name="email" required>

            <label for="password">Password</label>
            <input type="password" id="password" name="password" required>

            <label for="confirm_password">Confirm Password</label>
            <input type="password" id="confirm_password" name="confirm_password" required>

            <button type="submit">Register</button>
        </form>
    </div>
<?php endif; ?>
<?php require_once('components/footer.php'); ?>
