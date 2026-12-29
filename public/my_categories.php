<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'account_categories.php');

$userId = (int)($_SESSION['user_id'] ?? 0);

if (!getUsersCanCustomizeCategories($pdo)) {
    $_SESSION['flash_message'] = 'Per-user account categories are currently disabled by the administrator.';
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('my_categories.php');
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        copyDefaultCategoriesToUser($pdo, $userId);
        $slug = trim((string)($_POST['slug'] ?? ''));
        if ($slug !== '' && deleteAccountCategory($pdo, $userId, $slug)) {
            $_SESSION['flash_message'] = 'Category deleted.';
        } else {
            $_SESSION['flash_message'] = 'That category could not be deleted.';
        }
        header('Location: my_categories.php');
        exit;
    }

    if ($action === 'reset') {
        if (resetUserCategoriesToDefaults($pdo, $userId)) {
            $_SESSION['flash_message'] = 'Your categories were reset to the defaults.';
        } else {
            $_SESSION['flash_message'] = 'Your categories could not be reset.';
        }
        header('Location: my_categories.php');
        exit;
    }
}

require_once('components/header.php');
$flash = $_SESSION['flash_message'] ?? null;
unset($_SESSION['flash_message']);

$hasOverride = false;
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM account_categories WHERE user_id = ?");
    $stmt->execute([$userId]);
    $hasOverride = ((int)$stmt->fetchColumn()) > 0;
} catch (Throwable $e) {
    $hasOverride = false;
}
?>
<style>
.my-cat-page .table-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 12px 0; }
.my-cat-page .settings-table {
    width: 100%; border-collapse: collapse; margin: 0; font-size: 13px; background: var(--color-surface);
}
.my-cat-page .settings-table th {
    background: var(--color-primary); color: var(--color-surface); text-align: left;
    padding: 10px 12px; font-size: 12px; font-weight: bold; white-space: nowrap; cursor: default;
}
.my-cat-page .settings-table td { padding: 10px 12px; border-bottom: 1px solid var(--color-table-border); vertical-align: middle; }
.my-cat-page .settings-table tbody tr:nth-child(even) { background: var(--color-form-tint); }
.my-cat-page .settings-table tbody tr:hover { background: var(--color-row-hover); }
.my-cat-page .settings-table tbody tr:last-child td { border-bottom: none; }
.my-cat-page .empty-row td { text-align: center; color: var(--color-muted); padding: 26px 16px; font-style: italic; }
.my-cat-page .muted { color: var(--color-muted); }
.my-cat-page .action-group { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
.my-cat-page .action-group form { margin: 0; display: inline; }
.my-cat-page .action-group .button { margin: 0; padding: 5px 11px; font-size: 12px; }
.my-cat-page .page-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin: 8px 0 4px; }
.my-cat-page .page-head h1 { font-size: 22px; margin: 0; }
.my-cat-page .desc { color: var(--color-muted); font-size: 0.9em; margin: 6px 0 0; line-height: 1.5; }
</style>
<div class="my-cat-page">
    <div class="page-head">
        <h1>My Account Categories</h1>
        <button type="button" class="button" onclick="openModal()" hx-get="my_category_form.php" hx-target="#modal-host" hx-swap="innerHTML">+ Add category</button>
    </div>

    <?php if ($flash): ?>
        <div class="success" style="margin: 12px 0; cursor: pointer;" onclick="this.style.display='none'"><?php echo htmlspecialchars($flash); ?></div>
    <?php endif; ?>

    <p class="desc">These quick-filter categories power the Smart Account Picker (and the Transactions filter)
        for <strong>your</strong> view of the application.
        <?php if ($hasOverride): ?>
            You are using <strong>your own</strong> categories (they override the system defaults for you only).
        <?php else: ?>
            You are using the <strong>system default</strong> categories. Add or edit a category to create your own set.
        <?php endif; ?>
    </p>

    <div class="table-scroll">
        <div id="my-categories-table-fragment" hx-get="my_categories_table.php" hx-trigger="refresh">
            <?php include 'my_categories_table.php'; ?>
        </div>
    </div>

    <?php if ($hasOverride): ?>
    <div class="button-group" style="margin-top:14px;">
        <form method="post" style="display:inline;margin:0;">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="reset">
            <button type="submit" class="button" onclick="return confirm('Reset your categories to the system defaults? Your custom set will be removed.');">Reset to defaults</button>
        </form>
    </div>
    <?php endif; ?>

    <div class="button-group" style="margin-top:20px;">
        <a href="index.php" class="button">Back to Dashboard</a>
    </div>
</div>

<div id="app-modal" class="app-modal">
    <div class="app-modal-content">
        <button type="button" class="app-modal-close" aria-label="Close">&times;</button>
        <div id="modal-host"></div>
    </div>
</div>
<link rel="stylesheet" href="css/modal.css?v=<?php echo filemtime(__DIR__ . '/css/modal.css'); ?>">
<script defer src="js/modal.js?v=<?php echo filemtime(__DIR__ . '/js/modal.js'); ?>"></script>
<script>
function openEditMyCategoryModal(slug) {
    if (typeof openModal === 'function') { openModal(); }
    if (window.htmx && window.htmx.ajax) {
        window.htmx.ajax('GET', 'my_category_form.php?edit=' + encodeURIComponent(slug), { target: '#modal-host', swap: 'innerHTML' });
    }
}
</script>
<?php require_once('components/footer.php'); ?>