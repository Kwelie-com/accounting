<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'htmx.php');
require_once(CORE_PATH . 'csrf.php');
require_once MODULES_PATH . 'AIChat/ai_core.php';

ai_ensure_schema($pdo);

function ai_chat_store_turn_attachments(PDO $pdo, int $convId): array {
    $files = $_FILES['attachments'] ?? $_FILES['images'] ?? null;
    if (empty($files) || empty($files['name'][0])) {
        return ['ok' => true, 'err' => '', 'image_refs' => [], 'file_refs' => [], 'attachments' => []];
    }
    $stored = ai_store_attachments($pdo, $files);
    if (empty($stored['ok'])) {
        return ['ok' => false, 'err' => $stored['err'], 'image_refs' => [], 'file_refs' => [], 'attachments' => []];
    }
    return ['ok' => true, 'err' => '', 'image_refs' => $stored['image_refs'], 'file_refs' => $stored['file_refs'], 'attachments' => $stored['attachments']];
}

$userId = (int)($_SESSION['user_id'] ?? 0);
$errors = [];
$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['flash_message'], $_SESSION['error_message']);
}

if (!checkRole(['ai_chat'])) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to use AI Chat.';
    unset($_SESSION['error_message']);
}

if (!$errors && ($_GET['ajax'] ?? '') === 'history' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $convId = (int)($_GET['conv'] ?? 0);
    $since = (int)($_GET['since'] ?? 0);
    $conv = $convId ? ai_get_conversation($pdo, $convId) : null;
    $messages = ($conv && (int)$conv['user_id'] === $userId) ? ai_history($pdo, $convId, $since) : [];
    $pending = null;
    if ($conv && (int)$conv['user_id'] === $userId) {
        $stmt = $pdo->prepare("SELECT id, action_name, args_json FROM ai_pending_actions WHERE conversation_id = ? AND user_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
        $stmt->execute([$convId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $args = json_decode((string)$row['args_json'], true);
            $pending = [
                'pending_id' => (int)$row['id'],
                'action_name' => (string)$row['action_name'],
                'summary' => ai_human_summary($pdo, (string)$row['action_name'], is_array($args) ? $args : []),
            ];
        }
    }
    header('Content-Type: application/json');
    echo json_encode(['messages' => $messages, 'pending' => $pending]);
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'list_conversations' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json');
    echo json_encode(['conversations' => ai_list_conversations($pdo, $userId)]);
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'system_prompt' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $prompt = ai_build_system_context($pdo, $userId);
    $tokens = (int)ceil(strlen($prompt) / 3);
    header('Content-Type: application/json');
    echo json_encode(['prompt' => $prompt, 'tokens' => $tokens]);
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'context_tokens' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $convId = (int)($_GET['conv'] ?? 0);
    header('Content-Type: application/json');
    echo json_encode([
        'tokens'  => ai_conversation_token_estimate($pdo, $userId, $convId),
        'window'  => (int)ai_setting($pdo, 'num_ctx', 32768),
        'enabled' => ((string)ai_setting($pdo, 'show_token_usage', '0') === '1'),
        'quota'   => ai_token_quota_status($pdo),
    ]);
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'download_report' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once MODULES_PATH . 'AIChat/actions/report_actions.php';
    $tok = (string)($_GET['t'] ?? '');
    $payload = $tok !== '' ? ai_token_decode($tok) : null;
    if (!$payload || empty($payload['rt'])) {
        http_response_code(400);
        echo 'Invalid download link.';
        exit;
    }
    if (time() > (int)($payload['exp'] ?? 0)) {
        http_response_code(410);
        echo 'This download link has expired. Ask the AI to generate the report again.';
        exit;
    }
    $rt = (string)$payload['rt'];
    $role = ai_report_role($rt);
    $layoutFile = ai_report_layout_file($rt);
    if ($role === '' || $layoutFile === '' || !hasRole($role)) {
        http_response_code(403);
        echo 'Access denied.';
        exit;
    }
    $layoutPath = PUBLIC_PATH . 'documents/' . $layoutFile;
    $renderPath = PUBLIC_PATH . 'render_pdf.php';
    if (!is_file($layoutPath) || !is_file($renderPath)) {
        http_response_code(500);
        echo 'PDF renderer unavailable.';
        exit;
    }
    $layout = json_decode((string)file_get_contents($layoutPath), true);
    if (!is_array($layout)) {
        http_response_code(500);
        echo 'Report layout error.';
        exit;
    }
    $layout['dialogData'] = is_array($payload['dd'] ?? null) ? $payload['dd'] : [];
    require_once $renderPath;
    $pdf = build_report_pdf($pdo, $layout);
    $fn = (string)($payload['fn'] ?? $pdf->PDFName);
    if ($fn === '') { $fn = 'report.pdf'; }
    $pdf->SetTitle($fn, true);
    $pdf->Output('D', $fn);
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'download_layout_preview' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once MODULES_PATH . 'AIChat/actions/report_actions.php';
    require_once MODULES_PATH . 'AIChat/actions/layout_actions.php';
    $tok = (string)($_GET['t'] ?? '');
    $payload = $tok !== '' ? ai_token_decode($tok) : null;
    if (!$payload || empty($payload['rt']) || !isset($payload['ly'])) {
        http_response_code(400);
        echo 'Invalid preview link.';
        exit;
    }
    if (time() > (int)($payload['exp'] ?? 0)) {
        http_response_code(410);
        echo 'This preview link has expired. Ask the AI to generate the layout again.';
        exit;
    }
    $rt = (string)$payload['rt'];
    if (!isset(ai_layout_doc_types()[$rt]) || !hasRole('accounts')) {
        http_response_code(403);
        echo 'Access denied.';
        exit;
    }
    $layout = $payload['ly'];
    if (!is_array($layout)) {
        http_response_code(500);
        echo 'Layout error.';
        exit;
    }
    $layout['type'] = $rt;
    $layout['dialogData'] = ai_layout_sample_dialog_data($rt);
    $renderPath = PUBLIC_PATH . 'render_pdf.php';
    if (!is_file($renderPath)) {
        http_response_code(500);
        echo 'PDF renderer unavailable.';
        exit;
    }
    require_once $renderPath;
    $pdf = build_report_pdf($pdo, $layout);
    $fn = (string)($payload['fn'] ?? '');
    if ($fn === '') { $fn = 'layout_preview.pdf'; }
    $pdf->SetTitle($fn, true);
    $pdf->Output('D', $fn);
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'new_conversation' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ajax_require();
    $title = trim((string)($_POST['title'] ?? ''));
    $id = ai_create_conversation($pdo, $userId, $title !== '' ? $title : 'New chat');
    header('Content-Type: application/json');
    echo json_encode(['conversation_id' => $id]);
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'rename_conversation' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ajax_require();
    $convId = (int)($_POST['conversation_id'] ?? 0);
    $title = trim((string)($_POST['title'] ?? ''));
    $ok = ai_rename_conversation($pdo, $convId, $userId, $title);
    header('Content-Type: application/json');
    echo json_encode(['ok' => $ok, 'title' => $ok ? $title : '']);
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'branch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ajax_require();
    $convId = (int)($_POST['conversation_id'] ?? 0);
    $messageId = (int)($_POST['message_id'] ?? 0);
    $title = trim((string)($_POST['title'] ?? ''));
    $newId = ai_branch_conversation($pdo, $convId, $userId, $messageId, $title);
    header('Content-Type: application/json');
    if ($newId === null) {
        echo json_encode(['ok' => false, 'error' => 'Could not branch this conversation.']);
    } else {
        $newConv = ai_get_conversation($pdo, $newId);
        echo json_encode(['ok' => true, 'conversation_id' => $newId, 'title' => (string)($newConv['title'] ?? '')]);
    }
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'send' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ajax_require();
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    set_time_limit(0);
    $convId = (int)($_POST['conversation_id'] ?? 0);
    $message = trim((string)($_POST['message'] ?? ''));
    $att = ai_chat_store_turn_attachments($pdo, $convId);
    if (!$att['ok']) {
        header('Content-Type: application/json');
        echo json_encode(['kind' => 'error', 'text' => $att['err'], 'conversation_id' => $convId, 'last_message_id' => 0]);
        exit;
    }
    if ($message === '' && !$att['image_refs'] && !$att['file_refs']) {
        header('Content-Type: application/json');
        echo json_encode(['kind' => 'error', 'text' => 'Empty message.', 'conversation_id' => $convId, 'last_message_id' => 0]);
        exit;
    }
    $result = ai_run_turn($pdo, $userId, $convId, $message, null, $att['image_refs'], $att['file_refs']);
    $newConvId = (int)($result['conversation_id'] ?? $convId);
    $lastId = 0;
    $lastThinking = null;
    $rows = ai_history($pdo, $newConvId, 0);
    if ($rows) {
        for ($i = count($rows) - 1; $i >= 0; $i--) {
            if (($rows[$i]['role'] ?? '') === 'assistant') {
                $lastId = (int)$rows[$i]['id'];
                $lastThinking = $rows[$i]['thinking'] ?? null;
                break;
            }
        }
        if (!$lastId) $lastId = (int)end($rows)['id'];
    }
    header('Content-Type: application/json');
    echo json_encode([
        'kind' => $result['kind'] ?? 'final',
        'text' => $result['text'] ?? '',
        'thinking' => $lastThinking,
        'conversation_id' => $newConvId,
        'pending_id' => $result['pending_id'] ?? null,
        'action_name' => (string)($result['action_name'] ?? ''),
        'summary' => (string)($result['summary'] ?? $result['text'] ?? ''),
        'last_message_id' => $lastId,
    ]);
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'stream' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ajax_require();
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $convId = (int)($_POST['conversation_id'] ?? 0);
    $message = trim((string)($_POST['message'] ?? ''));
    @ob_end_clean();
    ignore_user_abort(true);
    set_time_limit(0);
    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-cache');
    header('X-Accel-Buffering: no');
    $emit = function (string $event, array $data): void {
        echo 'event: ' . $event . "\n";
        echo 'data: ' . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n\n";
        @ob_flush();
        @flush();
    };
    $att = ai_chat_store_turn_attachments($pdo, $convId);
    if (!$att['ok']) {
        $emit('error', ['message' => $att['err']]);
        exit;
    }
    if ($message === '' && !$att['image_refs'] && !$att['file_refs']) {
        $emit('error', ['message' => 'Empty message.']);
        exit;
    }
    $result = ai_run_turn($pdo, $userId, $convId, $message, $emit, $att['image_refs'], $att['file_refs']);
    if (($result['kind'] ?? '') === 'confirm') {
        $emit('done', [
            'conversation_id' => (int)($result['conversation_id'] ?? $convId),
            'last_message_id' => 0,
            'kind' => 'confirm',
            'pending_id' => $result['pending_id'] ?? null,
            'action_name' => (string)($result['action_name'] ?? ''),
            'summary' => (string)($result['summary'] ?? $result['text'] ?? ''),
            'text' => (string)($result['text'] ?? ''),
        ]);
    }
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'resend' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ajax_require();
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $convId = (int)($_POST['conversation_id'] ?? 0);
    @ob_end_clean();
    ignore_user_abort(true);
    set_time_limit(0);
    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-cache');
    header('X-Accel-Buffering: no');
    $emit = function (string $event, array $data): void {
        echo 'event: ' . $event . "\n";
        echo 'data: ' . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n\n";
        @ob_flush();
        @flush();
    };
    $lastUserText = ai_prepare_resend($pdo, $userId, $convId);
    if ($lastUserText === null || $lastUserText === '') {
        $emit('error', ['message' => 'Nothing to resend — no user message in this chat.']);
        exit;
    }
    $result = ai_run_turn($pdo, $userId, $convId, $lastUserText, $emit, [], [], true);
    if (($result['kind'] ?? '') === 'confirm') {
        $emit('done', [
            'conversation_id' => (int)($result['conversation_id'] ?? $convId),
            'last_message_id' => 0,
            'kind' => 'confirm',
            'pending_id' => $result['pending_id'] ?? null,
            'action_name' => (string)($result['action_name'] ?? ''),
            'summary' => (string)($result['summary'] ?? $result['text'] ?? ''),
            'text' => (string)($result['text'] ?? ''),
        ]);
    }
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'cancel' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ajax_require();
    $convId = (int)($_POST['conversation_id'] ?? 0);
    header('Content-Type: application/json');
    if (!checkRole(['ai_chat'])) {
        echo json_encode(['ok' => false, 'text' => 'Access denied.']);
        exit;
    }
    $cancelled = ai_cancel_turn($pdo, $userId, $convId);
    echo json_encode(['ok' => $cancelled, 'conversation_id' => $convId]);
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'resume' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ajax_require();
    set_time_limit(0);
    header('Content-Type: application/json');
    if (!checkRole(['ai_chat'])) {
        echo json_encode(['kind' => 'resume_error', 'ok' => false, 'text' => 'Access denied.', 'last_message_id' => 0]);
        exit;
    }
    $pendingId = (int)($_POST['pending_id'] ?? 0);
    $intent = (string)($_POST['intent'] ?? '');
    if ($pendingId <= 0 || !in_array($intent, ['confirm', 'cancel'], true)) {
        echo json_encode(['kind' => 'resume_error', 'ok' => false, 'text' => 'Invalid request.', 'last_message_id' => 0]);
        exit;
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if ($intent === 'cancel') {
        $r = ai_cancel_pending($pdo, $pendingId, $userId);
        echo json_encode(['kind' => 'resume_cancelled', 'ok' => !empty($r['ok']), 'text' => (string)($r['message'] ?? 'Action cancelled.'), 'last_message_id' => 0]);
        exit;
    }
    $r = ai_resume_pending($pdo, $pendingId, $userId);
    $convId = (int)($r['conversation_id'] ?? 0);
    $lastId = 0;
    $text = (string)($r['message'] ?? 'Action not completed.');
    $next = null;
    if (!empty($r['ok']) && $convId > 0) {
        $tcid = (string)($r['tool_call_id'] ?? '');
        ai_insert_message($pdo, $convId, 'tool', (string)($r['content'] ?? ''), [], $tcid !== '' ? $tcid : null, (string)($r['action_name'] ?? '') !== '' ? (string)$r['action_name'] : null);
        $prefix = "\u{2713} ";
        $lastId = ai_insert_message($pdo, $convId, 'assistant', $prefix . $text);
        $cont = ai_continue_turn($pdo, $userId, $convId);
        $ckind = (string)($cont['kind'] ?? '');
        if ($ckind === 'confirm') {
            $next = ['kind' => 'confirm', 'pending_id' => $cont['pending_id'] ?? null, 'action_name' => (string)($cont['action_name'] ?? ''), 'summary' => (string)($cont['summary'] ?? $cont['text'] ?? '')];
        } elseif ($ckind === 'final') {
            $next = ['kind' => 'final', 'text' => (string)($cont['text'] ?? ''), 'last_message_id' => (int)($cont['last_message_id'] ?? 0)];
        }
    } elseif (!empty($r['ok'])) {
        $text = "\u{2713} " . $text;
    } else {
        $text = "\u{2717} " . $text;
    }
    echo json_encode(['kind' => 'resume_done', 'ok' => !empty($r['ok']), 'text' => $text, 'conversation_id' => $convId, 'last_message_id' => $lastId, 'next' => $next, 'result' => $r['result'] ?? null]);
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'clear' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ajax_require();
    header('Content-Type: application/json');
    if (!checkRole(['ai_chat'])) {
        echo json_encode(['kind' => 'clear_error', 'ok' => false, 'text' => 'Access denied.', 'conversation_id' => 0]);
        exit;
    }
    $convId = (int)($_POST['conversation_id'] ?? 0);
    ai_delete_conversation($pdo, $convId, $userId);
    echo json_encode(['kind' => 'clear_done', 'ok' => true, 'conversation_id' => 0]);
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'set_readonly' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ajax_require();
    header('Content-Type: application/json');
    if (!checkRole(['ai_chat'])) {
        echo json_encode(['kind' => 'readonly_error', 'ok' => false, 'readonly' => false, 'text' => 'Access denied.']);
        exit;
    }
    $on = (string)($_POST['readonly'] ?? '') === '1';
    $_SESSION['ai_readonly'] = $on;
    echo json_encode(['kind' => 'readonly_set', 'ok' => true, 'readonly' => $on]);
    exit;
}

if (!$errors && ($_GET['ajax'] ?? '') === 'compact' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ajax_require();
    header('Content-Type: application/json');
    if (!checkRole(['ai_chat'])) {
        echo json_encode(['kind' => 'compact_error', 'ok' => false, 'text' => 'Access denied.']);
        exit;
    }
    $convId = (int)($_POST['conversation_id'] ?? 0);
    $conv = $convId ? ai_get_conversation($pdo, $convId) : null;
    if (!$conv || (int)$conv['user_id'] !== $userId) {
        echo json_encode(['kind' => 'compact_error', 'ok' => false, 'text' => 'Conversation not found.']);
        exit;
    }
    $ctxMgr = ai_make_context_manager($pdo, $convId, $userId);
    if (!($ctxMgr instanceof CompactingContextManager)) {
        echo json_encode(['kind' => 'compact_error', 'ok' => false, 'text' => 'Compaction is not available for this provider.']);
        exit;
    }
    $result = $ctxMgr->forceCompact();
    echo json_encode(array_merge(['kind' => 'compact_done'], $result));
    exit;
}

require_once('components/header.php');

echo '<script>window.__aichatDisableFab = true;</script>';
echo '<script>window.AI_CHAT_READONLY = ' . (!empty($_SESSION['ai_readonly']) ? 'true' : 'false') . ';</script>';
echo '<script>window.AI_CHAT_TOOL_STEPS_ENABLED = ' . ((string)ai_setting($pdo, 'show_tool_steps', '0') === '1' ? 'true' : 'false') . ';</script>';

$convId = (int)($_GET['conv'] ?? 0);
$conv = $convId ? ai_get_conversation($pdo, $convId) : null;
if ($conv && (int)$conv['user_id'] !== $userId) {
    $conv = null;
    $convId = 0;
}
$messages = $conv ? ai_history($pdo, $convId, 0) : [];
$conversations = ai_list_conversations($pdo, $userId);
$pendingCard = null;
if ($conv) {
    $stmt = $pdo->prepare("SELECT id, action_name, args_json FROM ai_pending_actions WHERE conversation_id = ? AND user_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$convId, $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $args = json_decode((string)$row['args_json'], true);
        $pendingCard = [
            'pending_id' => (int)$row['id'],
            'action_name' => (string)$row['action_name'],
            'summary' => ai_human_summary($pdo, (string)$row['action_name'], is_array($args) ? $args : []),
        ];
    }
}

if ($errors) {
    echo '<div class="alert"><p>' . htmlspecialchars(implode(' ', $errors)) . '</p></div>';
    require_once('components/footer.php');
    exit;
}
echo '<script>window.AI_CHAT_PENDING_CARD = ' . json_encode($pendingCard) . ';</script>';
?>
<style>
.aichat-full { display: flex; gap: 16px; height: calc(100vh - 220px); min-height: 420px; margin-bottom: 20px; }
.aichat-full .aichat-sidebar { flex: 0 0 220px; border: 1px solid var(--color-border); border-radius: 8px; background: var(--color-surface); padding: 10px; overflow-y: auto; }
.aichat-full .aichat-new { display: block; margin-bottom: 10px; padding: 8px 10px; border-radius: 6px; background: var(--color-primary); color: var(--color-footer-text); text-decoration: none; text-align: center; }
.aichat-full .aichat-conv-list { list-style: none; margin: 0; padding: 0; }
.aichat-full .aichat-conv-list li { display: flex; align-items: center; gap: 6px; padding: 6px 8px; border-radius: 6px; }
.aichat-full .aichat-conv-list li.active { background: var(--color-form-tint); }
.aichat-full .aichat-conv-list li a { text-decoration: none; color: var(--color-text); flex: 1 1 auto; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.aichat-full .aichat-conv-list li a:hover { text-decoration: underline; }
.aichat-full .aichat-conv-del {
    flex: 0 0 auto; border: none; background: transparent; color: var(--color-muted);
    cursor: pointer; font-size: 16px; line-height: 1; padding: 0 4px; border-radius: 4px;
    opacity: 0.55; transition: opacity .12s ease, color .12s ease, background-color .12s ease;
}
.aichat-full .aichat-conv-del:hover { opacity: 1; color: var(--color-danger); background: rgba(192, 57, 43, 0.10); }
.aichat-full .aichat-conv-del:focus-visible { opacity: 1; outline: 1px solid var(--color-danger); }
.aichat-full .aichat-conv-del:disabled { opacity: 0.4; cursor: default; }
.aichat-full .aichat-conv-rename {
    flex: 0 0 auto; border: none; background: transparent; color: var(--color-muted);
    cursor: pointer; font-size: 14px; line-height: 1; padding: 0 4px; border-radius: 4px;
    opacity: 0.55; transition: opacity .12s ease, color .12s ease, background-color .12s ease;
}
.aichat-full .aichat-conv-rename:hover { opacity: 1; color: var(--color-primary); background: rgba(15, 92, 70, 0.10); }
.aichat-full .aichat-conv-rename:focus-visible { opacity: 1; outline: 1px solid var(--color-primary); }
.aichat-full .aichat-conv-rename:disabled { opacity: 0.4; cursor: default; }
.aichat-full .aichat-main { flex: 1 1 auto; display: flex; flex-direction: column; border: 1px solid var(--color-border); border-radius: 8px; background: var(--color-surface); overflow: hidden; }
.aichat-full .aichat-pane { flex: 1 1 auto; overflow-y: auto; padding: 14px; background: var(--color-bg); }
.aichat-full .aichat-msg { margin-bottom: 10px; padding: 8px 12px; border-radius: 8px; max-width: 86%; white-space: pre-wrap; word-wrap: break-word; }
.aichat-full .aichat-msg.aichat-user { margin-left: auto; background: var(--color-primary); color: var(--color-footer-text); }
.aichat-full .aichat-msg.aichat-assistant { margin-right: auto; background: var(--color-surface); border: 1px solid var(--color-border); }
.aichat-full .aichat-msg.aichat-tool { margin-right: auto; background: var(--color-form-tint); border: 1px dashed var(--color-border); font-size: 12px; color: var(--color-muted); }
.aichat-full .aichat-md { white-space: normal; }
.aichat-full .aichat-md > :first-child { margin-top: 0; } .aichat-full .aichat-md > :last-child { margin-bottom: 0; }
.aichat-full .aichat-md pre { white-space: pre; overflow-x: auto; background: var(--color-bg); padding: 8px; border-radius: 6px; border: 1px solid var(--color-border); font-size: 12px; }
.aichat-full .aichat-md code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.95em; }
.aichat-full .aichat-md p { margin: 4px 0; } .aichat-full .aichat-md ul, .aichat-full .aichat-md ol { margin: 4px 0; padding-left: 22px; }
.aichat-full .aichat-md h1, .aichat-full .aichat-md h2, .aichat-full .aichat-md h3 { font-size: 1em; font-weight: 700; margin: 8px 0 4px; }
.aichat-full .aichat-md a { color: var(--color-primary); }
.aichat-full .aichat-md table { border-collapse: collapse; margin: 6px 0; } .aichat-full .aichat-md th, .aichat-full .aichat-md td { border: 1px solid var(--color-border); padding: 4px 8px; }
.aichat-full .aichat-reasoning { margin-bottom: 6px; font-size: 12px; color: var(--color-muted); border: 1px solid var(--color-border); border-radius: 6px; background: var(--color-bg); }
.aichat-full .aichat-reasoning > summary { cursor: pointer; padding: 4px 8px; font-style: italic; user-select: none; list-style: none; }
.aichat-full .aichat-reasoning > summary::before { content: '▶ '; } .aichat-full .aichat-reasoning[open] > summary::before { content: '▼ '; }
.aichat-full .aichat-reasoning-body { padding: 6px 8px; border-top: 1px solid var(--color-border); white-space: pre-wrap; }
.aichat-full .aichat-msg.aichat-streaming { border-style: dashed; }
.aichat-full .aichat-msg.aichat-tool-step { margin-right: auto; max-width: 86%; }
.aichat-full .aichat-msg.aichat-tool-fail { border-color: var(--color-danger); color: var(--color-danger); }
body.aichat-hide-tools .aichat-tool-step,
body.aichat-hide-tools .aichat-tool-group { display: none; }
.aichat-full .aichat-tool-preview { margin-top: 6px; max-height: 260px; overflow: auto; color: var(--color-text); }
.aichat-full .aichat-tool-preview table { font-size: 11px; }
.aichat-full .aichat-tool-preview th, .aichat-full .aichat-tool-preview td { padding: 2px 6px; white-space: nowrap; }
.aichat-full .aichat-tool-preview th { background: var(--color-bg); position: sticky; top: 0; }
.aichat-full .aichat-tool-preview em { font-style: italic; }
.aichat-full .aichat-tool-preview:has(> p:last-of-type a) { padding-bottom: 28px; }
.aichat-full .aichat-tool-preview > p:last-of-type:has(a) { margin-top: 8px; }
.aichat-full .aichat-tool-preview > p:last-of-type a {
    display: inline-block;
    padding: 5px 12px;
    border-radius: 6px;
    background: var(--color-primary);
    color: var(--color-footer-text);
    text-decoration: none;
    font-weight: 600;
    font-size: 12px;
}
.aichat-full .aichat-tool-preview > p:last-of-type a:hover { background: var(--color-primary-hover); }
.aichat-full .aichat-msg.aichat-system { margin: 14px auto 18px auto; background: var(--color-success-bg); color: var(--color-success-text); text-align: center; font-size: 12px; }
.aichat-full .aichat-compose { flex: 0 0 auto; display: flex; flex-direction: column; gap: 6px; padding: 10px; border-top: 1px solid var(--color-border); background: var(--color-surface); }
.aichat-full .aichat-compose-row { display: flex; gap: 8px; width: 100%; }
.aichat-full .aichat-compose textarea { flex: 1 1 auto; resize: none; border: 1px solid var(--color-border); border-radius: 6px; padding: 8px; font: inherit; color: var(--color-text); background: var(--color-surface); }
.aichat-full .aichat-compose button[type=submit] { flex: 0 0 auto; border: none; border-radius: 6px; padding: 0 18px; background: var(--color-primary); color: var(--color-footer-text); font-weight: 600; cursor: pointer; }
.aichat-full .aichat-compose button[type=submit]:hover { background: var(--color-primary-hover); }
.aichat-full .aichat-send-stack { display: flex; flex-direction: column; gap: 6px; flex: 0 0 auto; align-self: stretch; }
.aichat-full .aichat-send-stack button[type=submit] { flex: 1 1 0; min-height: 0; display: flex; align-items: center; justify-content: center; }
.aichat-full .aichat-send-stack .aichat-attach-btn { flex: 1 1 0; min-height: 0; display: flex; align-items: center; justify-content: center; }
.aichat-full .aichat-attach-btn { flex: 0 0 auto; border: 1px solid var(--color-border); border-radius: 6px; background: var(--color-bg); color: var(--color-text); cursor: pointer; padding: 0 10px; font-size: 16px; line-height: 1; }
.aichat-full .aichat-attach-btn:hover { background: var(--color-primary-hover); color: var(--color-footer-text); border-color: var(--color-primary-hover); }
.aichat-full .aichat-attach-btn:disabled { opacity: 0.6; cursor: default; }
.aichat-full .aichat-attach-row { display: flex; flex-wrap: wrap; gap: 6px; }
.aichat-full .aichat-attach-row:empty { display: none; }
.aichat-full .aichat-attach-chip { display: inline-flex; align-items: center; gap: 4px; border: 1px solid var(--color-border); border-radius: 6px; padding: 2px 4px 2px 2px; background: var(--color-bg); font-size: 12px; max-width: 180px; }
.aichat-full .aichat-attach-chip img { width: 24px; height: 24px; object-fit: cover; border-radius: 4px; flex: 0 0 auto; }
.aichat-full .aichat-attach-chip .aichat-attach-x { border: none; background: transparent; color: var(--color-muted); cursor: pointer; font-size: 14px; line-height: 1; padding: 0 2px; flex: 0 0 auto; }
.aichat-full .aichat-attach-chip .aichat-attach-x:hover { color: var(--color-danger); }
.aichat-full .aichat-images { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; white-space: normal; }
.aichat-full .aichat-images img { max-width: 160px; max-height: 160px; object-fit: contain; border: 1px solid var(--color-border); border-radius: 6px; background: var(--color-bg); }
.aichat-full .aichat-file-icon { display: inline-flex; align-items: center; justify-content: center; min-width: 30px; height: 18px; padding: 0 4px; border-radius: 4px; font-size: 9px; font-weight: 700; letter-spacing: 0.5px; color: #fff; flex: 0 0 auto; }
.aichat-full .aichat-fic-pdf { background: #e53935; }
.aichat-full .aichat-fic-csv { background: #43a047; }
.aichat-full .aichat-fic-json { background: #fb8c00; }
.aichat-full .aichat-fic-xml { background: #8e24aa; }
.aichat-full .aichat-fic-txt { background: #1e88e5; }
.aichat-full .aichat-fic-other { background: #757575; }
.aichat-full .aichat-file-icon-wrap { display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto; }
.aichat-full .aichat-fic-pdf-svg { width: 18px; height: 18px; color: #e53935; flex: 0 0 auto; display: block; }
.aichat-full .aichat-attach-chip .aichat-file-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.aichat-full .aichat-files { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; white-space: normal; }
.aichat-full .aichat-file-chip { display: inline-flex; align-items: center; gap: 5px; border: 1px solid var(--color-border); border-radius: 6px; padding: 2px 8px; background: var(--color-bg); font-size: 12px; color: var(--color-text); text-decoration: none; max-width: 240px; }
.aichat-full .aichat-file-chip span:last-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.aichat-full .aichat-file-chip:hover { background: var(--color-primary-hover); color: var(--color-footer-text); border-color: var(--color-primary-hover); }
.aichat-full .aichat-token-usage {
    flex: 0 0 auto;
    padding: 4px 12px;
    font-size: 11px;
    opacity: 0.75;
    white-space: normal;
    font-variant-numeric: tabular-nums;
    color: var(--color-muted);
    border-top: 1px solid var(--color-border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.aichat-full .aichat-usage-ctx { flex: 0 0 auto; }
.aichat-full .aichat-usage-rands { flex: 0 0 auto; display: flex; align-items: center; gap: 6px; }
.aichat-full .aichat-usage-bar { flex: 0 0 90px; height: 6px; background: var(--color-border); border-radius: 3px; overflow: hidden; }
.aichat-full .aichat-usage-bar__fill { display: block; height: 100%; background: #4caf50; border-radius: 3px; transition: width 0.3s ease; }
.aichat-full .aichat-usage-bar__fill.aichat-usage-bar--warn { background: #ff9800; }
.aichat-full .aichat-usage-bar__fill.aichat-usage-bar--full { background: #f44336; }
.aichat-full .aichat-usage-rands__txt { flex: 0 0 auto; }
@media (max-width: 768px) {
    body:not(.document-editor) .aichat-full { flex-direction: column; height: auto; }
    body:not(.document-editor) .aichat-full .aichat-sidebar { flex: 0 0 auto; max-height: 160px; }
    body:not(.document-editor) .aichat-full .aichat-main { min-height: 360px; }
}
</style>

<div class="page-header"><h1>AI Chat<?php if ($conv) echo ' — ' . htmlspecialchars($conv['title']); ?></h1>
<p style="color:var(--color-muted);font-size:13px;">Read your books — accounts, periods, trial balance, income statement, balance sheet, cash flow, VAT report. When writes are enabled in Settings, post journal entries / transactions and close periods on your behalf; every write needs your confirmation.</p>
</div>

<div class="aichat-full">
    <aside class="aichat-sidebar">
        <a class="aichat-new" href="ai_chat.php">+ New conversation</a>
        <ul class="aichat-conv-list">
            <?php foreach ($conversations as $c): ?>
                <li class="<?php echo $convId === (int)$c['id'] ? 'active' : ''; ?>">
                    <a href="ai_chat.php?conv=<?php echo (int)$c['id']; ?>" title="<?php echo htmlspecialchars($c['title']); ?>"><?php echo htmlspecialchars($c['title']); ?></a>
                    <button type="button" class="aichat-conv-rename" data-conv="<?php echo (int)$c['id']; ?>" data-title="<?php echo htmlspecialchars($c['title'], ENT_QUOTES); ?>" title="Rename this conversation" aria-label="Rename conversation">&#9998;</button>
                    <button type="button" class="aichat-conv-del" data-conv="<?php echo (int)$c['id']; ?>" title="Delete this conversation" aria-label="Delete conversation">&times;</button>
                </li>
            <?php endforeach; ?>
            <?php if (!$conversations): ?>
                <li style="color:var(--color-muted);">No conversations yet.</li>
            <?php endif; ?>
        </ul>
        <p style="margin-top:14px;font-size:12px;color:var(--color-muted);"><a href="ai_settings.php" style="color:var(--color-muted);">Settings</a></p>
        <p style="font-size:12px;color:var(--color-muted);"><button type="button" id="aichat-readonly-toggle" title="Toggle read-only mode" style="border:1px solid var(--color-border);border-radius:6px;background:var(--color-surface);color:var(--color-text);padding:5px 8px;cursor:pointer;font:inherit;font-size:12px;width:100%;"><span id="aichat-readonly-icon">&#x270e;</span> Read-only: <span id="aichat-readonly-state">OFF</span></button></p>
        <?php if ($convId > 0): ?>
        <p style="font-size:12px;color:var(--color-muted);"><button type="button" id="aichat-compact-btn" data-conv="<?php echo (int)$convId; ?>" title="Compact now — summarize the earlier messages to free up context (uses a little AI credit)" style="border:1px solid var(--color-border);border-radius:6px;background:var(--color-surface);color:var(--color-text);padding:5px 8px;cursor:pointer;font:inherit;font-size:12px;width:100%;">Compact conversation</button></p>
        <?php endif; ?>
    </aside>
    <section class="aichat-main">
        <div class="aichat-pane" id="aichat-pane">
            <?php if (!$conv): ?>
                <div class="aichat-msg aichat-system">Ask me about your books — accounts, the open period, trial balance, or a report.</div>
            <?php else: ?>
                <?php foreach ($messages as $m): ?>
                    <?php
?>
                    <?php if ($m['role'] === 'assistant' && trim((string)($m['content'] ?? '')) === ''): continue; endif; ?>
                    <?php
?>
                    <?php if ($m['role'] === 'tool'):
                        $tc = (string)($m['content'] ?? '');
                        $ts = ai_format_tool_summary((string)($m['tool_name'] ?? ''), $tc);
                        $tj = json_decode($tc, true);
                        $tpv = (is_array($tj) && !empty($tj['preview'])) ? (string)$tj['preview'] : '';
                    ?>
                    <div class="aichat-msg aichat-tool aichat-tool-step<?php echo strpos($ts, ' failed: ') !== false ? ' aichat-tool-fail' : ''; ?>" data-id="<?php echo (int)$m['id']; ?>">
                        <em>tool <?php echo htmlspecialchars((string)($m['tool_name'] ?? '')); ?>:</em> <code><?php echo htmlspecialchars($ts); ?></code>
                        <?php if ($tpv !== ''): ?><div class="aichat-md aichat-tool-preview"><?php echo htmlspecialchars($tpv); ?></div><?php endif; ?>
                    </div>
                    <?php continue; endif; ?>
                    <div class="aichat-msg aichat-<?php echo htmlspecialchars($m['role']); ?>" data-id="<?php echo (int)$m['id']; ?>">
                        <?php if ($m['role'] === 'assistant'): ?>
                            <?php if (!empty($m['thinking'])): ?>
                                <details class="aichat-reasoning"><summary>Reasoning</summary><div class="aichat-reasoning-body"><?php echo htmlspecialchars((string)$m['thinking']); ?></div></details>
                            <?php endif; ?>
                            <div class="aichat-md"><?php echo htmlspecialchars((string)($m['content'] ?? '')); ?></div>
                        <?php else: ?>
                            <?php echo htmlspecialchars($m['content'] ?? ''); ?>
                            <?php
?>
                            <?php if ($m['role'] === 'user' && !empty($m['images']) && is_array($m['images'])): ?>
                                <div class="aichat-images">
                                <?php foreach ($m['images'] as $im): ?>
                                    <?php if (!is_array($im)) continue; ?>
                                    <img src="<?php echo htmlspecialchars((string)($im['thumb_url'] ?? '')); ?>" alt="<?php echo htmlspecialchars((string)($im['filename'] ?? 'attached image')); ?>" title="<?php echo htmlspecialchars((string)($im['filename'] ?? '')); ?>">
                                <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <?php
?>
                            <?php if ($m['role'] === 'user' && !empty($m['files']) && is_array($m['files'])): ?>
                                <div class="aichat-files">
                                <?php foreach ($m['files'] as $f): ?>
                                    <?php if (!is_array($f)) continue; ?>
<a class="aichat-file-chip" href="<?php echo htmlspecialchars((string)($f['url'] ?? ('ai_file.php?ref=' . $f['ref']))); ?>" target="_blank" rel="noopener" title="<?php echo htmlspecialchars((string)($f['filename'] ?? 'attached file')); ?>">
                                         <?php echo ai_file_icon_html((string)($f['filename'] ?? 'file')); ?><span><?php echo htmlspecialchars((string)($f['filename'] ?? 'file')); ?></span>
                                     </a>
                                <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <span class="aichat-token-usage" id="aichat-full-token-usage" hidden title="Left: estimated tokens in this conversation over the model&rsquo;s context window (rough, ~3 chars/token — UI only). Right: your AI credit used as a percentage of your plan&rsquo;s Rands quota (the same total shown in your client area)."></span>
        <?php $attachOn = ai_vision_enabled($pdo) || ai_file_input_enabled($pdo);?>
        <form class="aichat-compose" id="aichat-compose" method="post" enctype="multipart/form-data" action="ai_chat.php?ajax=send">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="conversation_id" value="<?php echo $convId; ?>">
            <?php if ($attachOn): ?><div class="aichat-attach-row" id="aichat-attach-row"></div><?php endif; ?>
            <div class="aichat-compose-row">
                <textarea name="message" rows="2" placeholder="Ask about your books… (Enter to send, Shift+Enter for newline)"></textarea>
                <?php if ($attachOn): ?>
                    <div class="aichat-send-stack">
                        <button type="submit">Send</button>
                        <button id="aichat-attach" type="button" class="aichat-attach-btn" title="Attach file(s) to your message" aria-label="Attach file">&#128206;</button>
                    </div>
                <?php else: ?>
                    <button type="submit">Send</button>
                <?php endif; ?>
            </div>
            <?php if ($attachOn): ?><input type="file" id="aichat-file-input" accept="image/*,.pdf,.txt,.md,.csv,.tsv,.json,.xml,.log" multiple style="display:none"><?php endif; ?>
        </form>
    </section>
</div>

<script>
(function () {
    var form = document.getElementById('aichat-compose');
    var pane = document.getElementById('aichat-pane');
    var ta = form.querySelector('textarea');
    var convInput = form.querySelector('[name=conversation_id]');
    try {
        var _syncConv = convInput ? convInput.value : '';
        if (_syncConv && _syncConv !== '0') sessionStorage.setItem('aichat_active_conv', _syncConv);
        else sessionStorage.removeItem('aichat_active_conv');
    } catch (e) { }
    function R() { return window.AiChatRender; }

    function draftKey() { return 'aichat_draft_' + (convInput.value || '0'); }
    function lsGet(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    function lsSet(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
    function saveDraft() { lsSet(draftKey(), ta.value); }
    function restoreDraft() { var v = lsGet(draftKey()); ta.value = v == null ? '' : v; }
    function clearDraft() { try { localStorage.removeItem(draftKey()); } catch (e) {} }

    (function paneScroll() {
        if (!pane) return;
        var key = 'aichat_full_scroll_' + (convInput.value || '0');
        var saving = false;
        pane.addEventListener('scroll', function () {
            if (saving) return;
            saving = true;
            requestAnimationFrame(function () {
                saving = false;
                try { sessionStorage.setItem(key, String(pane.scrollTop)); } catch (e) { }
            });
        }, { passive: true });
        function restore() {
            var y = null;
            try { y = sessionStorage.getItem(key); } catch (e) {}
            if (y === null) return;
            y = parseInt(y, 10);
            if (isNaN(y) || y < 0) return;
            pane.scrollTop = y;
        }
        function schedule() { requestAnimationFrame(function () { requestAnimationFrame(restore); }); }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', schedule);
        } else {
            schedule();
        }
    })();

    var streaming = false;
    function setBusy(busy) {
        streaming = !!busy;
        window.AI_CHAT_STREAMING = streaming;
        ta.disabled = streaming;
        var btn = form.querySelector('button[type=submit]');
        if (btn) { btn.disabled = streaming; btn.textContent = streaming ? 'Sending…' : 'Send'; }
        var attBtn = document.getElementById('aichat-attach');
        if (attBtn) attBtn.disabled = streaming;
        if (!busy) refreshFullTokenUsage();
    }

    var pendingFiles = [];
    function onFilesSelected() {
        var fi = document.getElementById('aichat-file-input');
        if (!fi || !fi.files) return;
        for (var i = 0; i < fi.files.length; i++) {
            var f = fi.files[i];
            var isImg = (f.type || '').indexOf('image/') === 0;
            pendingFiles.push({ file: f, url: isImg ? URL.createObjectURL(f) : '', name: f.name, type: f.type || '' });
        }
        fi.value = '';
        renderAttachRow();
    }
    function fileIcon(name) {
        if (window.AiChatRender && window.AiChatRender.buildFileIcon) return window.AiChatRender.buildFileIcon(name);
        var n = String(name == null ? '' : name);
        var i = n.lastIndexOf('.');
        var ext = (i >= 0 && i < n.length - 1) ? n.slice(i + 1).toLowerCase().replace(/[^a-z0-9]/g, '').slice(0, 5) : '';
        var s = document.createElement('span');
        s.className = 'aichat-file-icon aichat-fic-other';
        s.textContent = ext !== '' ? ext.toUpperCase() : 'FILE';
        return s;
    }
    function renderAttachRow() {
        var row = document.getElementById('aichat-attach-row');
        if (!row) return;
        row.innerHTML = '';
        pendingFiles.forEach(function (p, idx) {
            var chip = document.createElement('div');
            chip.className = 'aichat-attach-chip';
            if ((p.type || '').indexOf('image/') === 0) {
                var img = document.createElement('img');
                img.src = p.url; img.alt = p.name; img.title = p.name;
                chip.appendChild(img);
            } else {
                chip.appendChild(fileIcon(p.name));
                var nm = document.createElement('span');
                nm.className = 'aichat-file-name'; nm.textContent = p.name; nm.title = p.name;
                chip.appendChild(nm);
            }
            var x = document.createElement('button');
            x.type = 'button'; x.className = 'aichat-attach-x'; x.textContent = '×';
            x.setAttribute('aria-label', 'Remove ' + p.name);
            x.addEventListener('click', function () {
                if (p.url) { try { URL.revokeObjectURL(p.url); } catch (e) {} }
                pendingFiles.splice(idx, 1);
                renderAttachRow();
            });
            chip.appendChild(x);
            row.appendChild(chip);
        });
    }
    function clearAttachments() {
        pendingFiles.forEach(function (p) { if (p.url) { try { URL.revokeObjectURL(p.url); } catch (e) {} } });
        pendingFiles = [];
        renderAttachRow();
    }

    function renderExisting() {
        if (!R()) return;
        Array.prototype.forEach.call(pane.querySelectorAll('.aichat-md'), function (el) {
            R().fillMarkdown(el, el.textContent);
        });
    }

    function append(role, content, thinking, images, files) {
        var d = document.createElement('div');
        d.className = 'aichat-msg aichat-' + role;
        if (role === 'assistant') {
            if (thinking && R()) d.appendChild(R().buildReasoning(thinking));
            var md = document.createElement('div');
            md.className = 'aichat-md';
            if (R()) R().fillMarkdown(md, content || '');
            else md.textContent = content || '';
            d.appendChild(md);
        } else {
            d.textContent = content || '';
            if (role === 'user' && images && images.length) {
                var grid = document.createElement('div');
                grid.className = 'aichat-images';
                for (var ii = 0; ii < images.length; ii++) {
                    (function (im) {
                        var img = document.createElement('img');
                        img.src = im.thumb_url || ('ai_image.php?ref=' + encodeURIComponent(im.ref) + '&thumb=1');
                        img.alt = im.filename || 'attached image';
                        img.title = im.filename || '';
                        grid.appendChild(img);
                    })(images[ii]);
                }
                d.appendChild(grid);
            }
            if (role === 'user' && files && files.length) {
                var frow = document.createElement('div');
                frow.className = 'aichat-files';
                for (var fi = 0; fi < files.length; fi++) {
                    (function (f) {
                        var href = f.url || (f.ref != null ? ('ai_file.php?ref=' + encodeURIComponent(f.ref)) : '');
                        var a = document.createElement(href ? 'a' : 'span');
                        a.className = 'aichat-file-chip';
                        if (href) { a.href = href; a.target = '_blank'; a.rel = 'noopener'; }
                        a.title = f.filename || 'attached file';
                        a.appendChild(fileIcon(f.filename));
                        var nm = document.createElement('span');
                        nm.textContent = f.filename || 'file';
                        a.appendChild(nm);
                        frow.appendChild(a);
                    })(files[fi]);
                }
                d.appendChild(frow);
            }
        }
        pane.appendChild(d);
        pane.scrollTop = pane.scrollHeight;
        return d;
    }

    function attachConfirm(data) {
        if (!R() || !R().buildConfirmCard) { append('assistant', data.summary || data.text || 'Confirmation required.'); return; }
        var card = R().buildConfirmCard(data.action_name, data.summary || data.text, data.pending_id);
        pane.appendChild(card);
        pane.scrollTop = pane.scrollHeight;
        var thinking = null;
        R().wireConfirmCard(card, 'ai_chat.php?ajax=resume', window.CSRF_TOKEN || '', function (resp, c) {
            if (thinking) { thinking.remove(); thinking = null; }
            var msg = R().resultBubble(resp.text || (resp.ok ? 'Done.' : 'Action not completed.'), resp.last_message_id);
            c.replaceWith(msg);
            pane.scrollTop = pane.scrollHeight;
            if (resp.next && resp.next.kind === 'confirm' && resp.next.pending_id) {
                attachConfirm(resp.next);
            } else if (resp.next && resp.next.kind === 'final' && resp.next.text) {
                append('assistant', resp.next.text);
            }
            pane.scrollTop = pane.scrollHeight;
        }, function (intent) {
            if (intent === 'confirm') { thinking = append('assistant', 'Thinking…'); thinking.classList.add('aichat-thinking'); }
        });
    }

    ta.addEventListener('input', saveDraft);
    ta.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); submit(); }
    });
    form.addEventListener('submit', function (e) { e.preventDefault(); submit(); });
    var attBtn = document.getElementById('aichat-attach');
    if (attBtn) attBtn.addEventListener('click', function () { var fi = document.getElementById('aichat-file-input'); if (fi) fi.click(); });
    var fileInput = document.getElementById('aichat-file-input');
    if (fileInput) fileInput.addEventListener('change', onFilesSelected);

    function submit() {
        if (streaming) return;
        stopCatchup();
        var text = ta.value.trim();
        var files = pendingFiles.slice();
        if (!text && !files.length) return;
        var liveImgs = files.filter(function (p) { return (p.type || '').indexOf('image/') === 0; })
            .map(function (p) { return { thumb_url: p.url, filename: p.name }; });
        var liveDocs = files.filter(function (p) { return (p.type || '').indexOf('image/') !== 0; })
            .map(function (p) { return { filename: p.name, url: '' }; });
        append('user', text, null, liveImgs, liveDocs.length ? liveDocs : undefined);
        ta.value = '';
        clearDraft();
        clearAttachments();
        streamSubmit(text, files);
    }

    function updateToolGroupSummary(group) {
        var n = group.querySelectorAll('.aichat-tool-step').length;
        var summary = group.querySelector('summary');
        if (summary) summary.textContent = '\u{1F527} ' + n + ' tool step' + (n === 1 ? '' : 's');
    }
    function appendToolCard(container, card) {
        var last = container.lastElementChild;
        if (last && last.classList.contains('aichat-tool-group')) {
            var groupBody = last.querySelector('.aichat-tool-group-body');
            groupBody.appendChild(card);
            updateToolGroupSummary(last);
            return;
        }
        if (last && last.classList.contains('aichat-tool-step')) {
            var group = document.createElement('details');
            group.className = 'aichat-tool-group';
            var summary = document.createElement('summary');
            summary.className = 'aichat-tool-group-summary';
            var gBody = document.createElement('div');
            gBody.className = 'aichat-tool-group-body';
            gBody.appendChild(last);
            gBody.appendChild(card);
            group.appendChild(summary);
            group.appendChild(gBody);
            last.replaceWith(group);
            updateToolGroupSummary(group);
            return;
        }
        container.appendChild(card);
    }

    var catchupTimer = null;
    var catchupCount = 0;
    var CATCHUP_INTERVAL = 2500;
    var CATCHUP_MAX = 120;
    function stopCatchup() {
        if (catchupTimer) { clearTimeout(catchupTimer); catchupTimer = null; }
        catchupCount = 0;
        hideThinking();
    }
    function showThinking() {
        var t = append('assistant', 'Thinking…');
        t.classList.add('aichat-thinking');
        t.id = 'aichat-thinking';
    }
    function hideThinking() {
        var t = document.getElementById('aichat-thinking');
        if (t) t.remove();
    }
    function appendHistoryMessage(msg) {
        if (!msg) return;
        var id = msg.id ? String(msg.id) : '';
        if (msg.role === 'tool') {
            if (R() && R().buildToolCardFromContent) {
                var card = R().buildToolCardFromContent(msg.tool_name || '', msg.content || '');
                if (id) card.setAttribute('data-id', id);
                appendToolCard(pane, card);
            }
            return;
        }
        if (msg.role === 'assistant') {
            if (String(msg.content == null ? '' : msg.content).trim() === '') return;
            var el = append('assistant', msg.content || '', msg.thinking || '');
            if (id) el.setAttribute('data-id', id);
            return;
        }
        if (msg.role === 'user') {
            var uel = append('user', msg.content || '', null, msg.images || [], msg.files || []);
            if (id) uel.setAttribute('data-id', id);
            return;
        }
    }
    function maybeStartCatchup(conv) {
        if (!conv) return;
        var lastSeenId = 0;
        Array.prototype.forEach.call(pane.querySelectorAll('.aichat-msg[data-id]'), function (el) {
            var id = parseInt(el.getAttribute('data-id'), 10);
            if (!isNaN(id) && id > lastSeenId) lastSeenId = id;
        });
        function poll() {
            catchupCount++;
            if (catchupCount > CATCHUP_MAX) { stopCatchup(); return; }
            fetch('ai_chat.php?ajax=history&conv=' + encodeURIComponent(conv), {
                headers: { 'Accept': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN || '' }
            }).then(function (r) { return r.json(); }).then(function (data) {
                var m = (data && data.messages) ? data.messages : [];
                if (!m.length) { catchupTimer = setTimeout(poll, CATCHUP_INTERVAL); return; }
                for (var i = 0; i < m.length; i++) {
                    var msg = m[i];
                    var id = parseInt(msg.id, 10) || 0;
                    if (id <= lastSeenId) continue;
                    appendHistoryMessage(msg);
                    if (id > lastSeenId) lastSeenId = id;
                }
                if (m[m.length - 1].role !== 'user') {
                    stopCatchup();
                } else {
                    catchupTimer = setTimeout(poll, CATCHUP_INTERVAL);
                }
            }).catch(function () {
                catchupTimer = setTimeout(poll, CATCHUP_INTERVAL);
            });
        }
        showThinking();
        catchupTimer = setTimeout(poll, CATCHUP_INTERVAL);
    }

    function showCompactionNote(container, phase, msg) {
        if (!container) return;
        var note = container.querySelector('.aichat-compact-note');
        if (phase === 'start') {
            if (!note) {
                note = document.createElement('div');
                note.className = 'aichat-compact-note aichat-compact-note--active';
                container.appendChild(note);
            }
            note.classList.add('aichat-compact-note--active');
            note.textContent = 'Compacting conversation…';
        } else {
            if (!note) {
                note = document.createElement('div');
                note.className = 'aichat-compact-note';
                container.appendChild(note);
            }
            note.classList.remove('aichat-compact-note--active');
            note.textContent = msg || 'Conversation compacted — earlier messages summarized to keep the chat running.';
        }
    }

    function streamSubmit(text, files) {
        if (!R() || !R().parseSseStream) { fallbackSubmit(text, files); return; }
        setBusy(true);
        var state = { bubble: null, content: null, accText: '', accThinking: '', started: false };
        function ensureBubble() {
            if (state.bubble) return state.content;
            state.bubble = document.createElement('div');
            state.bubble.className = 'aichat-msg aichat-assistant aichat-streaming';
            if (state.accThinking) state.bubble.appendChild(R().buildReasoning(state.accThinking));
            state.content = document.createElement('div');
            state.content.className = 'aichat-md';
            state.bubble.appendChild(state.content);
            pane.appendChild(state.bubble);
            return state.content;
        }
        function scroll() { pane.scrollTop = pane.scrollHeight; }
        function onEvent(event, data) {
            state.started = true;
            if (event === 'thinking') {
                state.accThinking += data.text || '';
                var rb = state.bubble ? state.bubble.querySelector('.aichat-reasoning-body') : null;
                if (rb) { rb.textContent = state.accThinking; scroll(); }
            } else if (event === 'token') {
                ensureBubble();
                state.accText += data.text || '';
                state.content.textContent = state.accText;
                scroll();
            } else if (event === 'tool') {
                appendToolCard(pane, R().buildToolCard(data.name, data.summary, data.ok, data.preview));
                scroll();
            } else if (event === 'compacting') {
                showCompactionNote(pane, 'start'); scroll();
            } else if (event === 'compacted') {
                showCompactionNote(pane, 'done'); scroll();
            } else if (event === 'done') {
                if (data.kind === 'confirm' && data.pending_id) {
                    noteNewConversation(data);
                    if (state.bubble) {
                        if (state.accText && state.accText.trim() !== '') {
                            R().fillMarkdown(state.content, state.accText);
                            state.bubble.classList.remove('aichat-streaming');
                        } else {
                            state.bubble.remove();
                        }
                    }
                    attachConfirm(data);
                    scroll();
                    setBusy(false);
                    return;
                }
                ensureBubble();
                R().fillMarkdown(state.content, (data.text != null && data.text !== '') ? data.text : state.accText);
                state.bubble.classList.remove('aichat-streaming');
                noteNewConversation(data);
                if (data.last_message_id) state.bubble.setAttribute('data-id', String(data.last_message_id));
                scroll();
                setBusy(false);
            } else if (event === 'error') {
                ensureBubble();
                state.content.textContent = data.message || ('Error: ' + (data.raw || ''));
                if (state.bubble) state.bubble.classList.remove('aichat-streaming');
                scroll();
                setBusy(false);
            }
        }
        var fd = new FormData(form);
        fd.set('message', text);
        fd.append('csrf_token', window.CSRF_TOKEN || '');
        if (files && files.length) for (var sf = 0; sf < files.length; sf++) fd.append('attachments[]', files[sf].file);
        fetch('ai_chat.php?ajax=stream', {
            method: 'POST', body: fd,
            headers: { 'Accept': 'text/event-stream', 'X-CSRF-Token': window.CSRF_TOKEN || '' }
        }).then(function (resp) {
            var ctype = resp.headers.get('Content-Type') || '';
            if (resp.ok && ctype.indexOf('text/event-stream') !== -1 && resp.body) {
                return R().parseSseStream(resp, onEvent);
            }
            return resp.text().then(function (t) {
                if (state.bubble) state.bubble.remove();
                try { handleSendResult(JSON.parse(t)); setBusy(false); }
                catch (e) { fallbackSubmit(text, files); }
            });
        }).catch(function () {
            if (state.started) {
                ensureBubble();
                if (state.bubble) state.bubble.classList.remove('aichat-streaming');
                if (!state.accText) state.content.textContent = '(stream interrupted)';
                scroll();
                setBusy(false);
            } else {
                if (state.bubble) state.bubble.remove();
                fallbackSubmit(text, files);
            }
        });
    }

    function fallbackSubmit(text, files) {
        setBusy(true);
        var placeholder = append('assistant', 'Thinking…');
        placeholder.classList.add('aichat-thinking');
        var fd = new FormData(form);
        fd.set('message', text);
        if (files && files.length) for (var sf = 0; sf < files.length; sf++) fd.append('attachments[]', files[sf].file);
        fetch('ai_chat.php?ajax=send', {
            method: 'POST', body: fd,
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN || '' }
        }).then(function (r) { return r.json(); }).then(function (d) {
            if (placeholder) placeholder.remove();
            handleSendResult(d);
            setBusy(false);
        }).catch(function () { if (placeholder) placeholder.remove(); append('assistant', '(network error)'); setBusy(false); });
    }

    function handleSendResult(d) {
        if (!d) return;
        noteNewConversation(d);
        if (d.kind === 'confirm' && d.pending_id) {
            if (d.text && d.text.trim() !== '') append('assistant', d.text, d.thinking || '');
            attachConfirm(d);
            return;
        }
        if (d.text) append('assistant', d.text, d.thinking || '');
    }

    function paintReadonly(on) {
        window.AI_CHAT_READONLY = !!on;
        var icon = document.getElementById('aichat-readonly-icon');
        var state = document.getElementById('aichat-readonly-state');
        var btn = document.getElementById('aichat-readonly-toggle');
        if (icon) icon.innerHTML = on ? '&#x1f512;' : '&#x270e;';
        if (state) state.textContent = on ? 'ON' : 'OFF';
        if (btn) { if (on) btn.style.fontWeight = '700'; else btn.style.fontWeight = 'inherit'; }
        ta.placeholder = on
            ? 'Ask about your books… (read-only — the AI can only read and explain)'
            : 'Ask about your books… (Enter to send, Shift+Enter for newline)';
    }
    function toggleReadonly() {
        var target = window.AI_CHAT_READONLY ? '0' : '1';
        fetch('ai_chat.php?ajax=set_readonly', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': window.CSRF_TOKEN || '' },
            body: 'readonly=' + encodeURIComponent(target)
        }).then(function (r) { return r.json(); }).then(function (data) {
            paintReadonly(!!(data && data.ok && data.readonly === true));
        }).catch(function () { });
    }
    paintReadonly(window.AI_CHAT_READONLY === true);
    var roBtn = document.getElementById('aichat-readonly-toggle');
    if (roBtn) roBtn.addEventListener('click', toggleReadonly);

    function compactConversation() {
        var btn = document.getElementById('aichat-compact-btn');
        if (!btn) return;
        var conv = btn.getAttribute('data-conv');
        if (!conv) return;
        if (!window.confirm('Compact this conversation now?\n\nThis summarizes the earlier messages to free up context. It uses a little AI credit (billed like a normal message).')) return;
        showCompactionNote(pane, 'start');
        fetch('ai_chat.php?ajax=compact', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': window.CSRF_TOKEN || '' },
            body: 'conversation_id=' + encodeURIComponent(conv)
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (data && data.ok && data.summarized > 0) {
                showCompactionNote(pane, 'done', 'Compacted — summarized ' + data.summarized + ' earlier message' + (data.summarized === 1 ? '' : 's') + '.');
                refreshFullTokenUsage();
            } else if (data && data.ok) {
                showCompactionNote(pane, 'done', 'Nothing to compact yet — keep chatting until there\'s more history.');
            } else {
                showCompactionNote(pane, 'done', (data && data.text ? 'Compaction failed — ' + data.text : 'Compaction failed.'));
            }
        }).catch(function () {
            showCompactionNote(pane, 'done', 'Compaction failed — check your connection and try again.');
        });
    }
    var compactBtn = document.getElementById('aichat-compact-btn');
    if (compactBtn) compactBtn.addEventListener('click', compactConversation);

    function paintTools(hidden) {
        document.body.classList.toggle('aichat-hide-tools', !!hidden);
    }
    paintTools(window.AI_CHAT_TOOL_STEPS_ENABLED !== true);

    function refreshSidebar(activeId) {
        fetch('ai_chat.php?ajax=list_conversations', { headers: { 'X-CSRF-Token': window.CSRF_TOKEN || '' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                var ul = document.querySelector('.aichat-conv-list');
                if (!ul) return;
                var convs = (d && d.conversations) ? d.conversations : [];
                ul.innerHTML = '';
                if (!convs.length) {
                    var empty = document.createElement('li');
                    empty.style.color = 'var(--color-muted)';
                    empty.textContent = 'No conversations yet.';
                    ul.appendChild(empty);
                    return;
                }
                convs.forEach(function (c) {
                    var li = document.createElement('li');
                    if (activeId && String(c.id) === String(activeId)) li.className = 'active';
                    var a = document.createElement('a');
                    a.href = 'ai_chat.php?conv=' + encodeURIComponent(c.id);
                    a.title = c.title;
                    a.textContent = c.title;
                    li.appendChild(a);
                    var ren = document.createElement('button');
                    ren.type = 'button';
                    ren.className = 'aichat-conv-rename';
                    ren.setAttribute('data-conv', String(c.id));
                    ren.setAttribute('data-title', c.title);
                    ren.title = 'Rename this conversation';
                    ren.setAttribute('aria-label', 'Rename conversation');
                    ren.innerHTML = '&#9998;';
                    wireConvRename(ren);
                    li.appendChild(ren);
                    var del = document.createElement('button');
                    del.type = 'button';
                    del.className = 'aichat-conv-del';
                    del.setAttribute('data-conv', String(c.id));
                    del.title = 'Delete this conversation';
                    del.setAttribute('aria-label', 'Delete conversation');
                    del.innerHTML = '&times;';
                    wireConvDelete(del);
                    li.appendChild(del);
                    ul.appendChild(li);
                });
            }).catch(function () { });
    }

    function noteNewConversation(d) {
        if (!d || !d.conversation_id) return;
        if (!convInput.value) {
            convInput.value = String(d.conversation_id);
            refreshSidebar(d.conversation_id);
            history.replaceState(null, '', 'ai_chat.php?conv=' + encodeURIComponent(d.conversation_id));
        } else if (String(convInput.value) !== String(d.conversation_id)) {
            convInput.value = String(d.conversation_id);
        }
    }

    function wireConvRename(btn) {
        btn.addEventListener('click', function () {
            var id = parseInt(btn.getAttribute('data-conv'), 10);
            if (!id) return;
            var current = btn.getAttribute('data-title') || '';
            var name = window.prompt('Rename this conversation:', current);
            if (name === null) return;
            name = name.trim();
            if (name === '' || name === current) return;
            btn.disabled = true;
            fetch('ai_chat.php?ajax=rename_conversation', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': window.CSRF_TOKEN || '' },
                body: 'conversation_id=' + encodeURIComponent(id) + '&title=' + encodeURIComponent(name)
            }).then(function (r) { return r.json(); }).then(function (d) {
                if (d && d.ok) {
                    refreshSidebar(convInput.value);
                    if (String(id) === String(convInput.value)) {
                        var h1 = document.querySelector('.page-header h1');
                        if (h1) h1.textContent = 'AI Chat — ' + name;
                    }
                } else {
                    btn.disabled = false;
                    window.alert('Could not rename the conversation.');
                }
            }).catch(function () { btn.disabled = false; window.alert('Network error — try again.'); });
        });
    }
    Array.prototype.forEach.call(document.querySelectorAll('.aichat-conv-rename'), wireConvRename);

    function wireConvDelete(btn) {
        btn.addEventListener('click', function () {
            var id = parseInt(btn.getAttribute('data-conv'), 10);
            if (!id || !window.confirm('Delete this conversation? This cannot be undone from the chat UI.')) return;
            btn.disabled = true;
            fetch('ai_chat.php?ajax=clear', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': window.CSRF_TOKEN || '' },
                body: 'conversation_id=' + encodeURIComponent(id)
            }).then(function (r) { return r.json(); }).then(function (d) {
                if (d && d.ok) {
                    if (String(id) === String(convInput.value)) { window.location.href = 'ai_chat.php'; return; }
                    refreshSidebar(convInput.value);
                } else {
                    btn.disabled = false;
                    window.alert('Could not delete the conversation.');
                }
            }).catch(function () { btn.disabled = false; window.alert('Network error — try again.'); });
        });
    }
    Array.prototype.forEach.call(document.querySelectorAll('.aichat-conv-del'), wireConvDelete);

    function numFmtFull(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
    function refreshFullTokenUsage() {
        var el = document.getElementById('aichat-full-token-usage');
        if (!el) return;
        if (window.AI_CHAT_TOKEN_USAGE_ENABLED !== true) { el.hidden = true; return; }
        var conv = convInput ? convInput.value : '';
        if (!conv || conv === '0') { el.hidden = true; return; }
        fetch('ai_chat.php?ajax=context_tokens&conv=' + encodeURIComponent(conv), {
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN || '' }
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data || data.enabled !== true) { el.hidden = true; return; }
            var tokens = (typeof data.tokens === 'number') ? data.tokens : 0;
            var ctxWindow = (typeof data.window === 'number') ? data.window : 0;
            var html = '<span class="aichat-usage-ctx">' + numFmtFull(tokens) + '/' + numFmtFull(ctxWindow) + ' ctx</span>';
            var q = data.quota;
            if (q && typeof q.limit === 'number' && q.limit > 0) {
                var used = (typeof q.used === 'number') ? q.used : 0;
                var pct = Math.min(100, Math.round(used * 100 / q.limit));
                var cls = pct >= 100 ? ' aichat-usage-bar--full' : (pct >= 90 ? ' aichat-usage-bar--warn' : '');
                html += '<span class="aichat-usage-rands">'
                    + '<span class="aichat-usage-bar"><span class="aichat-usage-bar__fill' + cls + '" style="width:' + pct + '%"></span></span>'
                    + '<span class="aichat-usage-rands__txt">' + pct + '%</span>'
                    + '</span>';
            }
            el.innerHTML = html;
            el.hidden = false;
        }).catch(function () { el.hidden = true; });
    }

    function init() {
        renderExisting();
        refreshFullTokenUsage();
        var pc = window.AI_CHAT_PENDING_CARD;
        if (pc && pc.pending_id) attachConfirm(pc);
        var conv = parseInt(convInput.value, 10) || 0;
        var msgs = pane.querySelectorAll('.aichat-msg');
        var lastMsg = msgs.length ? msgs[msgs.length - 1] : null;
        if (conv && lastMsg && lastMsg.classList.contains('aichat-user')) {
            maybeStartCatchup(conv);
        }
    }
    restoreDraft();
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
</script>
<?php
require_once('components/footer.php');