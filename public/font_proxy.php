<?php

define('PRIVATE_PATH', dirname(__DIR__) . '/private');

$file = $_GET['file'] ?? '';

if (strpos($file, '..') !== false || strpos($file, '/') === 0 || strpos($file, '\\') !== false) {
    http_response_code(400);
    exit('Invalid file path.');
}

$fontPath = realpath(PRIVATE_PATH . '/fonts/' . $file);

if ($fontPath && is_file($fontPath) && strpos($fontPath, realpath(PRIVATE_PATH . '/fonts/')) === 0) {
    $ext = strtolower(pathinfo($fontPath, PATHINFO_EXTENSION));
    $contentType = 'application/octet-stream';

    if ($ext === 'ttf') {
        $contentType = 'font/ttf';
    } elseif ($ext === 'otf') {
        $contentType = 'font/otf';
    } elseif ($ext === 'woff') {
        $contentType = 'font/woff';
    } elseif ($ext === 'woff2') {
        $contentType = 'font/woff2';
    }

    header('Content-Type: ' . $contentType);
    header('Content-Length: ' . filesize($fontPath));
    header('Access-Control-Allow-Origin: *');
    readfile($fontPath);
    exit;
}

http_response_code(404);
echo "Font not found.";
