<?php
require_once(__DIR__ . '/../../../components/auth.php');
require_once(CORE_PATH . 'core_clients.php');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    if ($_GET['ajax'] === 'list_client_processes') {
        if (!isset($pdo)) {
            try {
                $pdo = new PDO('sqlite:' . DB_FILE);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'DB connection error in dialog.']);
                exit;
            }
        }
        $processesData = listClientProcesses($pdo, ['is_deleted' => 0], 1, 1000);
        $output = [];
        foreach ($processesData['data'] as $proc) {
            $docTypeLabel = ucfirst(str_replace('_', ' ', $proc['document_type']));
            $output[] = [
                'id' => (string)$proc['id'],
                'name' => $proc['process_number'] . ' - ' . $docTypeLabel . ' - ' . $proc['client_name']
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
    $processId = $_POST['process_id'] ?? '';
    echo json_encode([
        'success' => true,
        'data' => [
            'process_id' => $processId
        ]
    ]);
    exit;
}
echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
