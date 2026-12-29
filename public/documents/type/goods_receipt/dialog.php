<?php
require_once(__DIR__ . '/../../../components/auth.php');
require_once(CORE_PATH . 'core_suppliers.php');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    if ($_GET['ajax'] === 'list_goods_receipts') {
        if (!isset($pdo)) {
            try {
                $pdo = new PDO('sqlite:' . DB_FILE);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'DB connection error in dialog.']);
                exit;
            }
        }
        $receiptsData = listGoodsReceipts($pdo, ['is_deleted' => 0], 1, 1000);
        $output = [];
        foreach ($receiptsData['data'] as $g) {
            $output[] = [
                'id' => (string)$g['id'],
                'name' => $g['gr_number'] . ' - ' . $g['supplier_name']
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
    $grId = $_POST['gr_id'] ?? '';
    echo json_encode([
        'success' => true,
        'data' => [
            'gr_id' => $grId
        ]
    ]);
    exit;
}
echo json_encode(['success' => false, 'message' => 'Invalid request method.']);