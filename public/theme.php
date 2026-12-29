<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'theming.php');
theming_ensure_schema($pdo);

$errors = [];
$isHtmx = is_htmx_request();
if ($isHtmx) { unset($_SESSION['flash_message'], $_SESSION['error_message']); }
$flash = $_SESSION['flash_message'] ?? null;
unset($_SESSION['flash_message']);

if (!checkRole(['admin'])) {
    if (!$isHtmx) { require_once('components/header.php'); }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to view this page.';
    unset($_SESSION['error_message']);
    ?>
    <?php if (!$isHtmx): ?>
    <h1>Theme</h1>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
        <div class="alert">
            <?php foreach ($errors as $error): ?>
                <p><?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (!$isHtmx) require_once('components/footer.php'); ?>
    <?php
    exit;
}

$editingKey = null;
$formValues = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('theme.php');
    $action = $_POST['action'] ?? '';

    if ($action === 'set_default') {
        $key = trim($_POST['theme_key'] ?? '');
        if (setDefaultTheme($pdo, $key)) {
            $_SESSION['flash_message'] = '"' . htmlspecialchars(themeLabel($pdo, $key)) . '" is now the default theme.';
            header('Location: theme.php');
            exit;
        }
        $errors[] = 'Could not set that theme as default (it may not exist).';

    } elseif ($action === 'delete') {
        $key = trim($_POST['theme_key'] ?? '');
        $r = deleteTheme($pdo, $key);
        if ($r['ok']) {
            $_SESSION['flash_message'] = $r['message'];
            header('Location: theme.php');
            exit;
        }
        $errors[] = $r['message'];

    } elseif ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $tokens = collectThemeTokens();
        $r = createTheme($pdo, $name, $tokens, 0, (int)($_SESSION['user_id'] ?? 0));
        if ($r['ok']) {
            $_SESSION['flash_message'] = $r['message'];
            header('Location: theme.php');
            exit;
        }
        $errors[] = $r['message'];
        $formValues = $tokens;
        $editingKey = '__new__';

    } elseif ($action === 'update') {
        $key = trim($_POST['theme_key'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $tokens = collectThemeTokens();
        $r = updateTheme($pdo, $key, $tokens, $name);
        if ($r['ok']) {
            $_SESSION['flash_message'] = $r['message'];
            header('Location: theme.php');
            exit;
        }
        $errors[] = $r['message'];
        $editingKey = $key;
        $formValues = $tokens;
    } else {
        $errors[] = 'Unknown action.';
    }
}

$editParam = isset($_GET['edit']) ? trim($_GET['edit']) : null;
$showNew = isset($_GET['new']);
$fromParam = isset($_GET['from']) ? trim($_GET['from']) : null;
$editorTokenSet = [];
$editorKey = null;
$editorName = '';
$editorMode = 'create';
$editorOpen = false;
$editorFromKey = null;
$editorFromLabel = null;

if ($editingKey !== null) {
    $editorOpen = true;
    $editorTokenSet = $formValues;
    if ($editingKey === '__new__') {
        $editorMode = 'create';
        $editorName = trim($_POST['name'] ?? '');
    } else {
        $editorMode = 'update';
        $editorKey = $editingKey;
        $editorName = trim($_POST['name'] ?? '');
    }
} elseif ($editParam !== null) {
    $existing = getTheme($pdo, $editParam);
    if ($existing && $existing['key'] !== DEFAULT_THEME_KEY) {
        $editorOpen = true;
        $editorMode = 'update';
        $editorKey = $existing['key'];
        $editorName = $existing['name'];
        $editorTokenSet = $existing['token_set'];
    }
} elseif ($showNew) {
    $editorOpen = true;
    $editorMode = 'create';
    if ($fromParam !== null && $fromParam !== '') {
        $fromTheme = getTheme($pdo, $fromParam);
        if ($fromTheme) {
            $editorTokenSet = $fromTheme['token_set'];
            $editorFromKey = $fromTheme['key'];
            $editorFromLabel = $fromTheme['name'];
        }
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}

$activeTheme = getActiveTheme($pdo);
$themes = listThemes($pdo);


function collectThemeTokens(): array
{
    $out = [];
    $submitted = $_POST['tok'] ?? [];
    if (!is_array($submitted)) {
        return $out;
    }
    foreach ($submitted as $name => $value) {
        if (isset(THEME_TOKEN_SCHEMA[$name])) {
            $out[$name] = is_string($value) ? trim($value) : '';
        }
    }
    return $out;
}

function themeTokenGroups(): array
{
    return [
        'Surfaces & text' => ['--color-bg', '--color-text', '--color-surface', '--color-border', '--color-table-border', '--color-muted'],
        'Primary / footer / nav' => ['--color-primary', '--color-primary-hover', '--color-primary-dark', '--color-primary-darker', '--color-footer-bg', '--color-footer-text'],
        'Semantic actions' => ['--color-success', '--color-success-hover', '--color-success-bg', '--color-success-text', '--color-danger', '--color-danger-hover', '--color-alert-bg', '--color-alert-text', '--color-warning'],
        'Status / accent' => ['--color-accent', '--color-error', '--color-status-closed', '--color-status-open', '--color-info', '--color-grey'],
        'Secondary tints' => ['--color-row-hover', '--color-th-tint', '--color-form-tint', '--color-filter-chip'],
        'Account-type colors' => ['--color-account-asset', '--color-account-liability', '--color-account-equity', '--color-account-revenue', '--color-account-expense', '--color-account-default'],
        'Typography' => ['--font-family-base'],
        'Shadows' => ['--shadow-sm', '--shadow-md', '--shadow-modal'],
    ];
}

function themeGroupSlug(string $label): string
{
    $slug = strtolower($label);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim($slug, '-');
}

function themeCustomFonts(): array
{
    $manifest = PRIVATE_PATH . '/fonts/font_manifest.json';
    if (!is_file($manifest)) {
        return [];
    }
    $fonts = json_decode((string)file_get_contents($manifest), true);
    return is_array($fonts) ? $fonts : [];
}

function renderTokenEditor(array $tokenSet, string $mode, array $themes, ?string $fromKey): void
{
    foreach (themeTokenGroups() as $groupLabel => $names):
        $slug = themeGroupSlug($groupLabel);
        ?>
        <div class="theme-group" data-group="<?php echo htmlspecialchars($slug, ENT_QUOTES); ?>">
            <div class="theme-group-title"><?php echo htmlspecialchars($groupLabel); ?> <span class="theme-group-count"><?php echo count($names); ?></span></div>
            <div class="theme-group-body">
                <?php foreach ($names as $name):
                    $type = THEME_TOKEN_SCHEMA[$name];
                    $val = $tokenSet[$name] ?? '';
                    $isColor = ($type === 'color');
                    $isFont = ($type === 'font');
                    $pickerVal = '#000000';
                    if ($isColor && preg_match('/^#([0-9a-fA-F]{6})$/', $val)) {
                        $pickerVal = strtolower($val);
                    } elseif ($isColor && preg_match('/^#([0-9a-fA-F]{3})$/', $val)) {
                        $pickerVal = '#' . strtolower($val[1] . $val[1] . $val[2] . $val[2] . $val[3] . $val[3]);
                    }
                ?>
                    <div class="theme-token-row">
                        <label class="theme-token-label" for="tok-<?php echo htmlspecialchars($name, ENT_QUOTES); ?>">
                            <code><?php echo htmlspecialchars($name); ?></code>
                        </label>
                        <?php if ($isFont): ?>
                            <select name="tok[<?php echo htmlspecialchars($name, ENT_QUOTES); ?>]"
                                    id="tok-<?php echo htmlspecialchars($name, ENT_QUOTES); ?>"
                                    class="theme-token-input theme-token-font-select">
                                <option value="" <?php echo $val === '' ? 'selected' : ''; ?>>— default (:root) —</option>
                                <?php
                                $builtinFonts = [
                                    DEFAULT_THEME_TOKENS[$name] => 'Default (Inter / Quicksand)',
                                    'system-ui, -apple-system, sans-serif' => 'System UI',
                                    'Georgia, "Times New Roman", serif' => 'Georgia (serif)',
                                    'Arial, Helvetica, sans-serif' => 'Arial',
                                    '"Courier New", monospace' => 'Monospace',
                                ];
                                foreach ($builtinFonts as $fontVal => $fontLabel):
                                    if ($fontVal === '') continue;
                                ?>
                                <option value="<?php echo htmlspecialchars($fontVal, ENT_QUOTES); ?>" <?php echo $val === $fontVal ? 'selected' : ''; ?>><?php echo htmlspecialchars($fontLabel); ?></option>
                                <?php
                                endforeach;
                                foreach (themeCustomFonts() as $font):
                                    $fam = (string)($font['family'] ?? '');
                                    if ($fam === '') continue;
                                ?>
                                <option value="<?php echo htmlspecialchars($fam, ENT_QUOTES); ?>" <?php echo $val === $fam ? 'selected' : ''; ?>><?php echo htmlspecialchars((string)($font['name'] ?? $fam)); ?> (custom)</option>
                                <?php
                                endforeach;
                                ?>
                            </select>
                        <?php else: ?>
                            <input type="text" name="tok[<?php echo htmlspecialchars($name, ENT_QUOTES); ?>]"
                                   id="tok-<?php echo htmlspecialchars($name, ENT_QUOTES); ?>"
                                   value="<?php echo htmlspecialchars($val, ENT_QUOTES); ?>"
                                   class="theme-token-input<?php echo $isColor ? ' theme-token-color-text' : ''; ?>"
                                   <?php echo $isColor ? 'placeholder="#hex or rgb()"' : 'placeholder="' . htmlspecialchars($name) . '"'; ?>>
                        <?php endif; ?>
                        <?php if ($isColor): ?>
                            <input type="color" value="<?php echo htmlspecialchars($pickerVal, ENT_QUOTES); ?>"
                                   class="theme-token-color-picker"
                                   data-target="tok[<?php echo htmlspecialchars($name, ENT_QUOTES); ?>]"
                                   title="Pick a color">
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach;
}

function renderTokenTabs(string $mode, array $themes, ?string $fromKey): void
{
    if ($mode === 'create'):
        ?>
        <div class="theme-tabs-section">
            <div class="theme-tabs-section-label">Start from</div>
            <a href="theme.php?new=1" class="theme-tab-btn<?php echo $fromKey === null ? ' active' : ''; ?>">Blank</a>
            <?php foreach ($themes as $t): ?>
                <a href="theme.php?new=1&from=<?php echo htmlspecialchars(rawurlencode($t['key']), ENT_QUOTES); ?>"
                   class="theme-tab-btn<?php echo $fromKey === $t['key'] ? ' active' : ''; ?>">
                    <?php echo htmlspecialchars($t['name']); ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php
    endif;

    ?>
    <div class="theme-tabs-section">
        <div class="theme-tabs-section-label">Token groups</div>
        <?php foreach (themeTokenGroups() as $groupLabel => $names):
            $slug = themeGroupSlug($groupLabel);
        ?>
        <button type="button" class="theme-tab-btn" data-tab="<?php echo htmlspecialchars($slug, ENT_QUOTES); ?>">
            <?php echo htmlspecialchars($groupLabel); ?> <span class="theme-tab-count"><?php echo count($names); ?></span>
        </button>
        <?php endforeach; ?>
    </div>
    <?php
}
?>
<?php if ($editorOpen && !$isHtmx): ?>
<h1><?php echo $editorMode === 'create' ? 'Create theme' : 'Edit theme'; ?></h1>
<p class="theme-subtitle"><?php echo $editorMode === 'create'
        ? 'Author a new color theme. Set only the tokens you want to change — unset tokens inherit the built-in <code>:root</code> defaults.'
        : 'Edit the tokens for this theme. Unset tokens inherit the built-in <code>:root</code> defaults.'; ?></p>

<?php if ($flash): ?>
    <div class="success" style="margin: 15px 0; cursor: pointer;" onclick="this.style.display='none'"><?php echo htmlspecialchars($flash); ?></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
            <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="form-container theme-editor-page">
    <?php
    $editorCustomFonts = themeCustomFonts();
    if (!empty($editorCustomFonts)):
    ?>
    <style id="theme-editor-font-faces">
    <?php foreach ($editorCustomFonts as $font):
        $fam = (string)($font['family'] ?? '');
        $file = (string)($font['files']['regular'] ?? '');
        if ($fam === '' || $file === '') continue;
    ?>
    @font-face { font-family: '<?php echo htmlspecialchars($fam, ENT_QUOTES); ?>'; src: url('font_proxy.php?file=<?php echo rawurlencode($fam . '/' . $file); ?>'); }
    <?php endforeach; ?>
    </style>
    <?php endif; ?>
    <?php if ($editorMode === 'create' && $editorFromLabel !== null): ?>
        <p class="theme-editor-hint">Based on <strong><?php echo htmlspecialchars($editorFromLabel); ?></strong> —
            give it a new name, tweak the tokens, then create.</p>
    <?php endif; ?>
    <form action="theme.php" method="POST" class="theme-editor-form" id="theme-editor-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="<?php echo $editorMode === 'create' ? 'create' : 'update'; ?>">
        <?php if ($editorMode === 'update'): ?>
            <input type="hidden" name="theme_key" value="<?php echo htmlspecialchars($editorKey ?? '', ENT_QUOTES); ?>">
        <?php endif; ?>

        <div class="theme-editor-grid">
            <div class="theme-editor-preview">
                <div class="theme-preview-label">Live preview</div>
                <?php
                $previewTokens = array_merge(DEFAULT_THEME_TOKENS, $editorTokenSet);
                $previewVars = themeVarsString($previewTokens);
                $defaultBaseline = json_encode(DEFAULT_THEME_TOKENS, JSON_UNESCAPED_SLASHES);
                ?>
                <?php renderThemeMockup($previewVars, $editorName !== '' ? $editorName : 'Preview', 'large', 'theme-preview-wrap', htmlspecialchars($defaultBaseline, ENT_QUOTES)); ?>
            </div>
            <div class="theme-editor-content">
                <div class="form-row theme-name-row">
                    <label for="theme-name">Theme name:</label>
                    <input type="text" id="theme-name" name="name" value="<?php echo htmlspecialchars($editorName, ENT_QUOTES); ?>"
                           required maxlength="60" class="theme-name-input" placeholder="e.g. Forest, Midnight, Sandstone">
                </div>
                <div class="theme-editor-toolbar">
                    <button type="button" class="button button-sm" onclick="generateShades()">Generate shades from primary</button>
                    <span class="theme-editor-hint">Set only the tokens you want to change; unset tokens inherit the <code>:root</code> defaults.</span>
                </div>
                <?php renderTokenEditor($editorTokenSet, $editorMode, $themes, $editorFromKey); ?>
            </div>
            <div class="theme-editor-tabs" id="theme-editor-tabs">
                <?php renderTokenTabs($editorMode, $themes, $editorFromKey); ?>
            </div>
        </div>

        <div class="button-group">
            <button type="submit" class="button default-button">
                <?php echo $editorMode === 'create' ? 'Create theme' : 'Save changes'; ?>
            </button>
            <a href="theme.php" class="button">Cancel</a>
        </div>
    </form>
</div>
<?php elseif (!$editorOpen): ?>
<?php if (!$isHtmx): ?>
<?php if ($flash): ?>
    <div class="success" style="margin: 15px 0; cursor: pointer;" onclick="this.style.display='none'"><?php echo htmlspecialchars($flash); ?></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
            <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="theme-page">
    <div class="theme-list-header">
        <h2>Themes</h2>
        <a href="theme.php?new=1" class="button">+ New theme</a>
    </div>

    <?php
?>
<?php endif; ?>
    <div id="theme-table-fragment" hx-get="theme.php" hx-trigger="refresh" hx-target="this" hx-swap="innerHTML" hx-select="#theme-table-fragment">
    <div class="table-scroll">
    <table class="theme-table">
        <thead>
            <tr>
                <th>Preview</th>
                <th class="theme-th-name">Theme</th>
                <th class="theme-th-status">Status</th>
                <th class="theme-th-actions">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($themes as $t):
                $key = $t['key'];
                $name = $t['name'];
                $isActive = ($activeTheme === $key);
                $isDefault = ($key === DEFAULT_THEME_KEY);
                $isProtected = ((int)$t['is_protected'] === 1) || $isDefault;
            ?>
                <tr<?php echo $isActive ? ' class="highlighted-row theme-active-row"' : ''; ?>>
                    <td class="theme-td-preview" data-label="Preview">
                        <?php renderThemeMockup(themeInlineVars($pdo, $key), $name, 'card'); ?>
                    </td>
                    <td class="theme-td-name" data-label="Theme">
                        <strong><?php echo htmlspecialchars($name); ?></strong>
                        <?php if ($isDefault): ?>
                            <span class="badge" style="margin-left:6px;">built-in</span>
                        <?php elseif ($isProtected): ?>
                            <span class="badge" style="margin-left:6px;">protected</span>
                        <?php endif; ?>
                        <br><span class="theme-key">key: <code><?php echo htmlspecialchars($key); ?></code></span>
                    </td>
                    <td class="theme-td-status" data-label="Status">
                        <?php if ($isActive): ?>
                            <span class="badge">Active default</span>
                        <?php else: ?>
                            <span class="theme-muted">&mdash;</span>
                        <?php endif; ?>
                    </td>
                    <td class="theme-actions" data-label="Actions">
                        <?php if ($isActive): ?>
                            <span class="theme-muted">Current default</span>
                        <?php else: ?>
                            <form action="theme.php" method="POST" class="theme-inline-form">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="set_default">
                                <input type="hidden" name="theme_key" value="<?php echo htmlspecialchars($key, ENT_QUOTES); ?>">
                                <button type="submit" class="button default-button">Set as Default</button>
                            </form>
                        <?php endif; ?>
                        <?php if (!$isDefault): ?>
                            <a href="theme.php?edit=<?php echo htmlspecialchars(rawurlencode($key), ENT_QUOTES); ?>"
                               class="button edit-button">Edit</a>
                            <a href="theme.php?new=1&from=<?php echo htmlspecialchars(rawurlencode($key), ENT_QUOTES); ?>"
                               class="button" title="Create a new theme starting from this one's colors">Duplicate</a>
                            <?php if (!$isActive):?>
                                <form action="theme.php" method="POST" class="theme-inline-form"
                                      onsubmit="return confirm('Delete the theme &quot;<?php echo htmlspecialchars(addslashes($name), ENT_QUOTES); ?>&quot;? Users on it will revert to the default.');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="theme_key" value="<?php echo htmlspecialchars($key, ENT_QUOTES); ?>">
                                    <button type="submit" class="button delete-button">Delete</button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    </div>
<?php if (!$isHtmx): ?>
</div>
<?php endif; ?>
<?php endif; ?>
<?php if (!$isHtmx): ?>
<style>
.theme-subtitle { color: var(--color-muted); max-width: 900px; margin: 0 0 20px; line-height: 1.5; }
 .theme-page { padding: 20px; max-width: none; }
 .theme-editor-page { padding: 20px; max-width: 1400px; }

 .theme-list-header { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 24px 0 12px; }
 .theme-list-header h2 { margin: 0; }

 .theme-table { margin-top: 0; width: 100%; table-layout: fixed; }
 .theme-table th { background: var(--color-primary); color: var(--color-surface); cursor: default; }
 .theme-table td { vertical-align: top; }
 .theme-th-name { width: 180px; }
 .theme-th-status { width: 120px; }
 .theme-th-actions { width: 150px; }
 .theme-td-name { width: 180px; }
 .theme-td-status { width: 120px; }
 .theme-actions { width: 150px; }
 .theme-key { color: var(--color-muted); font-size: 0.85em; }
 .theme-muted { color: var(--color-muted); }
 .theme-actions { display: flex; flex-direction: column; align-items: stretch; gap: 6px; }
 .theme-inline-form { display: block; margin: 0; }
 .theme-actions .button { margin: 0; width: 100%; }
.theme-active-row td { background-color: var(--color-success-bg); }
.theme-active-row td:first-child { border-left: 3px solid var(--color-success); }

.theme-mockup { border: 1px solid var(--color-border); border-radius: 6px; overflow: hidden; background: var(--color-bg); color: var(--color-text); font-size: 11px; line-height: 1.4; box-shadow: var(--shadow-sm); }
.theme-mockup-lg { font-size: 12px; }
.tm-nav { display: flex; align-items: center; gap: 8px; background: var(--color-footer-bg); color: var(--color-footer-text); padding: 6px 10px; }
.tm-navlink { opacity: 0.85; white-space: nowrap; }
.tm-body { padding: 10px; }
.tm-heading { font-family: var(--font-family-display); font-weight: 700; font-size: 13px; margin-bottom: 6px; color: var(--color-text); }
.tm-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; background: var(--color-surface); }
.tm-table td { border: 1px solid var(--color-table-border); padding: 3px 6px; font-size: 10px; }
.tm-th td { background: var(--color-primary); color: var(--color-surface); font-weight: 700; }
.tm-alt td { background: var(--color-row-hover); }
.tm-buttons { display: flex; gap: 5px; margin-bottom: 8px; }
.tm-btn { padding: 3px 8px; border-radius: 3px; font-size: 10px; font-weight: 600; color: var(--color-surface); }
.tm-btn-primary { background: var(--color-primary); }
.tm-btn-success { background: var(--color-success); }
.tm-btn-danger { background: var(--color-danger); }
.tm-field { border: 1px solid var(--color-border); border-radius: 3px; padding: 4px 6px; background: var(--color-surface); }
.tm-field-label { display: block; font-size: 9px; color: var(--color-muted); font-weight: 700; }
.tm-field-input { display: block; font-size: 10px; color: var(--color-text); }
.tm-footer { background: var(--color-footer-bg); color: var(--color-footer-text); padding: 5px 10px; font-size: 10px; text-align: center; }
.tm-accounts { display: flex; flex-wrap: wrap; gap: 4px 8px; margin-bottom: 8px; }
.tm-acct { display: inline-flex; align-items: center; gap: 4px; font-size: 9px; color: var(--color-text); }
.tm-dot { display: inline-block; width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
.tm-status { display: flex; flex-wrap: wrap; gap: 5px; margin-bottom: 8px; }
.tm-status-badge { padding: 2px 7px; border-radius: 9px; font-size: 9px; font-weight: 700; color: #fff; }
.tm-alert { background: var(--color-alert-bg); color: var(--color-alert-text); border-left: 3px solid var(--color-warning); border-radius: 3px; padding: 4px 6px; font-size: 9px; margin-bottom: 8px; }
.tm-chips { display: flex; flex-wrap: wrap; gap: 5px; }
.tm-chip { background: var(--color-filter-chip); color: var(--color-text); border-radius: 10px; padding: 2px 8px; font-size: 9px; font-weight: 600; }

.theme-editor-hint { color: var(--color-muted); font-size: 0.9em; }
.theme-name-row { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
.theme-name-row label { font-weight: bold; white-space: nowrap; }
.theme-name-input { flex: 1; max-width: 360px; padding: 8px 10px; border: 1px solid var(--color-border); border-radius: var(--radius-sm); background: var(--color-surface); color: var(--color-text); }
.theme-editor-toolbar { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; padding: 10px 12px; background: var(--color-form-tint); border: 1px solid var(--color-border); border-radius: var(--radius-sm); }

.theme-editor-tabs { display: flex; flex-direction: column; gap: 14px; position: sticky; top: 20px; max-height: calc(100vh - 40px); overflow-y: auto; padding-right: 4px; }
.theme-tabs-section { display: flex; flex-direction: column; gap: 4px; }
.theme-tabs-section-label { font-weight: bold; font-size: 0.78em; text-transform: uppercase; letter-spacing: 0.06em; color: var(--color-muted); margin-bottom: 4px; }
.theme-tab-btn { display: block; width: 100%; text-align: left; padding: 7px 12px; border: 1px solid var(--color-border); border-radius: var(--radius-sm); font-size: 0.88em; font-weight: 600; color: var(--color-text); text-decoration: none; background: var(--color-surface); cursor: pointer; font-family: inherit; }
.theme-tab-btn:hover { border-color: var(--color-primary); color: var(--color-primary); }
.theme-tab-btn.active { background: var(--color-primary); color: var(--color-surface); border-color: var(--color-primary); }
.theme-tab-count { display: inline-block; margin-left: 6px; padding: 0 7px; background: var(--color-filter-chip); border-radius: 10px; font-size: 0.75em; color: var(--color-muted); font-weight: normal; }
.theme-tab-btn.active .theme-tab-count { background: rgba(255,255,255,0.25); color: var(--color-surface); }

.theme-group { border: 1px solid var(--color-border); border-radius: var(--radius-sm); margin-bottom: 10px; background: var(--color-surface); display: none; }
.theme-group.active { display: block; }
.theme-group-title { padding: 10px 14px; font-weight: bold; color: var(--color-text); border-bottom: 1px solid var(--color-border); }
.theme-group-count { display: inline-block; margin-left: 6px; padding: 1px 8px; background: var(--color-filter-chip); border-radius: 10px; font-size: 0.75em; color: var(--color-muted); font-weight: normal; }
.theme-group-body { padding: 12px 14px; }

.theme-token-row { display: flex; align-items: center; gap: 10px; margin-bottom: 8px; flex-wrap: wrap; }
.theme-token-label { width: 220px; flex-shrink: 0; }
.theme-token-label code { font-size: 0.85em; color: var(--color-muted); }
.theme-token-input { flex: 1; min-width: 160px; max-width: 320px; padding: 6px 8px; border: 1px solid var(--color-border); border-radius: var(--radius-sm); font-family: monospace; font-size: 0.9em; background: var(--color-surface); color: var(--color-text); }
.theme-token-font-select { font-family: inherit; }
.theme-token-color-text { max-width: 200px; }
.theme-token-color-picker { width: 42px; height: 34px; padding: 2px; border: 1px solid var(--color-border); border-radius: var(--radius-sm); cursor: pointer; background: var(--color-surface); }

.theme-editor-grid { display: grid; grid-template-columns: 340px 1fr 220px; gap: 24px; align-items: start; }
.theme-editor-preview { position: sticky; top: 20px; }
.theme-preview-label { font-weight: bold; margin-bottom: 8px; color: var(--color-muted); text-transform: uppercase; font-size: 0.78em; letter-spacing: 0.06em; }

@media (max-width: 1100px) {
    .theme-editor-grid { grid-template-columns: 1fr; }
    .theme-editor-preview { position: static; order: -1; }
    .theme-editor-tabs { position: static; max-height: none; overflow-y: visible; flex-direction: row; flex-wrap: wrap; gap: 10px; padding-right: 0; order: 2; }
    .theme-tabs-section { flex-direction: row; flex-wrap: wrap; gap: 6px; }
    .theme-tabs-section-label { width: 100%; margin-bottom: 0; }
    .theme-tab-btn { width: auto; text-align: center; }
}
@media (max-width: 640px) {
    .theme-page, .theme-editor-page { padding: 12px; }
    .theme-list-header { flex-direction: column; align-items: flex-start; gap: 10px; }
    .theme-table thead { display: none; }
    .theme-table, .theme-table tbody, .theme-table tr, .theme-table td { display: block; width: 100%; }
    .theme-table tr { border: 1px solid var(--color-border); border-radius: 8px; margin-bottom: 14px; padding: 12px; background: var(--color-surface); box-shadow: var(--shadow-sm); }
    .theme-table td { border: none; padding: 6px 0; }
    .theme-table td::before { content: attr(data-label); display: block; font-weight: bold; font-size: 0.78em; color: var(--color-muted); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 6px; }
    .theme-td-preview { width: 100%; min-width: 0; }
    .theme-active-row td:first-child { border-left: none; }
    .theme-token-label { width: 100%; }
    .theme-token-input { max-width: 100%; }
}
</style>

<script>
(function () {
    var form = document.getElementById('theme-editor-form');
    if (!form) return;
    var wrap = document.getElementById('theme-preview-wrap');
    var defaults = {};
    if (wrap && wrap.dataset.default) {
        try { defaults = JSON.parse(wrap.dataset.default); } catch (e) { defaults = {}; }
    }

    var ALL_TOKENS = ['--color-bg','--color-text','--color-surface','--color-border','--color-table-border','--color-muted',
        '--color-primary','--color-primary-hover','--color-primary-dark','--color-primary-darker','--color-footer-bg','--color-footer-text',
        '--color-success','--color-success-hover','--color-success-bg','--color-success-text','--color-danger','--color-danger-hover','--color-alert-bg','--color-alert-text','--color-warning',
        '--color-accent','--color-error','--color-status-closed','--color-status-open','--color-info','--color-grey',
        '--color-row-hover','--color-th-tint','--color-form-tint','--color-filter-chip',
        '--color-account-asset','--color-account-liability','--color-account-equity','--color-account-revenue','--color-account-expense','--color-account-default',
        '--font-family-base','--shadow-sm','--shadow-md','--shadow-modal'];

    form.querySelectorAll('.theme-token-color-picker').forEach(function (picker) {
        picker.addEventListener('input', function () {
            var text = form.querySelector('input[name="' + cssEscape(picker.dataset.target) + '"]');
            if (text) text.value = picker.value;
            updatePreview();
        });
    });

    form.querySelectorAll('.theme-token-input').forEach(function (input) {
        input.addEventListener('input', updatePreview);
    });

    function cssEscape(s) {
        return String(s).replace(/["\\\]]/g, '\\$&');
    }

    function updatePreview() {
        if (!wrap) return;
        var label = form.querySelector('input[name="name"]');
        var labelEl = wrap.querySelector('.tm-heading');
        if (label && labelEl) labelEl.textContent = label.value || 'Preview';
        ALL_TOKENS.forEach(function (tok) {
            var input = form.querySelector('input[name="tok[' + tok + ']"]');
            var val = input ? input.value.trim() : '';
            if (val !== '') {
                wrap.style.setProperty(tok, val);
            } else if (defaults[tok] !== undefined) {
                wrap.style.setProperty(tok, defaults[tok]);
            } else {
                wrap.style.removeProperty(tok);
            }
        });
    }

    window.generateShades = function () {
        var primaryInput = form.querySelector('input[name="tok[--color-primary]"]');
        if (!primaryInput) return;
        var hex = primaryInput.value.trim();
        if (/^#([0-9a-fA-F]{3})$/.test(hex)) {
            hex = '#' + hex[1] + hex[1] + hex[2] + hex[2] + hex[3] + hex[3];
        }
        if (!/^#([0-9a-fA-F]{6})$/.test(hex)) {
            alert('Set a #hex primary color first (e.g. #0F5C46).');
            return;
        }
        var r = parseInt(hex.substr(1, 2), 16), g = parseInt(hex.substr(3, 2), 16), b = parseInt(hex.substr(5, 2), 16);
        function shade(factor) {
            function cl(v) { return Math.max(0, Math.min(255, Math.round(v))); }
            var nr = cl(r * factor), ng = cl(g * factor), nb = cl(b * factor);
            return '#' + [nr, ng, nb].map(function (v) { return v.toString(16).padStart(2, '0'); }).join('');
        }
        function setTok(name, val) {
            var inp = form.querySelector('input[name="tok[' + name + ']"]');
            if (inp) {
                inp.value = val;
                var picker = form.querySelector('input[type="color"][data-target="tok[' + name + ']"]');
                if (picker) picker.value = val;
            }
        }
        setTok('--color-primary-hover', shade(0.8));
        setTok('--color-primary-dark', shade(0.7));
        setTok('--color-primary-darker', shade(0.55));
        setTok('--color-footer-bg', shade(0.85));
        var lum = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
        setTok('--color-footer-text', lum > 0.5 ? '#1C2321' : '#FAF7F0');
        updatePreview();
    };

    var tabButtons = form.querySelectorAll('.theme-tab-btn[data-tab]');
    var groupPanels = form.querySelectorAll('.theme-group[data-group]');
    function activateTab(slug) {
        groupPanels.forEach(function (panel) {
            panel.classList.toggle('active', panel.dataset.group === slug);
        });
        tabButtons.forEach(function (btn) {
            btn.classList.toggle('active', btn.dataset.tab === slug);
        });
    }
    tabButtons.forEach(function (btn) {
        btn.addEventListener('click', function () { activateTab(btn.dataset.tab); });
    });
    if (groupPanels.length > 0) { activateTab(groupPanels[0].dataset.group); }

    updatePreview();
})();
</script>

<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>
<?php endif; ?>