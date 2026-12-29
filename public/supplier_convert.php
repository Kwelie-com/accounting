<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: purchase_requests.php');
    exit;
}

if (!checkRole(['purchase_requests_convert'])) {
    $_SESSION['error_message_request'] = $_SESSION['error_message'] ?? 'Access denied to convert documents.';
    header('Location: purchase_requests.php');
    exit;
}

$requestId = filter_input(INPUT_POST, 'request_id', FILTER_VALIDATE_INT);
$convertTo = $_POST['convert_to'] ?? '';

if (!$requestId) {
    $_SESSION['error_message_request'] = 'Invalid request ID for conversion.';
    header('Location: purchase_requests.php');
    exit;
}

$request = getPurchaseRequest($pdo, $requestId);
if (!$request) {
    $_SESSION['error_message_request'] = 'Request not found for conversion.';
    header('Location: purchase_requests.php');
    exit;
}

if ($convertTo === 'to_supplier_quote') {
    $queryParams = http_build_query([
        'from_request_id' => $requestId,
        'type' => 'supplier_quote'
    ]);
    header('Location: add_purchase_request.php?' . $queryParams);
    exit;

} elseif ($convertTo === 'to_purchase_order') {
    $queryParams = http_build_query([
        'from_request_id' => $requestId,
        'type' => 'purchase_order'
    ]);
    header('Location: add_purchase_request.php?' . $queryParams);
    exit;

} elseif ($convertTo === 'to_goods_receipt') {
    if (!checkRole(['goods_receipts_convert'])) {
        $_SESSION['error_message_request'] = $_SESSION['error_message'] ?? 'Access denied to convert to goods receipt.';
        header('Location: purchase_requests.php?highlight_id=' . $requestId);
        exit;
    }
    $queryParams = http_build_query([
        'from_request_id' => $requestId,
        'type' => 'goods_receipt'
    ]);
    header('Location: add_goods_receipt.php?' . $queryParams);
    exit;

} elseif ($convertTo === 'to_supplier_invoice') {
    if (!checkRole(['supplier_invoices_add'])) {
        $_SESSION['error_message_request'] = $_SESSION['error_message'] ?? 'Access denied to convert to supplier invoice.';
        header('Location: purchase_requests.php?highlight_id=' . $requestId);
        exit;
    }
    $queryParams = http_build_query([
        'from_request_id' => $requestId
    ]);
    header('Location: add_supplier_invoice.php?' . $queryParams);
    exit;

} else {
    $_SESSION['error_message_request'] = "Invalid conversion type selected.";
    header('Location: purchase_requests.php?highlight_id=' . $requestId);
    exit;
}
?>