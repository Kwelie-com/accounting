<?php
require_once('components/auth.php');
require_once MODULES_PATH . 'AIChat/ai_core.php';

$userId = (int)($_SESSION['user_id'] ?? 0);
if ($userId <= 0 || !checkRole(['ai_chat'])) {
    http_response_code(403);
    exit;
}
$ref = (string)($_GET['ref'] ?? '');
if ($ref === '' || !ctype_xdigit($ref)) {
    http_response_code(404);
    exit;
}
if (!ai_serve_message_file($pdo, $userId, $ref)) {
    http_response_code(404);
    exit;
}