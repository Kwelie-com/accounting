<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'account_categories.php');

$userId = (int)($_SESSION['user_id'] ?? 0);

if (!getUsersCanCustomizeCategories($pdo)) {
    echo '<div class="alert"><p>Per-user account categories are disabled.</p></div>';
    exit;
}

$effective = getEffectiveCategories($pdo, $userId);
?>
<table class="settings-table">
    <thead>
        <tr><th>Label</th><th>Slug</th><th>Rules (OR-combined)</th><th>Order</th><th>Actions</th></tr>
    </thead>
    <tbody>
        <tr>
            <td data-label="Label">All <span class="muted">(built-in)</span></td>
            <td data-label="Slug">all</td>
            <td data-label="Rules">No filter — every account</td>
            <td data-label="Order">—</td>
            <td data-label="Actions"><span class="muted">Locked</span></td>
        </tr>
        <?php foreach ($effective as $c): ?>
        <tr>
            <td data-label="Label"><?php echo htmlspecialchars((string)$c['label']); ?></td>
            <td data-label="Slug"><?php echo htmlspecialchars((string)$c['slug']); ?></td>
            <td data-label="Rules"><?php echo categories_rules_summary($c['rules']); ?></td>
            <td data-label="Order"><?php echo (int)$c['sort_order']; ?></td>
            <td data-label="Actions" class="action-group">
                <a class="button button-sm" href="my_category_form.php?edit=<?php echo urlencode((string)$c['slug']); ?>"
                   onclick="event.preventDefault(); openEditMyCategoryModal('<?php echo htmlspecialchars((string)$c['slug'], ENT_QUOTES); ?>');">Edit</a>
                <form method="post">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="slug" value="<?php echo htmlspecialchars((string)$c['slug'], ENT_QUOTES); ?>">
                    <button type="submit" class="button delete-button button-sm" onclick="return confirm('Delete this category?');">Delete</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>