<?php
require_once(__DIR__ . '/../../../components/auth.php');
require_once(CORE_PATH . 'core_clients.php');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    if ($_GET['ajax'] === 'list_client_invoices') {
        if (!isset($pdo)) {
            try {
                $pdo = new PDO('sqlite:' . DB_FILE);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'DB connection error in dialog.']);
                exit;
            }
        }
        $invoicesData = listClientInvoices($pdo, ['is_deleted' => 0], 1, 1000);
        $output = [];
        foreach ($invoicesData['data'] as $inv) {
            $output[] = [
                'id' => (string)$inv['id'],
                'name' => $inv['invoice_number'] . ' - ' . $inv['client_name']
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
    $invoiceId = $_POST['invoice_id'] ?? '';
    echo json_encode([
        'success' => true,
        'data' => [
            'invoice_id' => $invoiceId
        ]
    ]);
    exit;
}
echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
