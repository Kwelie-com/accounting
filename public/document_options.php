<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'documents.php');

if (!hasRole('documents_view')) {
    http_response_code(403);
    echo '<div class="alert"><p>Access denied.</p></div>';
    exit;
}

$search = trim((string)($_GET['doc_search'] ?? ''));
$limit = max(1, min(200, (int)($_GET['doc_limit'] ?? 100)));

$sql = "SELECT id, original_name, mime_type, file_size, created_at
        FROM documents
        WHERE entity_type IS NULL AND is_deleted = 0";
$params = [];
if ($search !== '') {
    $sql .= " AND original_name LIKE :s";
    $params[':s'] = '%' . $search . '%';
}
$sql .= " ORDER BY created_at DESC, id DESC LIMIT " . $limit;
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$docs = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($docs)) {
    $what = ($search !== '') ? ' "' . htmlspecialchars($search) . '"' : '';
    echo '<div class="entity-list-empty">No unassigned documents match' . $what . '. Upload one first (Documents → Upload).</div>';
    exit;
}

echo '<ul style="list-style:none; margin:0; padding:0;">';
foreach ($docs as $d) {
    $name = htmlspecialchars($d['original_name']);
    $meta = document_format_size((int)$d['file_size']) . ' · ' . htmlspecialchars(substr((string)$d['created_at'], 0, 10));
    echo '<li class="doc-option" data-id="' . (int)$d['id'] . '" data-name="' . $name . '" data-mime="' . htmlspecialchars($d['mime_type']) . '" tabindex="0" role="option">';
    echo '<span class="entity-option-label">' . $name . '</span>';
    echo '<span class="entity-option-meta">' . $meta . '</span>';
    echo '</li>';
}
echo '</ul>';