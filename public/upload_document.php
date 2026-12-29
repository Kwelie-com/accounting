<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'documents.php');
require_once(CORE_PATH . 'audit_logs.php');

$userId = (int)($_SESSION['user_id'] ?? 0);
$canAdd = hasRole('documents_add');

$curType = trim((string)($_GET['entity_type'] ?? ''));
$curId = trim((string)($_GET['entity_id'] ?? $_GET['id'] ?? ''));
$isEntityView = ($curType !== '' && $curId !== '' && in_array($curType, document_allowed_entity_types(), true));
$errors = [];
if ($isEntityView && !document_entity_exists($pdo, $curType, $curId)) {
    $errors[] = 'That ' . $curType . ' does not exist (it may have been deleted).';
    $isEntityView = false;
}
$backUrl = $isEntityView
    ? 'documents.php?entity_type=' . urlencode($curType) . '&entity_id=' . urlencode($curId)
    : 'documents.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canAdd) {
        $_SESSION['error_message'] = 'Access denied. You do not have permission to upload documents.';
        header('Location: ' . $backUrl);
        exit;
    }
    csrf_require($backUrl);
    if (!isset($_FILES['document_file'])) {
        $_SESSION['error_message'] = 'No file was uploaded.';
    } else {
        $et = trim((string)($_POST['entity_type'] ?? ''));
        if ($et === 'none' || $et === '') {
            $et = null;
            $eid = null;
        } else {
            $eid = trim((string)($_POST['entity_id'] ?? ''));
        }
        $notes = trim((string)($_POST['notes'] ?? ''));
        $res = document_upload($pdo, $userId, $_FILES['document_file'], $et, $eid, $notes);
        if ($res['ok']) {
            createAuditLog($pdo, $userId, 'document_upload', 'document', $res['id'],
                'Uploaded ' . ($_FILES['document_file']['name'] ?? '') . ($et ? ' → ' . $et . '/' . $eid : ' (inbox)'));
            $_SESSION['success_message'] = 'Document uploaded.';
            header('Location: ' . ($et ? 'documents.php?entity_type=' . urlencode($et) . '&entity_id=' . urlencode((string)$eid) : 'documents.php'));
            exit;
        }
        $_SESSION['error_message'] = $res['error'];
    }
    header('Location: ' . $backUrl);
    exit;
}

require_once('components/header.php');

if (!checkRole(['documents_add'])) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to upload documents.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Upload Document</h1>
    <?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
        <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php require_once('components/footer.php'); ?>
    <?php
    exit;
}

$allowedTypes = document_allowed_entity_types();
$maxMb = (int)round(document_max_upload_bytes($pdo) / 1048576, 1);
$entityLabel = $isEntityView ? document_entity_label($pdo, $curType, $curId) : '';
?>
<h1>Upload Document</h1>

<?php if (isset($_SESSION['success_message'])): ?>
<div class="alert success"><p><?php echo htmlspecialchars($_SESSION['success_message']); ?></p></div>
<?php unset($_SESSION['success_message']); endif; ?>

<?php if (isset($_SESSION['error_message'])): ?>
<div class="alert"><p><?php echo htmlspecialchars($_SESSION['error_message']); ?></p></div>
<?php unset($_SESSION['error_message']); endif; ?>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?>
    <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="button-container">
    <a href="<?php echo htmlspecialchars($backUrl); ?>" class="button">← Back to <?php echo $isEntityView ? 'Documents' : 'Inbox'; ?></a>
</div>

<div class="form-container">
    <form method="post" action="upload_document.php" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <label for="up_file">File (PDF, JPEG or PNG — max <?php echo htmlspecialchars((string)$maxMb); ?> MB)</label>
        <input type="file" name="document_file" id="up_file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
        <?php if ($isEntityView): ?>
        <input type="hidden" name="entity_type" value="<?php echo htmlspecialchars($curType); ?>">
        <input type="hidden" name="entity_id" value="<?php echo htmlspecialchars($curId); ?>">
        <p>Uploading to: <strong><?php echo htmlspecialchars($entityLabel); ?></strong> (<?php echo htmlspecialchars($curType); ?>)</p>
        <?php else: ?>
        <label>Attach to (optional — pick from the list, no id needed)</label>
        <?php echo document_entity_picker_html($pdo, '', ''); ?>
        <?php endif; ?>
        <label for="up_notes">Notes (optional)</label>
        <input type="text" name="notes" id="up_notes" placeholder="e.g. Receipt for March rent">
        <div class="button-group">
            <button type="submit" class="button">Upload</button>
        </div>
    </form>
</div>

<script src="js/entity_picker.js" defer></script>
<?php require_once('components/footer.php'); ?>