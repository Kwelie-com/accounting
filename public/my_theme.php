<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'theming.php');

$userId = (int)($_SESSION['user_id'] ?? 0);

if (!getUsersCanChangeTheme($pdo)) {
    $_SESSION['flash_message'] = 'Per-user theme choice is currently disabled by the administrator.';
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('my_theme.php');
    $action = $_POST['action'] ?? '';
    if ($action === 'set') {
        $key = trim($_POST['theme_key'] ?? '');
        if (setUserTheme($pdo, $userId, $key)) {
            $_SESSION['flash_message'] = 'Your theme is now "' . htmlspecialchars(themeLabel($pdo, $key)) . '".';
            header('Location: my_theme.php');
            exit;
        }
        $_SESSION['flash_message'] = 'That theme could not be selected (it may have been removed).';
        header('Location: my_theme.php');
        exit;
    }
    if ($action === 'clear') {
        clearUserTheme($pdo, $userId);
        $_SESSION['flash_message'] = 'Your theme choice was cleared. You now see the default theme.';
        header('Location: my_theme.php');
        exit;
    }
}

require_once('components/header.php');
$flash = $_SESSION['flash_message'] ?? null;
unset($_SESSION['flash_message']);

$globalDefault = getActiveTheme($pdo);
$myTheme = getUserTheme($pdo, $userId);
$effective = getEffectiveTheme($pdo, $userId);
$themes = listThemes($pdo);
?>
<style>
.theme-table { margin-top: 0; }
.theme-table th { background: var(--color-primary); color: var(--color-surface); cursor: default; }
.theme-table td { vertical-align: top; }
.theme-td-preview { width: 250px; min-width: 220px; }
.theme-muted { color: var(--color-muted); }
.theme-actions { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.theme-actions .button { margin: 0; }
.theme-inline-form { display: inline; margin: 0; }
.theme-active-row td { background-color: var(--color-success-bg); }
.theme-active-row td:first-child { border-left: 3px solid var(--color-success); }

.theme-mockup { border: 1px solid var(--color-border); border-radius: 6px; overflow: hidden; background: var(--color-bg); color: var(--color-text); font-size: 11px; line-height: 1.4; box-shadow: var(--shadow-sm); }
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

@media (max-width: 640px) {
    .theme-table thead { display: none; }
    .theme-table, .theme-table tbody, .theme-table tr, .theme-table td { display: block; width: 100%; }
    .theme-table tr { border: 1px solid var(--color-border); border-radius: 8px; margin-bottom: 14px; padding: 12px; background: var(--color-surface); box-shadow: var(--shadow-sm); }
    .theme-table td { border: none; padding: 6px 0; }
    .theme-table td::before { content: attr(data-label); display: block; font-weight: bold; font-size: 0.78em; color: var(--color-muted); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 6px; }
    .theme-td-preview { width: 100%; min-width: 0; }
}
</style>
<h1>My Theme</h1>

<?php if ($flash): ?>
    <div class="success" style="margin: 15px; cursor: pointer;" onclick="this.style.display='none'"><?php echo htmlspecialchars($flash); ?></div>
<?php endif; ?>

<div class="form-container">
    <p>Choose a color theme for <strong>your</strong> view of the application. Your choice overrides the
        system default for you only — other users are unaffected. Pick the default to clear your
        override.</p>
    <p style="color: var(--color-muted); font-size: 0.9em;">
        System default: <strong><?php echo htmlspecialchars(themeLabel($pdo, $globalDefault)); ?></strong>
        <?php if ($myTheme !== null && $myTheme !== $globalDefault): ?>
            &middot; Your current choice: <strong><?php echo htmlspecialchars(themeLabel($pdo, $myTheme)); ?></strong>
        <?php else: ?>
            &middot; You are using the default.
        <?php endif; ?>
    </p>

    <div class="table-scroll">
    <table class="theme-table">
        <thead>
            <tr>
                <th>Preview</th>
                <th>Theme</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($themes as $t):
                $key = $t['key'];
                $name = $t['name'];
                $isMine = ($myTheme === $key);
                $isEffective = ($effective === $key);
            ?>
                <tr<?php echo $isEffective ? ' class="highlighted-row theme-active-row"' : ''; ?>>
                    <td class="theme-td-preview" data-label="Preview">
                        <?php renderThemeMockup(themeInlineVars($pdo, $key), $name, 'card'); ?>
                    </td>
                    <td class="theme-td-name" data-label="Theme">
                        <strong><?php echo htmlspecialchars($name); ?></strong>
                        <?php if ($key === DEFAULT_THEME_KEY): ?>
                            <span class="badge" style="margin-left:6px;">default</span>
                        <?php endif; ?>
                    </td>
                    <td class="theme-td-status" data-label="Status">
                        <?php if ($isEffective): ?>
                            <span class="badge">In use</span>
                        <?php else: ?>
                            <span class="theme-muted">&mdash;</span>
                        <?php endif; ?>
                    </td>
                    <td class="theme-actions" data-label="Action">
                        <?php if ($isMine): ?>
                            <?php if ($key !== DEFAULT_THEME_KEY): ?>
                                <form action="my_theme.php" method="POST" class="theme-inline-form">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="clear">
                                    <button type="submit" class="button">Clear my choice</button>
                                </form>
                            <?php else: ?>
                                <span class="theme-muted" style="font-size: 0.85em;">This is your choice</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <form action="my_theme.php" method="POST" class="theme-inline-form">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="set">
                                <input type="hidden" name="theme_key" value="<?php echo htmlspecialchars($key, ENT_QUOTES); ?>">
                                <button type="submit" class="button default-button">Use this theme</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php if ($myTheme !== null && $myTheme !== DEFAULT_THEME_KEY): ?>
        <form action="my_theme.php" method="POST" style="margin-top: 15px;">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="set">
            <input type="hidden" name="theme_key" value="<?php echo htmlspecialchars(DEFAULT_THEME_KEY, ENT_QUOTES); ?>">
            <button type="submit" class="button">Use the default theme</button>
        </form>
    <?php endif; ?>

    <div class="button-group">
        <a href="index.php" class="button">Back to Dashboard</a>
    </div>
</div>
<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>