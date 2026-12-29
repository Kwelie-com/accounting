<?php
if (!function_exists('pdf_build_account_tree')) {
    function pdf_build_account_tree(array $accounts, $parent = null, bool $guardNA = true): array {
        $branch = [];
        foreach ($accounts as $acct) {
            $acctParent = $guardNA
                ? ((!empty($acct['parent']) && strtolower($acct['parent']) !== 'n/a') ? $acct['parent'] : null)
                : ($acct['parent'] ?? null);
            if ($acctParent === $parent) {
                $children = pdf_build_account_tree($accounts, $acct['code'], $guardNA);
                if (!empty($children)) {
                    $acct['children'] = $children;
                }
                $branch[] = $acct;
            }
        }
        return $branch;
    }
}

if (!function_exists('pdf_traverse_account_tree')) {
    function pdf_traverse_account_tree(array $tree, array &$flat, int $depth = 0, string $depthKey = 'depth'): void {
        foreach ($tree as $node) {
            $node[$depthKey] = $depth;
            $flat[] = $node;
            if (isset($node['children'])) {
                pdf_traverse_account_tree($node['children'], $flat, $depth + 1, $depthKey);
            }
        }
    }
}