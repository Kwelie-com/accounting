<?php
require_once(__DIR__ . '/../../../components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    if ($_GET['ajax'] === 'list_suppliers') {
        $suppliersData = listSuppliers($pdo, [], 1, 1000);
        $output = [];
        foreach ($suppliersData['data'] as $s) {
            $output[] = [
                'id' => (string)$s['id'],
                'name' => $s['supplier_name'] . ' - ' . $s['supplier_account_code']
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
    $sid = $_POST['supplier_id'] ?? '';
    $asOf = $_POST['as_of_date'] ?? date('Y-m-d');

    if (empty($sid)) {
        echo json_encode(['success' => false, 'message' => 'Supplier ID is required.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'supplier_id' => $sid,
            'as_of_date' => $asOf
        ]
    ]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid request method.']);