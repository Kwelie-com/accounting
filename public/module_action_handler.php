<?php

require_once('components/auth.php');

$moduleName = $_POST['module_name'] ?? $_GET['module_name'] ?? '';
$action = $_POST['action'] ?? $_GET['action'] ?? '';

if (empty($moduleName) || empty($action) || basename($moduleName) !== $moduleName) {
    header('Content-Type: application/json');
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid module or action specified.']);
    exit;
}

$handlerFile = '';

if ($action === 'activate_with_config') {
    if (!checkRole(['module_activate'])) {
        http_response_code(403); exit('Access Denied.');
    }
    $handlerFile = __DIR__ . '/../modules/' . $moduleName . '/ajax_install_handler.php';
} elseif ($action === 'deactivate_with_config') {
    if (!checkRole(['module_deactivate'])) {
        http_response_code(403); exit('Access Denied.');
    }
    $handlerFile = __DIR__ . '/../modules/' . $moduleName . '/ajax_deinit_handler.php';
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unknown module action.']);
    exit;
}

if (file_exists($handlerFile)) {
    include($handlerFile);
} else {
    header('Content-Type: application/json');
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => "Module action handler not found for '$moduleName'."]);
}
exit;
