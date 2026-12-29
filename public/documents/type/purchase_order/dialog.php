<?php
require_once(__DIR__ . '/../../../components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    if ($_GET['ajax'] === 'list_purchase_orders') {
        if (!isset($pdo)) {
            try {
                $pdo = new PDO('sqlite:' . DB_FILE);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'DB connection error in dialog.']);
                exit;
            }
        }
        $requestsData = listPurchaseRequests($pdo, ['document_type' => 'purchase_order'], 1, 1000);
        $output = [];
        foreach ($requestsData['data'] as $r) {
            $output[] = [
                'id' => (string)$r['id'],
                'name' => $r['request_number'] . ' - ' . $r['supplier_name']
            ];
        }
        echo json_encode($output);
        exit;
    }
    echo json_encode(['success' => false, 'message' => 'Unknown AJAX action.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $poId = $_POST['po_id'] ?? '';
    echo json_encode([
        'success' => true,
        'data' => [
            'po_id' => $poId
        ]
    ]);
    exit;
}
echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
