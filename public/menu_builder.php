<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'users.php');
require_once('components/form_component.php');

$isHtmx = is_htmx_request();

$errors = [];
$success = '';

$canEdit = checkRole(['header_menu_edit']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    csrf_require('menu_builder.php');
    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : null;

        if ($id) {
            $stmt = $pdo->prepare("SELECT is_system FROM menu_items WHERE id = ?");
            $stmt->execute([$id]);
            $menuItem = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($menuItem && !$menuItem['is_system']) {
                $stmt = $pdo->prepare("DELETE FROM menu_items WHERE id = ?");
                $result = $stmt->execute([$id]);

                if ($result) {
                    $_SESSION['success_message'] = 'Menu item deleted successfully.';
                    header('Location: menu_builder.php');
                    exit;
                }
                $errors[] = 'Failed to delete menu item.';
            } else {
                $errors[] = 'Cannot delete a system menu item.';
            }
        } else {
            $errors[] = 'Invalid menu item ID.';
        }
    }
}

if (!$canEdit) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars($_SESSION['error_message'] ?? 'Access denied.') . '</p></div>';
        unset($_SESSION['error_message']);
        exit;
    }
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to edit the menu.';
    unset($_SESSION['error_message']);
    require_once('components/header.php');
    ?>
    <h1>Menu Builder</h1>
    <?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
        <p><?php echo htmlspecialchars($error ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php require_once('components/footer.php'); ?>
    <?php
    exit;
}

if (!$isHtmx) {
    require_once('components/header.php');
}

$stmt = $pdo->prepare("SELECT * FROM menu_items ORDER BY parent_id ASC, order_num ASC");
$stmt->execute();
$menuItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

$roles = getAllRoles($pdo);

function buildMenuTree($menuItems, $parentId = null) {
    $branch = [];
    foreach ($menuItems as $item) {
        if ($item['parent_id'] == $parentId) {
            $children = buildMenuTree($menuItems, $item['id']);
            if ($children) {
                $item['children'] = $children;
            }
            $branch[] = $item;
        }
    }
    return $branch;
}

$menuTree = buildMenuTree($menuItems);
?>
<?php if (!$isHtmx): ?>
<h1>Menu Builder</h1>
<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?>
    <p><?php echo htmlspecialchars($error ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ($success): ?>
<div class="success">
    <p><?php echo htmlspecialchars($success ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
</div>
<?php endif; ?>

<div class="button-container">
    <button type="button" class="button" onclick="openModal()" hx-get="add_menu_builder.php" hx-target="#modal-host" hx-swap="innerHTML">Add New Menu Item</button>
</div>

<h2>Menu Items</h2>

<div id="app-modal" class="app-modal">
    <div class="app-modal-content">
        <button type="button" class="app-modal-close" aria-label="Close">&times;</button>
        <div id="modal-host"></div>
    </div>
</div>
<?php endif; ?>

<div id="menu-items-table-fragment" hx-get="menu_builder.php" hx-trigger="refresh" hx-target="this" hx-swap="innerHTML" hx-select="#menu-items-table-fragment">
<div class="table-scroll">
<table>
    <thead>
        <tr>
            <th>Name</th>
            <th>Type</th>
            <th>URL</th>
            <th>Parent</th>
            <th>Order</th>
            <th>Visible</th>
            <th>Required Role</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        <?php
        function renderMenuTable($menuTree, $parentName = '', $level = 0) {
            $coreNames = ['Dashboard','Accounting','VAT','Reports','Administrator','Help','Profile'];
            foreach ($menuTree as $item) {
                $indent = str_repeat('&nbsp;&nbsp;&nbsp;', $level);
                $parentNameDisplay = $parentName ?: 'None';
                $isVisible = $item['is_visible'] ? 'Yes' : 'No';
                $requiredRole = htmlspecialchars($item['required_role'] ?? '', ENT_QUOTES, 'UTF-8');
                $isDropdown = !empty($item['is_dropdown']);
                $hasUrl = !empty($item['url']);
                $type = $isDropdown ? 'Dropdown' : ($hasUrl ? 'Link' : 'Group');
                $nameClass = ($level === 0) ? ' class="menu-top-level"' : '';
                $isGroup = $isDropdown || !empty($item['children']);
                $isModuleRow = ($level === 0) && $isGroup && !in_array($item['name'], $coreNames, true);
                $nameHtml = $indent . htmlspecialchars($item['name'] ?? '', ENT_QUOTES, 'UTF-8');
                if ($isModuleRow) {
                    $nameHtml .= ' <span class="module-badge" title="Shown under the &quot;Module&quot; dropdown in the nav (render-only grouping)">&rarr; Module</span>';
                }
                ?>
                <tr>
                    <td<?php echo $nameClass; ?>><?php echo $nameHtml; ?></td>
                    <td><?php echo $type; ?></td>
                    <td><?php echo htmlspecialchars($item['url'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($parentNameDisplay, ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($item['order_num'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><?php echo $isVisible; ?></td>
                    <td><?php echo $requiredRole; ?></td>
                    <td>
                        <a href="edit_menu_builder.php?edit_id=<?php echo htmlspecialchars($item['id'], ENT_QUOTES, 'UTF-8'); ?>" class="button edit-button">Edit</a>
                        <?php if (!$item['is_system']): ?>
                        <form action="menu_builder.php" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this menu item?');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?php echo htmlspecialchars($item['id'], ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="submit" class="button delete-button">Delete</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php
                if (!empty($item['children'])) {
                    renderMenuTable($item['children'], $item['name'], $level + 1);
                }
            }
        }

        renderMenuTable($menuTree);
        ?>
    </tbody>
</table>
</div>
</div>

<?php if (!$isHtmx): ?>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<link rel="stylesheet" href="css/modal.css?v=<?php echo filemtime(__DIR__ . '/css/modal.css'); ?>">
<script src="js/modal.js?v=<?php echo filemtime(__DIR__ . '/js/modal.js'); ?>" defer></script>
<script src="js/menu_form.js" defer></script>
<?php require_once('components/footer.php'); ?>
<?php endif;