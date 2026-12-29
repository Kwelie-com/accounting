<?php
require_once('components/auth.php');

if (!checkRole(['documents_view'])) {
    http_response_code(403);
    echo 'Access Denied.';
    exit;
}

require_once(CORE_PATH . 'documents.php');

$docId = (int)($_GET['id'] ?? 0);
if ($docId <= 0) {
    http_response_code(404);
    echo 'Document not found.';
    exit;
}

if (!document_stream($pdo, $docId)) {
    http_response_code(404);
    echo 'Document not found.';
    exit;
}