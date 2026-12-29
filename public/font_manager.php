<?php
require_once('components/auth.php');

if (!checkRole(['document_editor'])) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    require_once('components/header.php');
    ?>
    <h1>Font Manager</h1>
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

require_once('components/header.php');

$fontDir = PRIVATE_PATH . '/fonts/';
$fpdfLibDir = PRIVATE_PATH . '/lib/fpdf186/';
$fpdfFontDir = $fpdfLibDir . 'font/';
$manifestFile = $fontDir . 'font_manifest.json';

$errors = [];
$success = '';

if (!is_dir($fontDir)) {
    if (!mkdir($fontDir, 0777, true)) {
        die("FATAL ERROR: Could not create the private fonts directory. Please check permissions.");
    }
}
if (!file_exists($manifestFile)) {
    if (file_put_contents($manifestFile, '[]') === false) {
        die("FATAL ERROR: Could not create the font_manifest.json file. Please check permissions.");
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_font') {
    csrf_require('font_manager.php');
    error_log("--- FONT DELETION PROCESS STARTED ---");
    $fontFamilyToDelete = $_POST['font_family'] ?? '';
    if ($fontFamilyToDelete) {
        $manifest = json_decode(file_get_contents($manifestFile), true);
        $newManifest = [];
        $fontToDelete = null;
        foreach ($manifest as $font) {
            if ($font['family'] === $fontFamilyToDelete) {
                $fontToDelete = $font;
            } else {
                $newManifest[] = $font;
            }
        }

        if ($fontToDelete) {
            $originalDir = $fontDir . $fontToDelete['family'];
            error_log("Attempting to delete original font directory: " . $originalDir);
            if (is_dir($originalDir)) {
                $filesInDir = glob($originalDir . '/*.*');
                if ($filesInDir) {
                    array_map('unlink', $filesInDir);
                }
                rmdir($originalDir);
            }

            foreach ($fontToDelete['files'] as $style => $filename) {
                $fpdfBasename = pathinfo($filename, PATHINFO_FILENAME);
                $phpFile = $fpdfFontDir . $fpdfBasename . '.php';
                $zFile = $fpdfFontDir . $fpdfBasename . '.z';

                error_log("Attempting to delete FPDF PHP file: " . $phpFile);
                if (file_exists($phpFile)) {
                    if (!unlink($phpFile)) {
                        $errors[] = "Could not delete FPDF file: " . basename($phpFile) . ". Please check server permissions for the 'private/lib/fpdf186/font/' directory.";
                    }
                } else {
                    error_log("FPDF PHP file not found: " . $phpFile);
                }

                error_log("Attempting to delete FPDF Z file: " . $zFile);
                if (file_exists($zFile)) {
                    if (!unlink($zFile)) {
                        $errors[] = "Could not delete FPDF file: " . basename($zFile) . ". Please check server permissions for the 'private/lib/fpdf186/font/' directory.";
                    }
                } else {
                    error_log("FPDF Z file not found: " . $zFile);
                }
            }

            if (empty($errors)) {
                file_put_contents($manifestFile, json_encode($newManifest, JSON_PRETTY_PRINT));
                $success = "Font '{$fontToDelete['name']}' was successfully deleted.";
            }
        } else {
            $errors[] = "Font to delete was not found in the manifest.";
        }
    }
    error_log("--- FONT DELETION PROCESS FINISHED ---");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['font_file'])) {
    csrf_require('font_manager.php');
    error_log("--- FONT UPLOAD PROCESS STARTED ---");
    $fontName = trim($_POST['font_name'] ?? '');
    if (empty($fontName)) {
        $errors[] = "Font Name is required.";
    }
    if ($_FILES['font_file']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = "File upload error. Code: " . $_FILES['font_file']['error'];
    }

    if (empty($errors)) {
        $originalFileName = $_FILES['font_file']['name'];
        $tmpPath = $_FILES['font_file']['tmp_name'];
        $ext = strtolower(pathinfo($originalFileName, PATHINFO_EXTENSION));

        if (!in_array($ext, ['ttf', 'otf'])) {
            $errors[] = "Invalid file type. Only .ttf and .otf are supported.";
        } else {
            $fontFamily = preg_replace('/[^a-zA-Z0-9]/', '', $fontName);
            if (empty($fontFamily)) {
                $errors[] = "Font Name must contain at least one alphanumeric character.";
            } else {
                $fontStorageDir = $fontDir . $fontFamily;
                if (!is_dir($fontStorageDir)) {
                    mkdir($fontStorageDir, 0777, true);
                }
                $newFileName = $fontFamily . '-Regular.' . $ext;
                $destination = $fontStorageDir . '/' . $newFileName;

                error_log("Moving uploaded font to: " . $destination);
                if (move_uploaded_file($tmpPath, $destination)) {
                    $original_cwd = getcwd();
                    error_log("Original CWD: " . $original_cwd);
                    chdir($fpdfFontDir);
                    error_log("Changed CWD to: " . getcwd());
                    require_once($fpdfLibDir . 'makefont/makefont.php');

                    try {
                        error_log("Calling MakeFont for source: " . $destination);
                        MakeFont($destination, 'cp1252', true);
                        $success = "Font '$fontName' uploaded and processed successfully!";

                        $manifest = json_decode(file_get_contents($manifestFile), true);
                        $manifest[] = [
                            'name' => $fontName,
                            'family' => $fontFamily,
                            'files' => ['regular' => $newFileName]
                        ];
                        file_put_contents($manifestFile, json_encode($manifest, JSON_PRETTY_PRINT));

                    } catch (Exception $e) {
                        $errors[] = "FPDF Font Generation Error: " . $e->getMessage();
                        @unlink($destination);
                        @rmdir($fontStorageDir);
                    } finally {
                        chdir($original_cwd);
                        error_log("Restored CWD to: " . getcwd());
                    }
                } else {
                    $errors[] = "Failed to move uploaded file to destination.";
                }
            }
        }
    }
    error_log("--- FONT UPLOAD PROCESS FINISHED ---");
}

$currentFonts = json_decode(file_get_contents($manifestFile), true);
?>
<h1>Font Manager</h1>

<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?><p><?php echo htmlspecialchars($error); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="success">
    <p><?php echo htmlspecialchars($success); ?></p>
</div>
<?php endif; ?>

<div class="form-container" style="max-width: 600px;">
    <h3>Upload New Font</h3>
    <p>Upload the "Regular" style of a font family. Bold and Italic styles are not yet supported by this uploader.</p>
    <form action="font_manager.php" method="POST" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <label for="font_name">Font Name (e.g., "Open Sans")</label>
        <input type="text" name="font_name" id="font_name" required>

        <label for="font_file">Font File (Regular style, .ttf or .otf)</label>
        <input type="file" name="font_file" id="font_file" accept=".ttf,.otf" required>

        <div class="button-group" style="margin-top: 15px;">
            <button type="submit">Upload and Process Font</button>
            <a href="document_editor.php" class="button">Back to Editor</a>
        </div>
    </form>
</div>

<div class="form-container" style="max-width: 600px; margin-top: 20px;">
    <h3>Installed Custom Fonts</h3>
    <?php if (!empty($currentFonts)): ?>
    <table>
        <thead>
            <tr>
                <th>Font Name</th>
                <th>CSS Family</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($currentFonts as $font): ?>
            <tr>
                <td><?php echo htmlspecialchars($font['name']); ?></td>
                <td><?php echo htmlspecialchars($font['family']); ?></td>
                <td>
                    <form action="font_manager.php" method="POST" onsubmit="return confirm('Are you sure you want to delete this font? This cannot be undone.');">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete_font">
                        <input type="hidden" name="font_family" value="<?php echo htmlspecialchars($font['family']); ?>">
                        <button type="submit" class="button delete-button">Delete</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p>No custom fonts have been uploaded yet.</p>
    <?php endif; ?>
</div>

<link rel="stylesheet" href="css/table.css">

<?php require_once('components/footer.php'); ?>
