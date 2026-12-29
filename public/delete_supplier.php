<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');

$supplierId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$supplierId) {
    $_SESSION['error_message_supplier'] = 'Invalid supplier ID for deletion.';
    header('Location: manage_suppliers.php');
    exit;
}

if (!checkRole(['suppliers_delete'])) {
    $_SESSION['error_message_supplier'] = $_SESSION['error_message'] ?? 'Access denied to delete suppliers.';
    header('Location: manage_suppliers.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = deleteSupplier($pdo, $supplierId, $_SESSION['user_id']);
    if ($result['success']) {
        $_SESSION['success_message'] = $result['message'];
    } else {
        $_SESSION['error_message_supplier'] = $result['message'];
    }
} else {
     $_SESSION['error_message_supplier'] = 'Invalid request method for deletion.';
}

header('Location: manage_suppliers.php');
exit;
?>