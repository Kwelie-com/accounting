<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'system_settings.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}
csrf_require('index.php');

if (!hasRole('admin')) {
    header('Location: index.php');
    exit;
}

$reminder = saasBillingReminder();
if ($reminder) {
    setting_set($pdo, 'billing_reminder_dismissed', (string)$reminder['date']);
}

$returnTo = (string)($_POST['return_to'] ?? 'index.php');
if ($returnTo === '' || $returnTo[0] !== '/' || strncmp($returnTo, '//', 2) === 0 || strpos($returnTo, '://') !== false) {
    $returnTo = 'index.php';
}
header('Location: ' . $returnTo);
exit;