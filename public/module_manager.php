<?php
require_once('components/auth.php');

if (!saasFeature('module_manager')) {
    if (isset($_REQUEST['ajax'])) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Module management is managed by your KWELIE administrator.']);
    } else {
        $_SESSION['error_message'] = 'Module management is managed by your KWELIE administrator.';
        header('Location: index.php');
    }
    exit;
}

if (isset($_REQUEST['ajax'])) {
    $action = $_REQUEST['action'] ?? '';
    $requestType = $_REQUEST['request_type'] ?? '';
    $moduleName = $_REQUEST['module_name'] ?? $_REQUEST['module'] ?? '';
    if (empty($moduleName) || basename($moduleName) !== $moduleName) { http_response_code(400); echo "Invalid module name."; exit; }
    if ($requestType === 'get_dialog') {
        if (!checkRole(['module_activate', 'module_deactivate'])) { http_response_code(403); exit('Access Denied.'); }
        $dialogFile = $_GET['dialog'] ?? '';
        if (empty($dialogFile) || basename($dialogFile) !== $dialogFile) { http_response_code(400); echo "Invalid dialog file."; exit; }
        $filePath = MODULES_PATH . $moduleName . '/' . $dialogFile;
        if (file_exists($filePath)) {
            header('Content-Type: text/html; charset=utf-8');
            require_once('components/form_component.php');
            include($filePath);
        } else { http_response_code(404); echo "Dialog file not found."; }
    } elseif ($requestType === 'run_handler') {
        $handlerFile = '';
        if ($action === 'activate_with_config') {
            if (!checkRole(['module_activate'])) { http_response_code(403); exit('Access Denied.'); }
            $handlerFile = MODULES_PATH . $moduleName . '/ajax_install_handler.php';
        } elseif ($action === 'deactivate_with_config') {
            if (!checkRole(['module_deactivate'])) { http_response_code(403); exit('Access Denied.'); }
            $handlerFile = MODULES_PATH . $moduleName . '/ajax_deinit_handler.php';
        }
        if ($handlerFile && file_exists($handlerFile)) { include($handlerFile); }
        else { header('Content-Type: application/json'); http_response_code(404); echo json_encode(['success' => false, 'message' => "Module action handler not found for '$moduleName'."]); }
    } else { http_response_code(400); echo "Invalid AJAX request type."; }
    exit;
}

require_once(CORE_PATH . 'users.php');
require_once(CORE_PATH . 'error_handling.php');
require_once(CORE_PATH . 'module_store.php');
require_once('components/form_component.php');

function canInstall()     { return hasRole('module_install'); }
function canActivate()    { return hasRole('module_activate'); }
function canDeactivate()  { return hasRole('module_deactivate'); }
function canDeleteModule(){ return hasRole('module_delete'); }

$errors = [];
$success = '';
$modulesDir = MODULES_PATH;

if (isset($_SESSION['module_manager_success'])) {
    $success = $_SESSION['module_manager_success'];
    unset($_SESSION['module_manager_success']);
}
if (isset($_SESSION['module_manager_errors'])) {
    $errors = array_merge($errors, $_SESSION['module_manager_errors']);
    unset($_SESSION['module_manager_errors']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $modPath = trim($_POST['module_path'] ?? '');
    $post_errors = [];
    $post_success = '';
    $can_proceed = true;

    if ($modPath !== '') {
        $modPathSafe = basename($modPath);
        if ($modPathSafe === '' || $modPathSafe === '.' || $modPathSafe === '..' || $modPathSafe !== $modPath) {
            $post_errors[] = 'Invalid module path.';
            $modPath = '';
        } else {
            $modPath = $modPathSafe;
        }
    }

    if ($can_proceed) {
        if ($action === 'install' && !saasFeature('module_install')) {
            $post_errors[] = 'Module installation is managed by your KWELIE administrator.';
        } elseif ($action === 'install' && canInstall()) {
            if (!isset($_FILES['module_file']) || $_FILES['module_file']['error'] != UPLOAD_ERR_OK) {
                $post_errors[] = 'Please select a valid .dmod file to upload.';
            } else {
                $tmpPath = $_FILES['module_file']['tmp_name'];
                $originalName = $_FILES['module_file']['name'];
                if (strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) !== 'dmod') {
                    $post_errors[] = 'File must have .dmod extension.';
                } else {
                    require_once(LIB_PATH . 'pclzip/pclzip.lib.php');
                    $archive = new PclZip($tmpPath);
                    $tempExtractName = '_temp_extract_' . uniqid();
                    $extractPath = $modulesDir . '/' . $tempExtractName;
                    if (!mkdir($extractPath, 0777, true)) {
                        $post_errors[] = 'Could not create temporary extraction folder.';
                    } else {
                        $archiveList = $archive->listContent();
                        $unsafeEntry = false;
                        if (is_array($archiveList)) {
                            foreach ($archiveList as $zipEntry) {
                                $zName = $zipEntry['stored_filename'] ?? ($zipEntry['filename'] ?? '');
                                $zName = str_replace('\\', '/', $zName);
                                if ($zName !== '' && $zName[0] === '/') { $unsafeEntry = true; break; }
                                if (preg_match('#^[a-zA-Z]:#', $zName)) { $unsafeEntry = true; break; }
                                foreach (explode('/', $zName) as $seg) {
                                    if ($seg === '..') { $unsafeEntry = true; break 2; }
                                }
                            }
                        } else {
                            $unsafeEntry = true;
                        }
                        if ($unsafeEntry) {
                            rrmdir($extractPath);
                            $post_errors[] = 'Module archive contains an unsafe path (traversal or absolute). Installation aborted.';
                        } else {
                        $commonRoot = findCommonRootFolder($archiveList);
                        $result = $commonRoot ? $archive->extract(PCLZIP_OPT_PATH, $extractPath, PCLZIP_OPT_REMOVE_PATH, $commonRoot) : $archive->extract(PCLZIP_OPT_PATH, $extractPath);
                        if ($result == 0) {
                            $post_errors[] = 'Extraction error: ' . $archive->errorInfo(true);
                        } else {
                            $modulePathName = '';
                            $manifestPath = $extractPath . '/module.json';
                            if (file_exists($manifestPath)) {
                                $manifest = json_decode(file_get_contents($manifestPath), true);
                                if (isset($manifest['name'])) {
                                    $modulePathName = preg_replace('/[^a-zA-Z0-9]/', '', $manifest['name']);
                                }
                            }
                            if (!$modulePathName) {
                                $modulePathName = pathinfo($originalName, PATHINFO_FILENAME);
                            }
                            $finalPath = $modulesDir . '/' . $modulePathName;
                            if (is_dir($finalPath)) {
                                rrmdir($extractPath);
                                $post_errors[] = "A folder named '$modulePathName' already exists in /modules. Cannot install duplicate.";
                            } else {
                                if (!rename($extractPath, $finalPath)) {
                                    rrmdir($extractPath);
                                    $post_errors[] = "Failed to rename temp folder to '$modulePathName'. Installation aborted.";
                                } else {
                                    $post_success = "Module '$modulePathName' extracted successfully. You may now activate it.";
                                }
                            }
                        }
                        }
                    }
                }
            }
        }
        elseif ($action === 'install_from_store' && canInstall()) {
            if (!$modPath) {
                $post_errors[] = 'No module selected for installation from the store.';
            } else {
                $result = install_store_module($modPath);
                if ($result['ok']) { $post_success = $result['message']; }
                else { $post_errors[] = $result['message']; }
            }
        }
        elseif ($action === 'activate' && canActivate()) {
            if (!$modPath) {
                $post_errors[] = 'No module path specified for activation.';
            } else {
                $initFile = $modulesDir . '/' . $modPath . '/init.php';
                if (!file_exists($initFile)) {
                    $post_errors[] = "init.php not found in $modPath folder. Cannot activate.";
                } else {
                    $pdo->prepare("DELETE FROM modules WHERE path = ?")->execute([$modPath]);
                    ob_start();
                    include($initFile);
                    $output = ob_get_clean();
                    if (str_contains(strtolower($output), 'error') || str_contains(strtolower($output), 'failed')) {
                        $post_errors[] = "Module activation script reported an error: " . $output;
                    } else {
                        $post_success = "Module at path [$modPath] activated. Output:\n" . $output;
                    }
                }
            }
        }
        elseif ($action === 'deactivate' && canDeactivate()) {
            if (!$modPath) { $post_errors[] = 'No module path specified for deactivation.'; }
            elseif (saasModuleMandatory($modPath)) {
                $post_errors[] = "Module at path '$modPath' is required by your KWELIE plan and cannot be deactivated.";
            }
            else {
                $deinitFile = $modulesDir . '/' . $modPath . '/deinit.php';
                if (!file_exists($deinitFile)) { $post_errors[] = "deinit.php not found in $modPath folder."; }
                else {
                    ob_start(); include($deinitFile); $output = ob_get_clean();
                    $post_success = "Module at path [$modPath] deactivated. Output:\n" . $output;
                }
            }
        }
        elseif ($action === 'delete' && canDeleteModule()) {
            if (!$modPath) { $post_errors[] = 'No module path specified.'; }
            elseif (saasModuleMandatory($modPath)) {
                $post_errors[] = "Module at path '$modPath' is required by your KWELIE plan and cannot be removed.";
            }
            else {
                $stmt = $pdo->prepare("SELECT is_active FROM modules WHERE path = :path LIMIT 1");
                $stmt->execute([':path' => $modPath]);
                $module = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($module && $module['is_active']) {
                    $post_errors[] = "Cannot remove module at path '$modPath'. You must Deactivate it first.";
                } else {
                    $modFolder = $modulesDir . '/' . $modPath;
                    if (is_dir($modFolder)) {
                        rrmdir($modFolder);
                        $delStmt = $pdo->prepare("DELETE FROM modules WHERE path = :path");
                        $delStmt->execute([':path' => $modPath]);
                        $post_success = "Module folder [$modPath] and any inactive database records deleted successfully.";
                    } else {
                        $post_errors[] = "Module folder [$modPath] not found or already removed.";
                    }
                }
            }
        }
    }

    if (!empty($post_errors)) {
        $_SESSION['module_manager_errors'] = $post_errors;
    }
    if (!empty($post_success)) {
        $_SESSION['module_manager_success'] = $post_success;
    }
    $redirectTab = 'setup';
    if ($action === 'install') { $redirectTab = 'install'; }
    elseif ($action === 'install_from_store') { $redirectTab = 'store'; }
    header("Location: module_manager.php?tab=" . urlencode($redirectTab));
    exit;
}

function rrmdir($dirPath) {
    if (!is_dir($dirPath)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dirPath, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) { if ($file->isDir()) { rmdir($file->getRealPath()); } else { unlink($file->getRealPath()); } }
    rmdir($dirPath);
}

function findCommonRootFolder(array $archiveList): string {
    if (empty($archiveList)) return '';
    $paths = [];
    foreach ($archiveList as $item) {
        $filename = $item['filename'] ?? '';
        if (!$filename) continue;
        $parts = explode('/', $filename);
        if (!empty($parts[0])) { $paths[] = $parts[0]; }
    }
    $paths = array_unique($paths);
    if (count($paths) === 1) { return reset($paths); }
    return '';
}

require_once('components/header.php');

$tab = $_GET['tab'] ?? 'setup';
if (!in_array($tab, ['store', 'install', 'setup'], true)) { $tab = 'setup'; }
$canInstallTab = saasFeature('module_install');
if ($tab === 'install' && !$canInstallTab) { $tab = 'setup'; }

$stmt = $pdo->query("SELECT path, is_active FROM modules");
$activeModulesDb = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$installedModules = [];
if (is_dir($modulesDir)) {
    $dirs = scandir($modulesDir);
    foreach ($dirs as $d) {
        if ($d === '.' || $d === '..') continue;
        if (preg_match('/\.bak/i', $d)) continue;
        $fullPath = $modulesDir . '/' . $d;
        if (is_dir($fullPath)) {
            $manifestPath = $fullPath . '/module.json';
            $moduleInfo = [
                'path' => $d,
                'name' => $d,
                'version' => 'N/A',
                'description' => 'No module.json found.',
                'has_config_dialog' => file_exists($fullPath . '/config_dialog.php'),
                'has_deinit_dialog' => file_exists($fullPath . '/deinit_dialog.php'),
                'is_active' => isset($activeModulesDb[$d]) && $activeModulesDb[$d] == 1,
                'is_in_db' => isset($activeModulesDb[$d]),
                'mandatory' => saasModuleMandatory($d)
            ];

            if (file_exists($manifestPath)) {
                $manifest = json_decode(file_get_contents($manifestPath), true);
                if ($manifest) {
                    $moduleInfo['name'] = $manifest['name'] ?? $d;
                    $moduleInfo['version'] = $manifest['version'] ?? 'N/A';
                    $moduleInfo['description'] = $manifest['description'] ?? 'No description provided.';
                }
            }
            $installedModules[] = $moduleInfo;
        }
    }
}
sort($installedModules);
?>
<div class="module-manager-page">
<div class="page-header">
    <h1>Module Manager</h1>
    <nav class="tab-nav">
        <a href="module_manager.php?tab=store" class="button<?php echo $tab === 'store' ? ' button-primary' : ''; ?>">Module Store</a>
        <?php if ($canInstallTab): ?>
        <a href="module_manager.php?tab=install" class="button<?php echo $tab === 'install' ? ' button-primary' : ''; ?>">Module Install</a>
        <?php endif; ?>
        <a href="module_manager.php?tab=setup" class="button<?php echo $tab === 'setup' ? ' button-primary' : ''; ?>">Module Setup</a>
    </nav>
</div>
<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $err): ?><p><?php echo nl2br(htmlspecialchars($err)); ?></p><?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($success): ?>
<div class="success">
    <p><?php echo nl2br(htmlspecialchars($success)); ?></p>
</div>
<?php endif; ?>

<?php
$catalogModules   = list_catalog_modules();
$storeConfigured  = is_dir(MODULE_STORE_PATH);
$availableModules = array_values(array_filter($catalogModules, static fn($m) => !$m['installed']));
$installedCatalog = array_values(array_filter($catalogModules, static fn($m) => $m['installed']));
?>
<?php if ($tab === 'store'): ?>
<section>
    <h2>Module Store</h2>
    <p class="muted">Browse the official modules available for your system. Click <strong>Install</strong> to add one, then turn it on in the Module Setup tab.</p>
    <div class="table-scroll">
    <table class="settings-table">
        <thead>
            <tr>
                <th>Module Name</th>
                <th>Version</th>
                <th>Description</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$storeConfigured): ?>
                <tr class="empty-row"><td colspan="5">The module store isn't set up yet.</td></tr>
            <?php elseif (empty($catalogModules)): ?>
                <tr class="empty-row"><td colspan="5">There are no modules in the store yet.</td></tr>
            <?php else: ?>
                <?php foreach ($availableModules as $module): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($module['name']); ?></td>
                        <td><?php echo htmlspecialchars($module['version']); ?></td>
                        <td><?php echo htmlspecialchars($module['description']); ?></td>
                        <td><span class="status-badge status-active">Available</span></td>
                        <td>
                            <div class="action-group">
                            <?php if (canInstall()): ?>
                                <form action="module_manager.php" method="POST" class="module-action-form">
                                    <input type="hidden" name="module_path" value="<?php echo htmlspecialchars($module['folder']); ?>">
                                    <button type="submit" name="action" value="install_from_store" class="button">Install</button>
                                </form>
                            <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php foreach ($installedCatalog as $module): ?>
                    <?php
                    $isActive = (isset($activeModulesDb[$module['install_name']]) && $activeModulesDb[$module['install_name']] == 1)
                        || (isset($activeModulesDb[$module['folder']]) && $activeModulesDb[$module['folder']] == 1);
                    $storeStatus = $isActive ? 'Activated' : 'Deactivated';
                    $storeBadge = $isActive ? 'status-active' : 'status-neutral';
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($module['name']); ?></td>
                        <td><?php echo htmlspecialchars($module['version']); ?></td>
                        <td><?php echo htmlspecialchars($module['description']); ?></td>
                        <td><span class="status-badge <?php echo $storeBadge; ?>"><?php echo $storeStatus; ?></span></td>
                        <td>&mdash;</td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    </div>
</section>
<?php elseif ($tab === 'install'): ?>
<section>
    <h2>Module Install</h2>
    <p class="muted">Install a module from a downloaded <code>.dmod</code> file. For official modules, use the Module Store tab instead.</p>
    <?php if (canInstall()): ?>
    <form method="POST" enctype="multipart/form-data" class="dmod-install-row">
        <input type="hidden" name="action" value="install">
        <input type="file" name="module_file" accept=".dmod" required aria-label="Module archive (.dmod)">
        <button type="submit" class="button">Install Module</button>
    </form>
    <p><a href="https://kwelie.com/module.php" target="_blank" rel="noopener noreferrer" class="button">Browse for Official Modules</a></p>
    <?php else: ?>
    <p class="muted">Your account doesn't have permission to install modules. Please contact your administrator.</p>
    <?php endif; ?>
</section>
<?php else: ?>

<section>
    <h2>Installed Modules</h2>
    <p class="muted">Turn installed modules on or off. You can also remove a module you no longer need — this can't be undone.</p>
    <div class="table-scroll">
    <table class="settings-table">
        <thead>
            <tr>
                <th>Module Name</th>
                <th>Version</th>
                <th>Description</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($installedModules)): ?>
                <tr class="empty-row"><td colspan="5">No modules are installed yet. Install one from the Module Store tab.</td></tr>
            <?php else: ?>
                <?php foreach ($installedModules as $module): ?>
                    <?php
                    $statusText = $module['is_active'] ? 'Activated' : 'Deactivated';
                    $statusBadge = $module['is_active'] ? 'status-active' : 'status-neutral';
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($module['name']); ?></td>
                        <td><?php echo htmlspecialchars($module['version']); ?></td>
                        <td><?php echo htmlspecialchars($module['description']); ?></td>
                        <td><span class="status-badge <?php echo $statusBadge; ?>"><?php echo htmlspecialchars($statusText); ?></span></td>
                        <td>
                            <div class="action-group">
                            <?php if ($module['mandatory']): ?>
                                <span class="muted module-mandatory-note" title="This module is required by your KWELIE plan and cannot be turned off or removed.">Required</span>
                            <?php else: ?>
                            <?php if (!$module['is_active'] && canActivate()): ?>
                                <form action="module_manager.php" method="POST" class="module-action-form">
                                    <input type="hidden" name="module_path" value="<?php echo htmlspecialchars($module['path']); ?>">
                                    <button type="submit" name="action" value="activate" class="button" data-has-config-dialog="<?php echo $module['has_config_dialog'] ? 'true' : 'false'; ?>">Activate</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($module['is_active'] && canDeactivate()): ?>
                                <form action="module_manager.php" method="POST" class="module-action-form">
                                    <input type="hidden" name="module_path" value="<?php echo htmlspecialchars($module['path']); ?>">
                                    <button type="submit" name="action" value="deactivate" class="button delete-button" data-has-deinit-dialog="<?php echo $module['has_deinit_dialog'] ? 'true' : 'false'; ?>"
                                        onclick="<?php if (!$module['has_deinit_dialog']) echo "return confirm('Are you sure you want to deactivate this module?');"; ?>">
                                        Deactivate
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if (!$module['is_active'] && canDeleteModule()): ?>
                                <form action="module_manager.php" method="POST" class="module-action-form">
                                    <input type="hidden" name="module_path" value="<?php echo htmlspecialchars($module['path']); ?>">
                                    <button type="submit" name="action" value="delete" class="button delete-button remove-button">
                                        Remove
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    </div>
</section>
<?php endif; ?>
</div>

<div id="moduleActionModal" class="transaction-modal" style="align-items: flex-start; padding-top: 2%;">
    <div class="transaction-modal-content" style="max-width: 800px;" id="moduleActionModalContent">
    </div>
</div>
<div id="confirmRemoveModal" class="transaction-modal" style="align-items: flex-start; padding-top: 2%;">
    <div class="transaction-modal-content" style="max-width: 500px; height: auto;">
        <span class="transaction-close-modal">×</span>
        <h2>Confirm Module Removal</h2>
        <p>This action is permanent and will delete the entire module folder. This cannot be undone.</p>
        <p>To confirm, please type the path of the module (<strong id="confirmModuleName"></strong>) into the box below.</p>
        <form id="confirm-remove-form" action="module_manager.php" method="POST">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" id="confirm-remove-module-name-hidden" name="module_path">
            <input type="text" id="confirm-remove-input" autocomplete="off">
            <div class="button-group" style="margin-top: 15px; justify-content: flex-end;">
                <button type="button" class="button close-confirm-modal">Cancel</button>
                <button type="submit" id="confirm-remove-btn" class="button delete-button" disabled>Permanently Remove</button>
            </div>
        </form>
    </div>
</div>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<style>
.module-manager-page { max-width: 1100px; margin: 0 auto; padding: 0 4px 40px; }

.module-manager-page .page-header {
    display: flex; justify-content: space-between; align-items: center;
    flex-wrap: wrap; gap: 12px; margin-bottom: 20px; padding-bottom: 16px;
    border-bottom: 1px solid var(--color-table-border);
}
.module-manager-page .page-header h1 { margin: 0; font-size: 24px; }
.module-manager-page .tab-nav { display: flex; gap: 6px; }
.module-manager-page .tab-nav .button {
    margin: 0; padding: 8px 20px; background: var(--color-primary); color: var(--color-surface);
    border: 1px solid var(--color-primary); border-radius: var(--radius-sm);
    font-weight: bold; font-size: 14px; text-decoration: none;
}
.module-manager-page .tab-nav .button:hover { background: var(--color-primary-dark); color: var(--color-surface); }
.module-manager-page .tab-nav .button.button-primary {
    background: var(--color-surface); color: var(--color-primary); border-color: var(--color-primary);
}
.module-manager-page .tab-nav .button.button-primary:hover { background: var(--color-surface); color: var(--color-primary); }

.module-manager-page section {
    background: var(--color-surface); border: 1px solid var(--color-table-border);
    border-radius: var(--radius-md); padding: 22px 26px; margin-bottom: 22px;
    box-shadow: var(--shadow-sm);
}
.module-manager-page section > h2 {
    margin: 0 0 10px; font-size: 18px; color: var(--color-text);
    padding-bottom: 10px; border-bottom: 2px solid var(--color-primary);
}
.module-manager-page .muted { color: var(--color-muted); font-size: 13px; line-height: 1.5; }
.module-manager-page code { background: var(--color-bg); padding: 1px 5px; border-radius: 3px; font-size: 0.9em; }

.module-manager-page .table-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 12px 0; }
.module-manager-page .settings-table {
    width: 100%; border-collapse: collapse; margin: 0; font-size: 13px; background: var(--color-surface);
    box-shadow: none; border-radius: 0; overflow: visible;
}
.module-manager-page .settings-table th {
    background: var(--color-primary); color: var(--color-surface); text-align: left;
    padding: 10px 12px; font-size: 12px; font-weight: bold; white-space: nowrap; cursor: default;
}
.module-manager-page .settings-table td { padding: 10px 12px; border-bottom: 1px solid var(--color-table-border); vertical-align: middle; }
.module-manager-page .settings-table tbody tr:nth-child(even) { background: var(--color-form-tint); }
.module-manager-page .settings-table tbody tr:hover { background: var(--color-row-hover); }
.module-manager-page .settings-table tbody tr:last-child td { border-bottom: none; }
.module-manager-page .empty-row td { text-align: center; color: var(--color-muted); padding: 26px 16px; font-style: italic; }

.module-manager-page .status-badge {
    display: inline-block; padding: 2px 9px; border-radius: 10px; font-size: 11px; font-weight: bold; white-space: nowrap;
}
.module-manager-page .status-active { background: var(--color-success-bg); color: var(--color-success-text); }
.module-manager-page .status-neutral { background: var(--color-form-tint); color: var(--color-muted); border: 1px solid var(--color-table-border); }
.module-manager-page .status-expired { background: var(--color-warning); color: #6a4f00; }

.module-manager-page .action-group { display: flex; gap: 6px; flex-wrap: wrap; }
.module-manager-page .action-group form { margin: 0; display: inline; }
.module-manager-page .action-group .button { margin: 0; padding: 5px 11px; font-size: 12px; white-space: nowrap; }
.module-manager-page .module-mandatory-note { font-size: 12px; font-style: italic; color: var(--color-muted); padding: 5px 0; cursor: help; }

.module-manager-page .dmod-install-row { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin: 12px 0; }
.module-manager-page .dmod-install-row input[type="file"] { margin: 0; }

.transaction-modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.4); }
.transaction-modal-content { background-color: #fefefe; margin: 5% auto; padding: 20px; border: 1px solid #888; width: 80%; border-radius: 5px; position: relative; }
.transaction-close-modal { color: #aaa; float: right; font-size: 28px; font-weight: bold; cursor: pointer; }
.transaction-close-modal:hover, .transaction-close-modal:focus { color: black; text-decoration: none; }
.top-info-flex { display: flex; flex-wrap: wrap; gap: 20px; margin-bottom: 15px; }
.top-info-flex > div { flex: 1; min-width: 150px; }
.top-info-flex select { width: 100%; max-width: 100%; }
#confirm-remove-input { width: 100%; max-width: 100%; }

@media (max-width: 768px) {
    .module-manager-page .page-header { flex-direction: column; align-items: stretch; }
    .module-manager-page .tab-nav .button { flex: 1; text-align: center; }
    .module-manager-page section { padding: 16px; }
    .module-manager-page .action-group { flex-direction: column; align-items: stretch; }
    .module-manager-page .action-group .button { width: 100%; }
    .module-manager-page .dmod-install-row { flex-direction: column; align-items: stretch; }
    .module-manager-page .dmod-install-row .button { width: 100%; }
}
</style>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const moduleActionModal = document.getElementById('moduleActionModal');
    const modalContent = document.getElementById('moduleActionModalContent');
    const confirmRemoveModal = document.getElementById('confirmRemoveModal');

    document.querySelectorAll('.module-action-form').forEach(form => {
        form.addEventListener('submit', function(e) {
            const modulePath = this.querySelector('input[name="module_path"]').value;
            const actionButton = this.querySelector('button[name="action"]');
            const action = actionButton.value;
            const hasConfigDialog = actionButton.dataset.hasConfigDialog === 'true';
            const hasDeinitDialog = actionButton.dataset.hasDeinitDialog === 'true';

            if (action === 'activate' && hasConfigDialog) {
                e.preventDefault();
                loadModalContent(modulePath, 'config_dialog.php', 'activate_with_config');
            } else if (action === 'deactivate' && hasDeinitDialog) {
                e.preventDefault();
                loadModalContent(modulePath, 'deinit_dialog.php', 'deactivate_with_config');
            } else if (action === 'delete') {
                e.preventDefault();
                showConfirmRemoveModal(modulePath);
            }
        });
    });

    function loadModalContent(modulePath, dialogFile, handlerAction) {
        fetch(`module_manager.php?ajax=true&request_type=get_dialog&module=${encodeURIComponent(modulePath)}&dialog=${encodeURIComponent(dialogFile)}&_=${Date.now()}`)
            .then(response => {
                if (!response.ok) {
                    return response.text().then(text => { throw new Error(text || `HTTP error! status: ${response.status}`); });
                }
                return response.text();
            })
            .then(html => {
                modalContent.innerHTML = html;
                moduleActionModal.style.display = 'flex';
                const newForm = modalContent.querySelector('form');
                if (newForm) {
                    newForm.addEventListener('submit', function(ev) {
                        ev.preventDefault();
                        handleDynamicFormSubmit(modulePath, handlerAction, newForm);
                    });
                }
                const closeButton = modalContent.querySelector('.transaction-close-modal, .close-modal-btn');
                if (closeButton) {
                    closeButton.addEventListener('click', () => {
                        moduleActionModal.style.display = 'none';
                    });
                }
            })
            .catch(error => {
                console.error('Error loading dialog:', error);
                alert('Could not load the dialog: ' + error.message);
            });
    }

    function handleDynamicFormSubmit(modulePath, handlerAction, formElement) {
        const formData = new FormData(formElement);
        formData.append('ajax', 'true');
        formData.append('request_type', 'run_handler');
        formData.append('module_name', modulePath);
        formData.append('action', handlerAction);

        fetch('module_manager.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Success: ' + data.message);
                window.location.reload();
            } else {
                alert('Error: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('An unexpected error occurred. Please check the console.');
        })
        .finally(() => {
            moduleActionModal.style.display = 'none';
        });
    }

    function showConfirmRemoveModal(modulePath) {
        document.getElementById('confirmModuleName').textContent = modulePath;
        document.getElementById('confirm-remove-module-name-hidden').value = modulePath;
        const confirmInput = document.getElementById('confirm-remove-input');
        const confirmBtn = document.getElementById('confirm-remove-btn');
        confirmInput.value = '';
        confirmBtn.disabled = true;
        confirmRemoveModal.style.display = 'flex';
    }

    document.getElementById('confirm-remove-input').addEventListener('input', function() {
        const confirmBtn = document.getElementById('confirm-remove-btn');
        const modulePath = document.getElementById('confirmModuleName').textContent;
        confirmBtn.disabled = this.value !== modulePath;
    });

    confirmRemoveModal.querySelector('.transaction-close-modal').addEventListener('click', () => {
        confirmRemoveModal.style.display = 'none';
    });
    confirmRemoveModal.querySelector('.close-confirm-modal').addEventListener('click', () => {
        confirmRemoveModal.style.display = 'none';
    });
});
</script>
<?php require_once('components/footer.php'); ?>
