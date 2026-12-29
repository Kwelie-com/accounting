<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'users.php');
require_once('components/form_component.php');

$isHtmx = is_htmx_request();
$canAdd = hasRole('header_menu_edit');

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canAdd) {
    csrf_require('menu_builder.php');
    if (isset($_POST['action']) && $_POST['action'] === 'add') {
        $name = trim($_POST['name'] ?? '');
        $url = trim($_POST['url'] ?? '');
        $parent_id = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;
        $order_num = isset($_POST['order_num']) ? (int)$_POST['order_num'] : 0;
        $is_dropdown = isset($_POST['is_dropdown']) ? 1 : 0;
        $is_visible = isset($_POST['is_visible']) ? 1 : 0;
        $required_role = trim($_POST['required_role'] ?? '') ?: null;

        if ($name === '') {
            $errors[] = 'Name is required.';
        }
        if ($is_dropdown && $url !== '') {
            $errors[] = 'Dropdown menus should not have a URL.';
        }
        if (!$is_dropdown && $url === '') {
            $errors[] = 'URL is required for menu items.';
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
            $stmt = $pdo->prepare("INSERT INTO menu_items (name, url, parent_id, order_num, is_dropdown, is_visible, required_role) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $result = $stmt->execute([$name, $url !== '' ? $url : null, $parent_id, $order_num, $is_dropdown, $is_visible, $required_role]);
            if ($result) {
                if ($isHtmx) {
                    header('HX-Trigger: ' . json_encode([
                        'refreshMenuItems' => '1',
                        'navRefresh'       => '1',
                        'closeModal'        => 'Menu item added.',
                    ]));
                    header('Content-Type: text/html; charset=utf-8');
                    echo '<div class="success"><p>' . htmlspecialchars('Menu item added successfully.') . '</p></div>';
                    exit;
                }
                $_SESSION['success_message'] = 'Menu item added successfully.';
                header('Location: menu_builder.php');
                exit;
            }
            $errors[] = 'Failed to add menu item.';
        }
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}

if (!$canAdd) {
    if ($isHtmx) {
        echo '<div class="alert"><p>' . htmlspecialchars('Access denied. You do not have permission to edit the menu.') . '</p></div>';
        exit;
    }
    $errors[] = 'Access denied. You do not have permission to edit the menu.';
    ?>
    <h1>Add New Menu Item</h1>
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

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$nameValue = isset($_POST['name']) ? $_POST['name'] : '';
$urlValue = isset($_POST['url']) ? $_POST['url'] : '';
$parentIdValue = isset($_POST['parent_id']) ? $_POST['parent_id'] : '';
$orderNumValue = isset($_POST['order_num']) ? $_POST['order_num'] : '0';
$isDropdownChecked = $isPost ? isset($_POST['is_dropdown']) : false;
$isVisibleChecked = $isPost ? isset($_POST['is_visible']) : true;
$requiredRoleValue = isset($_POST['required_role']) ? $_POST['required_role'] : '';

$stmt = $pdo->prepare("SELECT * FROM menu_items WHERE is_dropdown = 1 ORDER BY name ASC");
$stmt->execute();
$dropdownMenus = $stmt->fetchAll(PDO::FETCH_ASSOC);

$roles = getAllRoles($pdo);

$coreNames = ['Dashboard','Accounting','VAT','Reports','Administrator','Help','Profile'];
$navMap = ['main' => [], 'module' => []];
foreach ($pdo->query("SELECT m.id, m.name, m.order_num, m.is_dropdown, (SELECT COUNT(*) FROM menu_items c WHERE c.parent_id = m.id) AS child_count FROM menu_items m WHERE m.parent_id IS NULL ORDER BY m.order_num ASC") as $t) {
    $isCore = in_array($t['name'], $coreNames, true);
    $isGroup = ((int)$t['is_dropdown'] === 1 || (int)$t['child_count'] > 0);
    $bucket = ($isCore || !$isGroup) ? 'main' : 'module';
    $navMap[$bucket][] = ['name' => $t['name'], 'order' => (int)$t['order_num']];
}
?>
<?php if (!$isHtmx): ?>
<h1>Add New Menu Item</h1>
<?php endif; ?>
<?php if (!empty($errors)): ?>
<div class="alert">
    <?php foreach ($errors as $error): ?>
    <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<div class="form-container">
    <form action="add_menu_builder.php" method="POST" data-nav-map="<?php echo htmlspecialchars(json_encode($navMap), ENT_QUOTES); ?>" data-has-children="false" <?php echo $isHtmx ? 'hx-post="add_menu_builder.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="add">
        <?php
        renderInput('text', 'name', 'Name', $nameValue, true);
        renderInput('text', 'url', 'URL', $urlValue);
        echo '<p class="field-hint" id="url-hint">Leave empty when “Is Dropdown” is checked.</p>';
        ?>
        <label for="parent_id">Parent Menu</label>
        <select id="parent_id" name="parent_id">
            <option value=""<?php echo ($parentIdValue === '') ? ' selected' : ''; ?>>None (top-level)</option>
            <?php foreach ($dropdownMenus as $menu): ?>
                <option value="<?php echo htmlspecialchars($menu['id']); ?>"<?php echo ($menu['id'] == $parentIdValue) ? ' selected' : ''; ?>><?php echo htmlspecialchars($menu['name']); ?></option>
            <?php endforeach; ?>
        </select>
        <?php
        renderInput('number', 'order_num', 'Order Number', $orderNumValue);
        echo '<p class="field-hint" id="order-hint"></p>';
        renderCheckbox('is_dropdown', 'Is Dropdown', $isDropdownChecked);
        renderCheckbox('is_visible', 'Is Visible', $isVisibleChecked);
        ?>
        <label for="required_role">Required Role</label>
        <select id="required_role" name="required_role">
            <option value=""<?php echo ($requiredRoleValue === '') ? ' selected' : ''; ?>>None</option>
            <?php foreach ($roles as $role): ?>
                <option value="<?php echo htmlspecialchars($role['name']); ?>"<?php echo ($role['name'] == $requiredRoleValue) ? ' selected' : ''; ?>><?php echo htmlspecialchars($role['name']); ?></option>
            <?php endforeach; ?>
        </select>
        <div class="button-group">
            <button type="submit" class="button">Add Menu Item</button>
            <?php if (!$isHtmx): ?>
            <a href="menu_builder.php" class="button">Back to Menu Builder</a>
            <?php endif; ?>
        </div>
    </form>
</div>
<?php if (!$isHtmx): ?>
<script src="js/menu_form.js" defer></script>
<link rel="stylesheet" href="css/model.css">
<link rel="stylesheet" href="css/table.css">
<?php require_once('components/footer.php'); ?>
<?php endif;