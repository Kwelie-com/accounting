<?php
require_once('components/auth.php');

$isHtmx = is_htmx_request();
if ($isHtmx) {
    unset($_SESSION['success_message'], $_SESSION['error_message']);
}
if (!$isHtmx) {
    require_once('components/header.php');
}

$imagesDir = getenv('DONNOTEC_IMAGES_DIR') ?: __DIR__ . '/documents/images';
if (!is_dir($imagesDir)) {
    @mkdir($imagesDir, 0777, true);
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('document_image_management.php');
    if (isset($_POST['delete'])) {
        $delFile = basename($_POST['delete']);
        $filePath = $imagesDir . '/' . $delFile;
        if (file_exists($filePath)) {
            if (@unlink($filePath)) {
                $success = "Image [$delFile] deleted.";
            } else {
                $errors[] = "Failed to delete [$delFile].";
            }
        } else {
            $errors[] = "File [$delFile] not found.";
        }
    }
}

$files = [];
$scan = @scandir($imagesDir);
if ($scan) {
    foreach ($scan as $f) {
        if ($f[0] === '.') continue;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])) {
            $files[] = $f;
        }
    }
}

if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
?>
<?php if (!$isHtmx): ?>
<h1>Manage Images</h1>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $err): ?>
    <p><?php echo htmlspecialchars($err); ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="success">
    <p><?php echo htmlspecialchars($success); ?></p>
</div>
<?php endif; ?>

<div class="button-container">
    <button type="button" class="button" onclick="openModal()" hx-get="add_document_image.php" hx-target="#modal-host" hx-swap="innerHTML">Upload Image</button>
</div>

<div id="app-modal" class="app-modal">
    <div class="app-modal-content">
        <button type="button" class="app-modal-close" aria-label="Close">&times;</button>
        <div id="modal-host"></div>
    </div>
</div>
<?php endif; ?>

<div id="images-table-fragment" hx-get="document_image_management.php" hx-trigger="refresh" hx-target="this" hx-swap="innerHTML" hx-select="#images-table-fragment">
<?php if (!empty($files)): ?>
<div class="table-scroll">
<table>
    <thead>
        <tr>
            <th>Preview</th>
            <th>Filename</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($files as $f): ?>
        <tr>
            <td>
                <img src="documents/images/<?php echo rawurlencode($f); ?>"
                     alt="preview"
                     style="max-width:80px; max-height:80px;">
            </td>
            <td><?php echo htmlspecialchars($f); ?></td>
            <td>
                <form action="document_image_management.php" method="POST" style="display:inline;">
                    <input type="hidden" name="delete" value="<?php echo htmlspecialchars($f, ENT_QUOTES); ?>">
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="button delete-button"
                            onclick="return confirm('Delete this image?');">Delete</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php else: ?>
<p>No images found in /documents/images/.</p>
<?php endif; ?>
</div>

<?php if (!$isHtmx): ?>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/modal.css?v=<?php echo filemtime(__DIR__ . '/css/modal.css'); ?>">
<script src="js/modal.js?v=<?php echo filemtime(__DIR__ . '/js/modal.js'); ?>" defer></script>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>