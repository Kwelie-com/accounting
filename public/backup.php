<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'backup.php');
require_once(CORE_PATH . 'csrf.php');

if (!saasFeature('backup_page')) {
    $_SESSION['error_message'] = 'Backups are managed by your KWELIE administrator.';
    header('Location: index.php');
    exit;
}

if (!checkRole(['backup_restore'])) {
    $_SESSION['error_message'] = 'You do not have permission to access the Backup/Restore page.';
    header('Location: index.php');
    exit;
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('index.php');
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'create_backup') {
            createBackup($pdo);
        }
        elseif ($_POST['action'] === 'handle_restore') {
            if (isset($_POST['confirmation']) && $_POST['confirmation'] === 'RESTORE' && isset($_FILES['restore_file']) && $_FILES['restore_file']['error'] === UPLOAD_ERR_OK) {
                $result = handleRestore($pdo, $_FILES['restore_file']['tmp_name']);
                if ($result['success']) {
                    $success = $result['message'];
                } else {
                    $errors[] = $result['message'];
                }
            } else {
                if (!isset($_FILES['restore_file']) || $_FILES['restore_file']['error'] !== UPLOAD_ERR_OK) {
                    $errors[] = 'File upload failed or no file was selected. Please choose a valid .sqlite.gz backup file.';
                } else {
                    $errors[] = 'Restore confirmation text was incorrect. Please type "RESTORE" to confirm.';
                }
            }
        }
    }
}

require_once('components/header.php');
?>

<h1>Backup & Restore</h1>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?>
    <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($success): ?>
<div class="success">
    <p><?php echo htmlspecialchars($success); ?></p>
</div>
<?php endif; ?>

<div class="form-container">
    <h2>Create Backup</h2>
    <p>Click the button below to create a complete backup of the database. Your browser will prompt you to save a compressed file (`.sqlite.gz`). Store this file in a safe and secure location.</p>
    <form action="backup.php" method="POST">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create_backup">
        <div class="button-group">
            <button type="submit" class="button">Create and Download Backup</button>
        </div>
    </form>
</div>

<div class="form-container" style="border: 2px solid var(--color-danger);">
    <h2 style="color: var(--color-danger);">Restore from Backup</h2>
    <p style="font-weight: bold; color: var(--color-danger);">WARNING: This is a dangerous and irreversible action. Restoring from a backup will completely overwrite the current database with the data from the uploaded file. Any changes made since the backup was created will be permanently lost.</p>
    <p>A backup of the current database will be created on the server before the restore begins, but it is highly recommended to create a manual backup first.</p>
    <form action="backup.php" method="POST" enctype="multipart/form-data" id="restore-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="handle_restore">

        <label for="restore_file">Select Backup File (`.sqlite.gz`):</label>
        <input type="file" id="restore_file" name="restore_file" accept=".gz" required>

        <label for="confirmation_text">To confirm, please type "RESTORE" in the box below:</label>
        <input type="text" id="confirmation_text" name="confirmation" autocomplete="off" required>

        <div class="button-group">
            <button type="submit" id="restore-button" class="button delete-button" disabled>Restore from Backup</button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const confirmationInput = document.getElementById('confirmation_text');
    const restoreButton = document.getElementById('restore-button');
    const restoreForm = document.getElementById('restore-form');

    if (confirmationInput && restoreButton) {
        confirmationInput.addEventListener('input', function() {
            if (this.value === 'RESTORE') {
                restoreButton.disabled = false;
            } else {
                restoreButton.disabled = true;
            }
        });
    }

    if(restoreForm) {
        restoreForm.addEventListener('submit', function(e) {
            if (!confirm('ARE YOU ABSOLUTELY SURE?\n\nThis will permanently replace all current data with the data from your backup file.')) {
                e.preventDefault();
            }
        });
    }
});
</script>

<?php require_once('components/footer.php'); ?>
