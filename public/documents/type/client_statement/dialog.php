<?php
require_once(__DIR__ . '/../../../components/auth.php');
require_once(CORE_PATH . 'core_clients.php');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    if ($_GET['ajax'] === 'list_clients') {
        $clientsData = listClients($pdo, [], 1, 10000);
        $output = [];
        foreach ($clientsData['data'] as $client) {
            $output[] = [
                'id' => (string)$client['id'],
                'name' => $client['client_name'] . ' (' . $client['client_account_code'] . ')'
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
    $clientId = $_POST['client_id'] ?? '';
    $asOfDate = $_POST['as_of_date'] ?? date('Y-m-d');

    if (empty($clientId)) {
        echo json_encode(['success' => false, 'message' => 'Client ID is required.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'client_id' => $clientId,
            'as_of_date' => $asOfDate
        ]
    ]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
