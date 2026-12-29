<?php

if (!defined('CSRF_TOKEN_KEY')) {
    define('CSRF_TOKEN_KEY', 'csrf_token');
}

function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }
    if (empty($_SESSION[CSRF_TOKEN_KEY])) {
        $_SESSION[CSRF_TOKEN_KEY] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION[CSRF_TOKEN_KEY];
}

function csrf_field(): string
{
    $t = csrf_token();
    if ($t === '') {
        return '';
    }
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars($t, ENT_QUOTES, 'UTF-8') . '">';
}

function csrf_verify(): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }
    $session = (string)($_SESSION[CSRF_TOKEN_KEY] ?? '');
    if ($session === '') {
        return false;
    }
    $submitted = (string)($_POST['csrf_token']
        ?? $_GET['csrf_token']
        ?? $_SERVER['HTTP_X_CSRF_TOKEN']
        ?? '');
    if ($submitted === '') {
        return false;
    }
    return hash_equals($session, $submitted);
}

function csrf_require(string $redirect = 'index.php'): void
{
    if (csrf_verify()) {
        return;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['error_message'] = 'Security token missing or invalid. Please retry the action.';
    }
    header('Location: ' . $redirect);
    exit;
}

function csrf_ajax_require(): void
{
    if (csrf_verify()) {
        return;
    }
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'CSRF token missing or invalid.']);
    exit;
}