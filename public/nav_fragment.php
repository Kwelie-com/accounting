<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'theming.php');
require_once CORE_PATH . 'account_categories.php';
require_once __DIR__ . '/components/nav_render.php';

header('Content-Type: text/html; charset=utf-8');
echo renderNavInner($pdo);