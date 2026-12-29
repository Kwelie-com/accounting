<?php

function renderMenu($menuTree) {
    $isUpdateAvailable = isset($_SESSION['update_info']['update_available']) && $_SESSION['update_info']['update_available'];

    foreach ($menuTree as $item) {
        if (!empty($item['is_module_header'])) {
            echo '<li class="nav-section-header"><span>' . htmlspecialchars($item['name']) . '</span></li>';
            continue;
        }
        $hasUpdateNotification = false;
        if ($isUpdateAvailable) {
            if ($item['url'] === 'update_manager.php') {
                $hasUpdateNotification = true;
            }
            if ($item['name'] === 'Administrator' && isset($GLOBALS['menu_item_update_flag']) && $GLOBALS['menu_item_update_flag']) {
                $hasUpdateNotification = true;
            }
        }
        $notificationHtml = $hasUpdateNotification ? '<span class="update-notification-dot"></span>' : '';

        $liClasses = [];
        if (empty($item['parent_id']) && in_array($item['name'], ['Help', 'Profile'], true)) {
            $liClasses[] = 'nav-right';
        }
        if (!empty($item['is_module_page'])) {
            $liClasses[] = 'nav-module-page';
        }
        if (!empty($item['is_module_parent'])) {
            $liClasses[] = 'nav-module-parent';
        }
        $liClass = $liClasses ? ' class="' . implode(' ', $liClasses) . '"' : '';
        echo '<li' . $liClass . '>';
        if ($item['url']) {
            $target = preg_match('#^https?://#i', $item['url']) ? ' target="_blank" rel="noopener"' : '';
            echo '<a href="' . htmlspecialchars($item['url']) . '"' . $target . ' >' . htmlspecialchars($item['name']) . $notificationHtml . '</a>';
        } else {
            echo '<a href="#">' . htmlspecialchars($item['name']) . $notificationHtml . '</a>';
        }
        if (!empty($item['children'])) {
            echo '<ul class="dropdown">';
            renderMenu($item['children']);
            echo '</ul>';
        }
        echo '</li>';
    }
}

function renderNavInner(PDO $pdo): string {
    $stmt = $pdo->prepare("SELECT * FROM menu_items WHERE is_visible = 1 ORDER BY order_num ASC");
    $stmt->execute();
    $menuItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $usersCanChangeTheme = getUsersCanChangeTheme($pdo);
    $usersCanCustomizeCategories = function_exists('getUsersCanCustomizeCategories')
        ? getUsersCanCustomizeCategories($pdo) : false;

    $GLOBALS['menu_item_update_flag'] = false;
    $filteredMenuItems = array_filter($menuItems, function($item) use ($usersCanChangeTheme, $usersCanCustomizeCategories) {
        $url = (string)($item['url'] ?? '');
        if (($url === 'backup.php' && !saasFeature('backup_page'))
            || ($url === 'module_manager.php' && !saasFeature('module_manager'))
            || ($url === 'update_manager.php' && !saasFeature('update_manager'))) {
            return false;
        }
        if (isset($_SESSION['update_info']['update_available']) && $_SESSION['update_info']['update_available'] && $item['url'] === 'update_manager.php') {
            $GLOBALS['menu_item_update_flag'] = true;
        }

        if ($item['url'] === 'my_theme.php' && !$usersCanChangeTheme) {
            return false;
        }

        if ($item['url'] === 'my_categories.php' && !$usersCanCustomizeCategories) {
            return false;
        }

        if (empty($item['required_role'])) {
            return true;
        }
        return hasRole($item['required_role']);
    });

    $menuItemsById = [];
    foreach ($filteredMenuItems as $item) {
        $item['children'] = [];
        $menuItemsById[$item['id']] = $item;
    }
    $menuTree = [];
    foreach ($menuItemsById as $id => &$item) {
        if ($item['parent_id']) {
            $parentId = $item['parent_id'];
            if (isset($menuItemsById[$parentId])) {
                $menuItemsById[$parentId]['children'][] =& $item;
            }
        } else {
            $menuTree[] =& $item;
        }
    }
    unset($item);

    $CORE_TOP_LEVEL = ['Dashboard','Accounting','VAT','Reports','Administrator','Help','Profile'];
    $mainTop = [];
    $moduleTop = [];
    foreach ($menuTree as $item) {
        if (in_array($item['name'], $CORE_TOP_LEVEL, true)) {
            $mainTop[] = $item;
            continue;
        }
        $isGroup = !empty($item['children']) || (int)($item['is_dropdown'] ?? 0) === 1;
        if ($isGroup) {
            $moduleTop[] = $item;
        } else {
            $mainTop[] = $item;
        }
    }
    if (!empty($moduleTop)) {
        $moduleChildren = [];
        foreach ($moduleTop as $mod) {
            $moduleChildren[] = [
                'name' => $mod['name'], 'url' => null, 'parent_id' => null,
                'required_role' => null, 'is_module_header' => true, 'children' => [],
            ];
            foreach ($mod['children'] as $page) {
                $page['is_module_page'] = true;
                $moduleChildren[] = $page;
            }
        }
        $moduleParent = [
            'name' => 'Module', 'url' => null, 'parent_id' => null,
            'required_role' => null, 'is_module_parent' => true, 'children' => $moduleChildren,
        ];
        $rebuilt = [];
        $spliced = false;
        foreach ($mainTop as $item) {
            if (!$spliced && $item['name'] === 'Administrator') {
                $rebuilt[] = $moduleParent;
                $spliced = true;
            }
            $rebuilt[] = $item;
        }
        if (!$spliced) {
            $r2 = [];
            $s2 = false;
            foreach ($rebuilt as $item) {
                $r2[] = $item;
                if (!$s2 && $item['name'] === 'Reports') {
                    $r2[] = $moduleParent;
                    $s2 = true;
                }
            }
            if (!$s2) {
                $r2[] = $moduleParent;
            }
            $rebuilt = $r2;
        }
        $menuTree = $rebuilt;
    } else {
        $menuTree = $mainTop;
    }

    ob_start();
    echo '<ul>';
    renderMenu($menuTree);
    echo '</ul>';
    return ob_get_clean();
}