<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_clients.php');
$clientConfig = require_once(CONFIG_PATH . 'client/config.php');

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['success_message'], $_SESSION['error_message'], $_SESSION['error_message_client']);
}
$errors = [];

if (!checkRole(['clients_add'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied to add clients.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $_SESSION['error_message_client'] = $_SESSION['error_message'] ?? 'Access denied to add clients.';
    unset($_SESSION['error_message']);
    header('Location: manage_clients.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('manage_clients.php');
    $client_account_code = trim($_POST['client_account_code']);
    $client_name = trim($_POST['client_name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $client_information = trim($_POST['client_information']);

    $data = [
        'client_account_code' => $client_account_code,
        'client_name' => $client_name,
        'phone' => $phone,
        'email' => $email,
        'client_information' => $client_information,
    ];

    $result = createClient($pdo, $data, $_SESSION['user_id']);

    if ($result['success']) {
        if ($isHtmx) {
            $_SESSION['highlight_id'] = $result['id'];
            header('HX-Trigger: ' . json_encode([
                'refreshClients' => '1',
                'closeModal'     => 'Client added.',
            ]));
            header('Content-Type: text/html; charset=utf-8');
            echo '<div class="success"><p>' . htmlspecialchars($result['message']) . '</p></div>';
            exit;
        }
        $_SESSION['success_message'] = $result['message'];
        header('Location: manage_clients.php?highlight_id=' . urlencode((string)$result['id']));
        exit;
    } else {
        $errors[] = $result['message'];
    }

}

if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');

$client_account_code = isset($_POST['client_account_code']) ? $_POST['client_account_code'] : '';
$client_name = isset($_POST['client_name']) ? $_POST['client_name'] : '';
$phone = isset($_POST['phone']) ? $_POST['phone'] : '';
$email = isset($_POST['email']) ? $_POST['email'] : '';
$client_information = isset($_POST['client_information']) ? $_POST['client_information'] : '';
?>
<?php if (!$isHtmx): ?>
<h1>Add New Client</h1>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!$isHtmx && isset($_SESSION['success_message'])): ?>
<div class="success">
    <p><?php echo htmlspecialchars($_SESSION['success_message']); ?></p>
</div>
<?php unset($_SESSION['success_message']); ?>
<?php endif; ?>

<div class="form-container">
    <form action="add_client.php" method="POST" <?php echo $isHtmx ? 'hx-post="add_client.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <?php renderInput('text', 'client_account_code', 'Client Account Code', htmlspecialchars($client_account_code), true, ['maxlength' => 20, 'pattern' => '^[a-zA-Z0-9_\-]+$', 'title' => 'Letters, numbers, underscore, hyphen only.']); ?>
        <?php renderInput('text', 'client_name', 'Client Name', htmlspecialchars($client_name), true); ?>
        <?php renderInput('tel', 'phone', 'Phone Number', htmlspecialchars($phone)); ?>
        <?php renderInput('email', 'email', 'Email Address', htmlspecialchars($email)); ?>
        <?php renderTextarea('client_information', 'Client Information (Address, Notes, etc.)', htmlspecialchars($client_information)); ?>

        <div class="button-group">
            <button type="submit" class="button">Add Client</button>
            <?php if (!$isHtmx): ?>
            <a href="manage_clients.php" class="button">Cancel</a>
            <?php endif; ?>
        </div>
    </form>
</div>
<style>
    #client_information {
        height: 150px;
    }
</style>
<?php if (!$isHtmx): ?>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>