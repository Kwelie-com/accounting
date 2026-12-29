<?php

$requestUri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

$filePath = __DIR__ . $requestUri;

$realRoot = realpath(__DIR__);
$realFile = realpath($filePath);
if ($realFile === false
    || $realRoot === false
    || ($realFile !== $realRoot && strpos($realFile, $realRoot . DIRECTORY_SEPARATOR) !== 0)) {
    http_response_code(404);
    require 'error/404.php';
    exit;
}

if (is_dir($filePath)) {
    $indexFile = rtrim($filePath, '/') . '/index.php';
    if (file_exists($indexFile)) {
        return false;
    }
}
if (substr($filePath, -4) === '.mjs' && is_file($filePath)) {
    header('Content-Type: application/javascript');
    readfile($filePath);
    exit;
}
if ($requestUri !== '/' && file_exists($filePath)) {
    return false;
}

http_response_code(404);
require 'error/404.php';

