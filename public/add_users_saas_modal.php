<?php
require_once('components/auth.php');

$isHtmx = is_htmx_request();

if (!hasRole('users_add')) {
    if ($isHtmx) {
        echo '<div class="alert"><p>Access denied.</p></div>';
        exit;
    }
    http_response_code(403);
    require_once('components/header.php');
    echo '<div class="alert"><p>Access denied. You do not have permission to view this page.</p></div>';
    require_once('components/footer.php');
    exit;
}

if (!$isHtmx) {
    require_once('components/header.php');
}
?>
<div class="form-container">
    <h2>Add users</h2>
    <p>User accounts on your KWELIE plan are created from your <strong>client area</strong> &mdash; each user you add consumes a seat.</p>
    <p>Use the button below to open the client area&rsquo;s <strong>Users</strong> page. If you aren&rsquo;t signed in there yet, you&rsquo;ll be asked to log in first, and you&rsquo;ll land directly on the Users page.</p>
    <div class="button-group">
        <a href="https://kwelie.com/client/users" target="_blank" rel="noopener" class="button">Open client area &rarr;</a>
    </div>
</div>
<?php if (!$isHtmx): ?>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>