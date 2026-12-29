<?php
require_once('components/auth.php');

if (!checkRole(['document_editor'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Access Denied']);
    exit;
}

$manifestPath = PRIVATE_PATH . '/fonts/font_manifest.json';

if (file_exists($manifestPath)) {
    header('Content-Type: application/json');
    readfile($manifestPath);
} else {
    http_response_code(404);
    echo json_encode(['error' => 'Font manifest not found on the server.']);
}
