<?php

require_once('components/auth.php');

if (!checkRole(['module_activate', 'module_deactivate'])) {
    http_response_code(403);
    echo "Access Denied.";
    exit;
}

$moduleName = $_GET['module'] ?? '';
$dialogFile = $_GET['dialog'] ?? '';

if (empty($moduleName) || empty($dialogFile) ||
    basename($moduleName) !== $moduleName ||
    basename($dialogFile) !== $dialogFile) {
    http_response_code(400);
    echo "Invalid module or dialog file specified.";
    exit;
}

$allowedDialogs = ['config_dialog.php', 'deinit_dialog.php'];
if (!in_array($dialogFile, $allowedDialogs)) {
    http_response_code(400);
    echo "Invalid dialog file specified.";
    exit;
}

$filePath = __DIR__ . '/../modules/' . $moduleName . '/' . $dialogFile;

if (file_exists($filePath)) {
    ob_start();
    require_once('../config/config.php');
    include($filePath);
    $content = ob_get_clean();

    header('Content-Type: text/html; charset=utf-8');
    echo $content;
} else {
    http_response_code(404);
    echo "Dialog file not found for this module.";
}
exit;
