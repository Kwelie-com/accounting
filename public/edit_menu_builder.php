<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'users.php');
require_once('components/form_component.php');

$errors = [];
$success = '';
$canEdit = hasRole('header_menu_edit');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    csrf_require('menu_builder.php');
    if (isset($_POST['action']) && $_POST['action'] === 'edit') {
        $editId = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM menu_items WHERE id = ?");
        $stmt->execute([$editId]);
        $menuItem = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$menuItem) {
            $errors[] = 'Menu item not found.';
        } else {
            $name = trim($_POST['name'] ?? '');
            $url = isset($_POST['url']) ? trim($_POST['url']) : '';
            $parent_id = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;
            $order_num = isset($_POST['order_num']) ? (int)$_POST['order_num'] : 0;
            $is_dropdown = isset($_POST['is_dropdown']) ? 1 : 0;
            $is_visible = isset($_POST['is_visible']) ? 1 : 0;
            $required_role = isset($_POST['required_role']) ? trim($_POST['required_role']) : '';

            if ($name === '') {
                $errors[] = 'Name is required.';
            }

            if ($menuItem['is_system']) {
                if (empty($errors)) {
                    $stmt = $pdo->prepare("UPDATE menu_items SET name = ? WHERE id = ?");
                    if ($stmt->execute([$name, $editId])) {
                        $_SESSION['success_message'] = 'System menu item name updated successfully.';
                        header('Location: menu_builder.php');
                        exit;
                    }
                    $errors[] = 'Failed to update system menu item.';
                }
            } else {
                if ($is_dropdown && $url !== '') {
                    $errors[] = 'Dropdown menus should not have a URL.';
                }
                if (!$is_dropdown && $url === '') {
                    $errors[] = 'URL is required for menu items.';
                }
                if ($parent_id === $editId) {
                    $errors[] = 'A menu item cannot be its own parent.';
                }
                if ($parent_id) {
                    $stmt = $pdo->prepare("SELECT is_dropdown FROM menu_items WHERE id = ?");
                    $stmt->execute([$parent_id]);
                    $parentMenu = $stmt->fetch(PDO::FETCH_ASSOC);
                    if (!$parentMenu || !$parentMenu['is_dropdown']) {
                        $errors[] = 'Selected parent menu is invalid.';
                    }
                }
                if (empty($errors)) {
                    $stmt = $pdo->prepare("UPDATE menu_items SET name = ?, url = ?, parent_id = ?, order_num = ?, is_dropdown = ?, is_visible = ?, required_role = ? WHERE id = ?");
                    if ($stmt->execute([$name, $url !== '' ? $url : null, $parent_id, $order_num, $is_dropdown, $is_visible, $required_role !== '' ? $required_role : null, $editId])) {
                        $_SESSION['success_message'] = 'Menu item updated successfully.';
                        header('Location: menu_builder.php');
                        exit;
                    }
                    $errors[] = 'Failed to update menu item.';
                }
            }
        }
    }
}

require_once('components/header.php');

if (!$canEdit) {
    $errors[] = $_SESSION['error_message'] ?? 'Access denied. You do not have permission to edit the menu.';
    unset($_SESSION['error_message']);
    ?>
    <h1>Edit Menu Item</h1>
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

$editId = (int)trim($_GET['edit_id'] ?? $_POST['id'] ?? 0);
if ($editId <= 0) {
    $errors[] = 'Invalid menu item ID.';
    ?>
    <h1>Edit Menu Item</h1>
    <?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
        <p><?php echo htmlspecialchars($error ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <a href="menu_builder.php" class="button">Back to Menu Builder</a>
    <?php require_once('components/footer.php'); ?>
    <?php
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM menu_items WHERE id = ?");
$stmt->execute([$editId]);
$menuItem = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$menuItem) {
    $errors[] = 'Menu item not found.';
    ?>
    <h1>Edit Menu Item</h1>
    <?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
        <p><?php echo htmlspecialchars($error ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <a href="menu_builder.php" class="button">Back to Menu Builder</a>
    <?php require_once('components/footer.php'); ?>
    <?php
    exit;
}

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$nameValue = $isPost ? ($_POST['name'] ?? '') : ($menuItem['name'] ?? '');
$urlValue = $isPost ? ($_POST['url'] ?? '') : ((string)($menuItem['url'] ?? ''));
$parentIdValue = $isPost ? ($_POST['parent_id'] ?? '') : ((string)($menuItem['parent_id'] ?? ''));
$orderNumValue = $isPost ? ($_POST['order_num'] ?? '0') : ((string)($menuItem['order_num'] ?? '0'));
$isDropdownChecked = $isPost ? isset($_POST['is_dropdown']) : (bool)$menuItem['is_dropdown'];
$isVisibleChecked = $isPost ? isset($_POST['is_visible']) : (bool)$menuItem['is_visible'];
$requiredRoleValue = $isPost ? ($_POST['required_role'] ?? '') : ((string)($menuItem['required_role'] ?? ''));

$roles = getAllRoles($pdo);

$stmt = $pdo->prepare("SELECT * FROM menu_items WHERE is_dropdown = 1 AND id != ? ORDER BY name ASC");
$stmt->execute([$editId]);
$dropdownMenus = $stmt->fetchAll(PDO::FETCH_ASSOC);

$coreNames = ['Dashboard','Accounting','VAT','Reports','Administrator','Help','Profile'];
$navMap = ['main' => [], 'module' => []];
foreach ($pdo->query("SELECT m.id, m.name, m.order_num, m.is_dropdown, (SELECT COUNT(*) FROM menu_items c WHERE c.parent_id = m.id) AS child_count FROM menu_items m WHERE m.parent_id IS NULL AND m.id != " . (int)$editId . " ORDER BY m.order_num ASC") as $t) {
    $isCore = in_array($t['name'], $coreNames, true);
    $isGroup = ((int)$t['is_dropdown'] === 1 || (int)$t['child_count'] > 0);
    $bucket = ($isCore || !$isGroup) ? 'main' : 'module';
    $navMap[$bucket][] = ['name' => $t['name'], 'order' => (int)$t['order_num']];
}
$hasChildren = (int)$pdo->query("SELECT COUNT(*) FROM menu_items WHERE parent_id = " . (int)$editId)->fetchColumn() > 0;
?>
<h1>Edit Menu Item</h1>
<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?>
    <p><?php echo htmlspecialchars($error ?? '', ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="form-container">
    <form action="edit_menu_builder.php?edit_id=<?php echo htmlspecialchars($editId, ENT_QUOTES, 'UTF-8'); ?>" method="POST" data-nav-map="<?php echo htmlspecialchars(json_encode($navMap), ENT_QUOTES); ?>" data-has-children="<?php echo $hasChildren ? 'true' : 'false'; ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="id" value="<?php echo htmlspecialchars($editId, ENT_QUOTES, 'UTF-8'); ?>">

        <?php
        renderInput('text', 'name', 'Name', $nameValue, true);

        if (!$menuItem['is_system']) {
            renderInput('text', 'url', 'URL', $urlValue);
            echo '<p class="field-hint" id="url-hint">Leave empty when “Is Dropdown” is checked.</p>';

            echo '<label for="parent_id">Parent Menu</label>';
            echo '<select id="parent_id" name="parent_id">';
            echo '<option value="">None (top-level)</option>';
            foreach ($dropdownMenus as $menu) {
                $selected = ((string)$menu['id'] === $parentIdValue) ? 'selected' : '';
                echo '<option value="' . htmlspecialchars($menu['id'], ENT_QUOTES, 'UTF-8') . '" ' . $selected . '>' . htmlspecialchars($menu['name'], ENT_QUOTES, 'UTF-8') . '</option>';
            }
            echo '</select>';

            renderInput('number', 'order_num', 'Order Number', $orderNumValue);
            echo '<p class="field-hint" id="order-hint"></p>';

            renderCheckbox('is_dropdown', 'Is Dropdown', $isDropdownChecked);
            renderCheckbox('is_visible', 'Is Visible', $isVisibleChecked);

            echo '<label for="required_role">Required Role</label>';
            echo '<select id="required_role" name="required_role">';
            echo '<option value="">None</option>';
            foreach ($roles as $role) {
                $selected = ($role['name'] == $requiredRoleValue) ? 'selected' : '';
                echo '<option value="' . htmlspecialchars($role['name'], ENT_QUOTES, 'UTF-8') . '" ' . $selected . '>' . htmlspecialchars($role['name'], ENT_QUOTES, 'UTF-8') . '</option>';
            }
            echo '</select>';
        }
        ?>

        <div class="button-group">
            <button type="submit" class="button">Update Menu Item</button>
            <a href="menu_builder.php" class="button">Cancel</a>
        </div>
    </form>
</div>
<?php if (!$menuItem['is_system']): ?>
<script src="js/menu_form.js" defer></script>
<?php endif; ?>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>