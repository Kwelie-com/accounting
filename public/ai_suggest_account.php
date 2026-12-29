<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'accounts.php');

if (!hasRole('transactions_view')) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Access denied.']);
    exit;
}

header('Content-Type: application/json');

$desc    = trim((string)($_GET['desc'] ?? ''));
$context = (string)($_GET['context'] ?? 'debit');
if ($context !== 'credit') {
    $context = 'debit';
}

if ($desc === '') {
    echo json_encode(['ok' => false, 'error' => 'Enter a description first.']);
    exit;
}

$aiCore = MODULES_PATH . 'AIChat/ai_core.php';
if (!file_exists($aiCore)) {
    echo json_encode(['ok' => false, 'error' => 'AI is not available on this install.']);
    exit;
}
require_once $aiCore;
if (!function_exists('ai_make_client')) {
    echo json_encode(['ok' => false, 'error' => 'AI is not available on this install.']);
    exit;
}

$accts = listAccounts($pdo, []);
usort($accts, function ($a, $b) { return strcmp((string)$a['code'], (string)$b['code']); });
$chartLines = [];
foreach ($accts as $a) {
    $indent = !empty($a['parent']) ? '    ↳ ' : '  - ';
    $mod    = (!isset($a['module_id']) || (int)$a['module_id'] !== 0) ? ' (module-owned)' : '';
    $chartLines[] = $indent . $a['code'] . ' ' . $a['name'] . ' (' . $a['account_type'] . ')' . $mod;
}
$chart = implode("\n", $chartLines);

$systemPrompt = "You are an accounting assistant for the KWELIE double-entry system.\n"
    . "Given the chart of accounts and a transaction description, choose the SINGLE best account to "
    . strtoupper($context) . " for this transaction.\n\n"
    . "Chart of accounts (" . count($accts) . " total, code-sorted):\n"
    . $chart . "\n\n"
    . "Rules:\n"
    . "- Pick ONE account code that exists in the chart above.\n"
    . "- Prefer a specific sub-account (e.g. a client's AR account or a named expense) over a generic control account when the description names it.\n"
    . "- Respond with ONLY a JSON object, no other text: {\"code\": \"<account code>\", \"reason\": \"<one short sentence why>\"}\n";

$userPrompt = "Transaction description: \"" . $desc . "\"\nSide: " . $context;

try {
    $client = ai_make_client($pdo);
    $resp   = $client->chat([
        ['role' => 'system', 'content' => $systemPrompt],
        ['role' => 'user',   'content' => $userPrompt],
    ], [], []);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => 'AI request failed: ' . $e->getMessage()]);
    exit;
}

if ($resp->getError() !== null) {
    echo json_encode(['ok' => false, 'error' => 'AI error: ' . $resp->getError()]);
    exit;
}

$content = (string)$resp->getContent();

if (stripos($content, 'not connected') !== false || stripos($content, 'not wired') !== false) {
    echo json_encode(['ok' => false, 'error' => 'No AI model is connected.']);
    exit;
}

$trimmed = trim($content);
if (preg_match('/^```[a-zA-Z]*\s*(\{[\s\S]*?\})\s*```$/', $trimmed, $m)) {
    $trimmed = $m[1];
}
$start = strpos($trimmed, '{');
$end   = strrpos($trimmed, '}');
if ($start === false || $end === false || $end <= $start) {
    echo json_encode(['ok' => false, 'error' => 'AI returned no JSON. Raw: ' . mb_strimwidth($content, 0, 200, '…')]);
    exit;
}
$json = json_decode(substr($trimmed, $start, $end - $start + 1), true);
if (!is_array($json) || empty($json['code'])) {
    echo json_encode(['ok' => false, 'error' => 'AI returned no account code. Raw: ' . mb_strimwidth($content, 0, 200, '…')]);
    exit;
}

$code = (string)$json['code'];
$acc  = getAccount($pdo, $code);
if (empty($acc)) {
    echo json_encode(['ok' => false, 'error' => 'AI suggested an unknown account code: ' . htmlspecialchars($code)]);
    exit;
}

echo json_encode([
    'ok'     => true,
    'code'   => $code,
    'name'   => (string)$acc['name'],
    'reason' => (string)($json['reason'] ?? ''),
]);