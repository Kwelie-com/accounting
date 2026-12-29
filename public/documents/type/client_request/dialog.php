<?php
require_once(__DIR__ . '/../../../components/auth.php');
require_once(CORE_PATH . 'core_clients.php');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    if ($_GET['ajax'] === 'list_client_requests_all_types') {
        if (!isset($pdo)) {
            try {
                $pdo = new PDO('sqlite:' . DB_FILE);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'DB connection error in dialog.']);
                exit;
            }
        }
        $requestsData = listClientRequests($pdo, ['is_deleted' => 0], 1, 1000);
        $output = [];
        foreach ($requestsData['data'] as $req) {
            $docTypeLabel = ucfirst(str_replace('_', ' ', $req['document_type']));
            $output[] = [
                'id' => (string)$req['id'],
                'name' => $req['request_number'] . ($req['revision_number'] > 0 ? '_rev'.$req['revision_number'] : '') . ' - ' . $docTypeLabel . ' - ' . $req['client_name']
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
    $requestId = $_POST['request_id'] ?? '';
    echo json_encode([
        'success' => true,
        'data' => [
            'request_id' => $requestId
        ]
    ]);
    exit;
}
echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
