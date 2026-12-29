<?php
require_once('components/auth.php');

if (!saasFeature('ai_settings')) {
    if (($_GET['ajax'] ?? '') === 'test' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'message' => 'AI settings are managed by your KWELIE administrator.']);
        exit;
    }
    $_SESSION['error_message'] = 'AI settings are managed by your KWELIE administrator.';
    header('Location: settings.php?tab=documents');
    exit;
}

require_once(CORE_PATH . 'htmx.php');
require_once(CORE_PATH . 'csrf.php');
require_once(CORE_PATH . 'updater.php');
require_once MODULES_PATH . 'AIChat/ai_core.php';

ai_ensure_schema($pdo);

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['flash_message'], $_SESSION['error_message']);
}

if (!checkRole(['ai_admin'])) {
    if (($_GET['ajax'] ?? '') === 'test' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'message' => 'Access denied. Only AI admins can change AI Chat settings.']);
        exit;
    }
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    header('Location: settings.php?tab=aichat');
    exit;
}

if (($_GET['ajax'] ?? '') === 'test' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_ajax_require();
    $provider = (string)($_POST['provider'] ?? 'ollama');
    if (!in_array($provider, ['ollama', 'mock', 'anthropic', 'openai', 'tabbyapi'], true)) $provider = 'ollama';
    $endpoint = trim((string)($_POST['endpoint'] ?? ''));
    $apiKey = trim((string)($_POST['api_key'] ?? ''));
    if ($endpoint === '') {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'message' => 'No endpoint configured.']);
        exit;
    }
    if ($provider === 'openai' || $provider === 'tabbyapi') {
        require_once MODULES_PATH . 'AIChat/openai/openai_client.php';
        $client = new OpenAIClient($endpoint, '', $apiKey, 15);
        if (!$client->isAlive()) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'message' => 'Could not reach ' . $endpoint . '. Check the endpoint URL' . ($provider === 'tabbyapi' ? ' (is TabbyAPI running on port 5000?)' : ' and API key.')]);
            exit;
        }
        $models = $client->listModels();
        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'message' => 'Connected. ' . count($models) . ' model(s) available.', 'models' => $models]);
        exit;
    }
    $url = rtrim($endpoint, '/') . '/api/tags';
    $body = fetchUrlWithCurl($url);
    if ($body === false || $body === '') {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'message' => 'Could not reach ' . $url . '. Is the backend running?']);
        exit;
    }
    $data = json_decode($body, true);
    $models = [];
    if (is_array($data) && isset($data['models']) && is_array($data['models'])) {
        foreach ($data['models'] as $mo) {
            if (isset($mo['name'])) $models[] = (string)$mo['name'];
        }
    }
    $count = count($models);
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'message' => 'Connected. ' . $count . ' model(s) available.', 'models' => $models]);
    exit;
}

header('Location: settings.php?tab=aichat');
exit;