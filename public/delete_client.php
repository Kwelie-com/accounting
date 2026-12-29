<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_clients.php');

$clientId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$clientId) {
    $_SESSION['error_message_client'] = 'Invalid client ID for deletion.';
    header('Location: manage_clients.php');
    exit;
}

if (!checkRole(['clients_delete'])) {
    $_SESSION['error_message_client'] = $_SESSION['error_message'] ?? 'Access denied to delete clients.';
    header('Location: manage_clients.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = deleteClient($pdo, $clientId, $_SESSION['user_id']);
    if ($result['success']) {
        $_SESSION['success_message'] = $result['message'];
    } else {
        $_SESSION['error_message_client'] = $result['message'];
    }
} else {
     $_SESSION['error_message_client'] = 'Invalid request method for deletion.';
}

header('Location: manage_clients.php');
exit;
?>
