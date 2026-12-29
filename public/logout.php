<?php
session_start();
setcookie(session_name(), '', [
    'expires'  => time() - 42000,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_unset();
session_destroy();
header('Location: login.php');
exit;
?>

