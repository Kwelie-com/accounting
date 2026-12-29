<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'documents.php');

if (!hasRole('documents_view')) {
    http_response_code(403);
    echo '<div class="alert"><p>Access denied.</p></div>';
    exit;
}

$type = (string)($_GET['entity_type'] ?? '');
if ($type === '') {
    echo '<div class="entity-list-empty">Select an entity type to browse its list, or leave as None.</div>';
    exit;
}
if (!in_array($type, document_allowed_entity_types(), true)) {
    $type = 'transaction';
}
$search = (string)($_GET['picker_search'] ?? '');
$start = (string)($_GET['picker_start'] ?? '');
$end = (string)($_GET['picker_end'] ?? '');
$selectedId = (string)($_GET['entity_id'] ?? '');

$options = document_entity_options($pdo, $type, $search, $start, $end);
echo document_entity_options_html($options, $selectedId, $type);