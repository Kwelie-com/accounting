<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_clients.php');
$clientConfig = require_once(CONFIG_PATH . 'client/config.php');

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['success_message'], $_SESSION['error_message'], $_SESSION['error_message_client']);
}
$errors = [];

if (!checkRole(['clients_edit'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied to edit clients.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $_SESSION['error_message_client'] = $_SESSION['error_message'] ?? 'Access denied to edit clients.';
    unset($_SESSION['error_message']);
    header('Location: manage_clients.php');
    exit;
}

$clientId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$clientId) {
    if ($isHtmx) {
        echo '<div class="alert"><p>Invalid client ID.</p></div>';
        exit;
    }
    $_SESSION['error_message_client'] = 'Invalid client ID.';
    header('Location: manage_clients.php');
    exit;
}

$client = getClient($pdo, $clientId);
if (!$client) {
    if ($isHtmx) {
        echo '<div class="alert"><p>Client not found.</p></div>';
        exit;
    }
    $_SESSION['error_message_client'] = 'Client not found.';
    header('Location: manage_clients.php');
    exit;
}

$client_account_code = $client['client_account_code'] ?? '';
$client_name = $client['client_name'] ?? '';
$phone = $client['phone'] ?? '';
$email = $client['email'] ?? '';
$client_information = $client['client_information'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('manage_clients.php');
    $client_name = trim($_POST['client_name']);
    $phone = trim($_POST['phone']);
    $email = trim($_POST['email']);
    $client_information = trim($_POST['client_information']);

    $data = [
        'client_name' => $client_name,
        'phone' => $phone,
        'email' => $email,
        'client_information' => $client_information,
    ];

    $result = updateClient($pdo, $clientId, $data, $_SESSION['user_id']);

    if ($result['success']) {
        if ($isHtmx) {
            $_SESSION['highlight_id'] = $clientId;
            header('HX-Trigger: ' . json_encode([
                'refreshClients' => '1',
                'closeModal'     => 'Client updated.',
            ]));
            header('Content-Type: text/html; charset=utf-8');
            echo '<div class="success"><p>' . htmlspecialchars($result['message']) . '</p></div>';
            exit;
        }
        $_SESSION['success_message'] = $result['message'];
        header('Location: manage_clients.php?highlight_id=' . urlencode((string)$clientId));
        exit;
    } else {
        $errors[] = $result['message'];
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}
require_once('components/form_component.php');
?>
<?php if (!$isHtmx): ?>
<h1>Edit Client: <?php echo htmlspecialchars($client_name); ?> (<?php echo htmlspecialchars($client_account_code); ?>)</h1>
<?php endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>

<div class="form-container">
    <form action="edit_client.php?id=<?php echo urlencode((string)$clientId); ?>" method="POST" <?php echo $isHtmx ? 'hx-post="edit_client.php?id=' . urlencode((string)$clientId) . '" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <label for="client_account_code_display">Client Account Code</label>
        <input type="text" id="client_account_code_display" value="<?php echo htmlspecialchars($client_account_code); ?>" disabled>

        <?php renderInput('text', 'client_name', 'Client Name', htmlspecialchars($client_name), true); ?>
        <?php renderInput('tel', 'phone', 'Phone Number', htmlspecialchars($phone)); ?>
        <?php renderInput('email', 'email', 'Email Address', htmlspecialchars($email)); ?>

        <?php renderTextarea('client_information', 'Client Information (Address, Notes, etc.)', htmlspecialchars($client_information)); ?>

        <div class="button-group">
            <button type="submit" class="button">Save Changes</button>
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