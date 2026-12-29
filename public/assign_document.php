<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'documents.php');
require_once(CORE_PATH . 'audit_logs.php');

$isHtmx = is_htmx_request();

$userId = (int)($_SESSION['user_id'] ?? 0);
$canAdd = hasRole('documents_add');

$docId = (int)($_GET['document_id'] ?? $_POST['document_id'] ?? 0);
$doc = $docId ? document_get($pdo, $docId) : null;

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('documents.php');
    if ($canAdd && $doc) {
        $et = trim((string)($_POST['entity_type'] ?? ''));
        $eid = trim((string)($_POST['entity_id'] ?? ''));
        $res = document_assign($pdo, $docId, $et, $eid);
        if ($res['ok']) {
            createAuditLog($pdo, $userId, 'document_assign', 'document', $docId, 'Assigned to ' . $et . '/' . $eid);
            $_SESSION['success_message'] = 'Document assigned.';
            header('Location: documents.php?entity_type=' . urlencode($et) . '&entity_id=' . urlencode($eid));
            exit;
        }
        $errors[] = $res['error'];
    } elseif (!$canAdd) {
        $errors[] = 'Access denied.';
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}

if (!$canAdd) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to assign documents.';
    unset($_SESSION['error_message']);
}
if ($canAdd && !$doc) {
    $errors[] = 'Document not found (it may have been deleted).';
}

if (!$isHtmx && !checkRole(['documents_add'])) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied.';
    unset($_SESSION['error_message']);
}

$selType = trim((string)($_POST['entity_type'] ?? $_GET['entity_type'] ?? ''));
$selId = trim((string)($_POST['entity_id'] ?? $_GET['entity_id'] ?? ''));
$search = trim((string)($_POST['picker_search'] ?? $_GET['picker_search'] ?? ''));
$start = trim((string)($_POST['picker_start'] ?? $_GET['picker_start'] ?? ''));
$end = trim((string)($_POST['picker_end'] ?? $_GET['picker_end'] ?? ''));

$showForm = ($canAdd && $doc);
$picker = $showForm ? document_entity_picker_html($pdo, $selType, $selId, $search, $start, $end) : '';

if ($isHtmx) {
    if (!empty($errors)) {
        echo '<div class="alert">';
        foreach ($errors as $e) {
            echo '<p>' . htmlspecialchars($e) . '</p>';
        }
        echo '</div>';
    }
    if ($showForm) {
        echo '<div class="form-container">';
        echo '<form method="post" action="assign_document.php">';
        echo csrf_field();
        echo '<input type="hidden" name="document_id" value="' . $docId . '">';
        echo $picker;
        echo '<div class="button-group">';
        echo '<button type="submit" class="button">Assign</button>';
        echo '</div>';
        echo '</form>';
        echo '</div>';
    }
    exit;
}
?>
<h1>Assign Document</h1>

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
    <a href="documents.php" class="button">← Back to Inbox</a>
</div>

<?php if ($showForm): ?>
<div class="form-container">
    <form method="post" action="assign_document.php">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="document_id" value="<?php echo $docId; ?>">
        <?php echo $picker; ?>
        <div class="button-group">
            <button type="submit" class="button">Assign</button>
        </div>
    </form>
</div>
<?php endif; ?>

<script src="js/entity_picker.js" defer></script>
<?php require_once('components/footer.php'); ?>