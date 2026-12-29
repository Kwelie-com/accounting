<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'accounts.php');

if (!hasRole('bank_accounts_reconcile')) {
    http_response_code(403);
    echo '<div class="alert"><p>Access denied.</p></div>';
    exit;
}

$q = trim((string)($_GET['account_q'] ?? ''));
$selectedCode = (string)($_GET['new_account'] ?? '');

if ($q === '') {
    echo '<div class="account-list-empty">Type to search accounts…</div>';
    exit;
}

$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q) . '%';
$stmt = $pdo->prepare("
    SELECT a.code, a.name, a.account_type, a.module_id, m.name AS module_name
    FROM accounts a
    LEFT JOIN modules m ON m.id = a.module_id
    WHERE a.name LIKE :like ESCAPE '\\' OR a.code LIKE :like ESCAPE '\\'
    ORDER BY a.code
    LIMIT 50
");
$stmt->execute([':like' => $like]);
$accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($accounts)) {
    echo '<div class="account-list-empty">No accounts match “' . htmlspecialchars($q) . '”.</div>';
    exit;
}

$html = '';
foreach ($accounts as $a) {
    $code = (string)$a['code'];
    $type = strtolower((string)$a['account_type']);
    $isSel = ($code === $selectedCode && $selectedCode !== '');
    $label = htmlspecialchars($a['name']) . ' <span class="account-option-code">(' . htmlspecialchars($code) . ')</span>';
    if (!empty($a['module_name'])) {
        $label .= ' <span class="account-option-module">(' . htmlspecialchars($a['module_name']) . ')</span>';
    }
    $html .= '<div class="account-option' . ($isSel ? ' selected' : '') . '" data-code="' . htmlspecialchars($code) . '" data-type="' . htmlspecialchars($type) . '" tabindex="0" role="option" aria-selected="' . ($isSel ? 'true' : 'false') . '">';
    $html .= '<span class="account-option-label">' . $label . '</span>';
    $html .= '<span class="account-option-type">' . htmlspecialchars($type) . '</span>';
    $html .= '</div>';
}
echo $html;