<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_clients.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: client_requests.php');
    exit;
}

if (!checkRole(['client_requests_convert'])) {
    $_SESSION['error_message_request'] = $_SESSION['error_message'] ?? 'Access denied to convert documents.';
    header('Location: client_requests.php');
    exit;
}

$requestId = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
$convertTo = $_POST['convert_to'] ?? '';

if (!$requestId) {
    $_SESSION['error_message_request'] = 'Invalid request ID for conversion.';
    header('Location: client_requests.php');
    exit;
}

$request = getClientRequest($pdo, $requestId);
if (!$request) {
    $_SESSION['error_message_request'] = 'Request not found for conversion.';
    header('Location: client_requests.php');
    exit;
}

if ($convertTo === 'process') {
    $processType = $_POST['process_type'] ?? '';
    if (empty($processType)) {
        $_SESSION['error_message_request'] = "Please select a process type (Job Card or Delivery Note).";
        header('Location: client_requests.php?highlight_id=' . $requestId);
        exit;
    }

    $queryParams = http_build_query([
        'from_request_id' => $requestId,
        'type' => $processType,
        'order_number' => trim($_POST['order_number'] ?? ''),
        'supplier_number' => trim($_POST['supplier_number'] ?? '')
    ]);
    header('Location: add_process_document.php?' . $queryParams);
    exit;

} elseif ($convertTo === 'invoice') {
    $queryParams = http_build_query([
        'from_request_id' => $requestId,
        'due_date' => trim($_POST['due_date'] ?? ''),
        'order_number' => trim($_POST['order_number_inv'] ?? ''),
        'supplier_number' => trim($_POST['supplier_number_inv'] ?? '')
    ]);
    header('Location: add_invoice.php?' . $queryParams);
    exit;

} else {
    $_SESSION['error_message_request'] = "Invalid conversion type selected.";
    header('Location: client_requests.php?highlight_id=' . $requestId);
    exit;
}
?>
