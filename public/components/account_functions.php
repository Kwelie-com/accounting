<?php
function buildAccountTree(array $accounts, ?string $parentCode = null): array {
    $children = array_filter($accounts, function($acc) use ($parentCode) {
        return $acc['parent'] === $parentCode;
    });

    usort($children, function($a, $b) {
        return strcmp($a['code'], $b['code']);
    });

    $branch = [];
    foreach ($children as $child) {
        if (!empty($child['module_id']) && $child['module_id'] != 0) {
            $branch[] = $child;
        } else {
            $child['children'] = buildAccountTree($accounts, $child['code']);
            $branch[] = $child;
        }
    }
    return $branch;
}

function traverseAccountTree(array $tree, array &$sortedList, int $depth = 0): void {
    foreach ($tree as $node) {
        $node['depth'] = $depth;
        $sortedList[] = $node;

        if (!empty($node['children'])) {
            traverseAccountTree($node['children'], $sortedList, $depth + 1);
        }
    }
}

function renderAccountOptions(array $tree, int $level = 0): void {
    foreach ($tree as $account) {
        $indent = str_repeat('&nbsp;&nbsp;&nbsp;', $level);

        $codeSafe  = htmlspecialchars($account['code']);
        $nameSafe  = htmlspecialchars($account['name']);
        $typeSafe  = htmlspecialchars(strtolower($account['account_type']));

        $disabled = (!empty($account['module_id']) && $account['module_id'] != 0) ? ' disabled' : '';

        echo '<option value="' . $codeSafe . '" data-account-type="' . $typeSafe . '"' . $disabled . '>';
        echo $indent . $nameSafe . ' (' . $codeSafe . ')';
        echo '</option>';

        if (!empty($account['module_id']) && $account['module_id'] != 0) {
            continue;
        }
        if (!empty($account['children'])) {
            renderAccountOptions($account['children'], $level + 1);
        }
    }
}
?>
