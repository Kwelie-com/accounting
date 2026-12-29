<?php
require_once('components/auth.php');

$isHtmx = is_htmx_request();

define('MAX_IMAGE_BYTES', 2 * 1024 * 1024);

$imagesDir = getenv('DONNOTEC_IMAGES_DIR') ?: __DIR__ . '/documents/images';
if (!is_dir($imagesDir)) {
    @mkdir($imagesDir, 0777, true);
}

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('document_image_management.php');
    if (!isset($_FILES['imgfile'])) {
        $errors[] = 'No file uploaded.';
    } elseif ($_FILES['imgfile']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Upload error (code ' . $_FILES['imgfile']['error'] . ').';
    } elseif ($_FILES['imgfile']['size'] > MAX_IMAGE_BYTES) {
        $errors[] = 'File too large (max 2MB).';
    } else {
        $fileName = basename($_FILES['imgfile']['name']);
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $tmpPath = $_FILES['imgfile']['tmp_name'];
        $imgInfo = @getimagesize($tmpPath);
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif']) || $imgInfo === false) {
            $errors[] = 'Unsupported/invalid file type. Allowed: jpg, jpeg, png, gif.';
        } elseif (move_uploaded_file($tmpPath, $imagesDir . '/' . $fileName)) {
            $success = "Image [$fileName] uploaded successfully!";
        } else {
            $errors[] = 'Failed to move uploaded file.';
        }
    }

    if (empty($errors) && $success !== '') {
        if ($isHtmx) {
            header('HX-Trigger: ' . json_encode([
                'refreshImages' => '1',
                'closeModal'    => 'Image added.',
            ]));
            header('Content-Type: text/html; charset=utf-8');
            echo '<div class="success"><p>' . htmlspecialchars($success) . '</p></div>';
            exit;
        }
        $_SESSION['success_message'] = $success;
        header('Location: document_image_management.php');
        exit;
    }

    if (!empty($errors)) {
        $_SESSION['user_error'] = $errors;
        if (!$isHtmx) {
            header('Location: add_document_image.php');
            exit;
        }
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}
?>
<?php if (!$isHtmx): ?>
<h1>Upload Image</h1>
<?php endif; ?>
<?php if (!empty($_SESSION['user_error'])): ?>
<div class="alert">
    <?php foreach ($_SESSION['user_error'] as $error): ?>
    <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
</div>
<?php
    unset($_SESSION['user_error']);
endif;
?>
<div class="form-container">
    <form action="add_document_image.php" method="POST" enctype="multipart/form-data" <?php echo $isHtmx ? 'hx-post="add_document_image.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <label for="imgfile">Image (jpg, jpeg, png, gif — max 2MB):</label>
        <input type="file" name="imgfile" id="imgfile" required accept=".jpg,.jpeg,.png,.gif">
        <div class="button-group">
            <button type="submit">Upload</button>
            <?php if (!$isHtmx): ?>
            <a href="document_image_management.php" class="button">Back</a>
            <?php endif; ?>
        </div>
    </form>
</div>
<?php if (!$isHtmx): ?>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>
<?php endif; ?>