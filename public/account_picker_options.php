<?php
require_once('components/auth.php');
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'account_categories.php');

if (!hasRole('transactions_view')) {
    http_response_code(403);
    echo '<div class="account-list-empty">Access denied.</div>';
    exit;
}

$q        = trim((string)($_GET['q'] ?? ''));
$desc     = trim((string)($_GET['desc'] ?? ''));
$selected = (string)($_GET['selected'] ?? '');
$cat      = (string)($_GET['cat'] ?? 'all');
$browse   = (($_GET['browse'] ?? '0') === '1');
$userId   = (int)($_SESSION['user_id'] ?? 0);

$catFilter = '';
$catLabel  = '';
if ($cat !== '' && $cat !== 'all') {
    foreach (getEffectiveCategories($pdo, $userId) as $ec) {
        if ((string)$ec['slug'] === $cat) {
            $catFilter = category_filter_sql($pdo, $ec['rules']);
            $catLabel  = (string)$ec['label'];
            break;
        }
    }
}

if (!function_exists('ap_option')) {
function ap_option(array $row, string $selected, string $badge = '', string $subtitle = '', int $depth = 0): string
{
    $code   = (string)$row['code'];
    $type   = strtolower((string)$row['account_type']);
    $isSel  = ($code === $selected && $selected !== '');
    $name   = htmlspecialchars((string)$row['name']);
    $codeH  = htmlspecialchars($code);
    $desc   = ($subtitle !== '') ? $subtitle : (string)($row['description'] ?? '');
    $badgeH = ($badge !== '') ? ' <span class="account-option-badge">' . htmlspecialchars($badge) . '</span>' : '';
    $descH  = $desc !== '' ? '<span class="account-option-desc">' . htmlspecialchars($desc) . '</span>' : '';
    $indent = $depth > 0 ? ' style="padding-left:' . (10 + $depth * 16) . 'px"' : '';
    $branch = $depth > 0 ? '<span class="account-option-branch">└</span> ' : '';
    $html   = '<div class="account-option' . ($isSel ? ' selected' : '') . '" data-code="' . $codeH . '" data-name="' . htmlspecialchars((string)$row['name']) . '" data-type="' . htmlspecialchars($type) . '" data-depth="' . $depth . '" tabindex="0" role="option" aria-selected="' . ($isSel ? 'true' : 'false') . '"' . $indent . '>';
    $html  .= '<span class="account-option-main">';
    $html  .= '<span class="account-option-label">' . $branch . $name . ' <span class="account-option-code">(' . $codeH . ')</span>' . $badgeH . '</span>';
    $html  .= $descH;
    $html  .= '</span>';
    $html  .= '<span class="account-option-type">' . htmlspecialchars($type) . '</span>';
    $html  .= '</div>';
    return $html;
}
}

if (!function_exists('ap_section')) {
function ap_section(string $title): string
{
    return '<div class="account-picker-section">' . htmlspecialchars($title) . '</div>';
}
}

if (!function_exists('ap_hierarchical')) {
function ap_hierarchical(array $accounts, string $selected): string
{
    if (empty($accounts)) {
        return '';
    }
    $byCode = [];
    foreach ($accounts as $a) {
        $byCode[(string)$a['code']] = $a;
    }
    $children = [];
    foreach ($accounts as $a) {
        $parent = (string)($a['parent'] ?? '');
        if ($parent !== '' && isset($byCode[$parent])) {
            $children[$parent][] = $a;
        }
    }
    $html = '';
    foreach ($accounts as $a) {
        $code = (string)$a['code'];
        $parent = (string)($a['parent'] ?? '');
        if ($parent !== '' && isset($byCode[$parent])) {
            continue;
        }
        $html .= ap_render_node($a, $children, $selected, 0);
    }
    return $html;
}

function ap_render_node(array $a, array $children, string $selected, int $depth): string
{
    $code = (string)$a['code'];
    $html = ap_option($a, $selected, '', '', $depth);
    if (isset($children[$code])) {
        foreach ($children[$code] as $child) {
            $html .= ap_render_node($child, $children, $selected, $depth + 1);
        }
    }
    return $html;
}
}

if ($q !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q) . '%';
    $codePrefix = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q) . '%';
    $namePrefix = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q) . '%';
    $stmt = $pdo->prepare("
        SELECT a.code, a.name, a.account_type, a.description, a.parent, m.name AS module_name
        FROM accounts a
        LEFT JOIN modules m ON m.id = a.module_id
        WHERE (a.name LIKE :like ESCAPE '\\' OR a.code LIKE :like ESCAPE '\\')
          " . ($catFilter !== '' ? 'AND ' . $catFilter : '') . "
        ORDER BY
            (a.code = :exact) DESC,
            (a.code LIKE :codeprefix ESCAPE '\\') DESC,
            (a.name LIKE :nameprefix ESCAPE '\\') DESC,
            a.code
        LIMIT 50
    ");
    $stmt->execute([
        ':like' => $like,
        ':exact' => $q,
        ':codeprefix' => $codePrefix,
        ':nameprefix' => $namePrefix,
    ]);
    $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($accounts)) {
        echo '<div class="account-list-empty">No accounts match “' . htmlspecialchars($q) . '”.</div>';
        exit;
    }

    foreach ($accounts as &$a) {
        if (!empty($a['module_name'])) {
            $base = (string)($a['description'] ?? '');
            $a['description'] = ($base !== '' ? $base . ' · ' : '') . $a['module_name'] . ' account';
        }
    }
    unset($a);

    echo ap_hierarchical($accounts, $selected);
    exit;
}

$html = '';

if ($browse && $selected !== '') {
    $rootStmt = $pdo->prepare("SELECT name FROM accounts WHERE code = ?");
    $rootStmt->execute([$selected]);
    $root = $rootStmt->fetch(PDO::FETCH_ASSOC);
    $rootName = $root ? (string)$root['name'] : $selected;

    $subStmt = $pdo->prepare("
        WITH RECURSIVE subtree AS (
            SELECT code, name, account_type, description, parent
            FROM accounts WHERE code = ?
            UNION ALL
            SELECT a.code, a.name, a.account_type, a.description, a.parent
            FROM accounts a
            JOIN subtree s ON a.parent = s.code
        )
        SELECT code, name, account_type, description, parent
        FROM subtree ORDER BY code
    ");
    $subStmt->execute([$selected]);
    $subtree = $subStmt->fetchAll(PDO::FETCH_ASSOC);

    $html .= ap_section('Accounts under ' . htmlspecialchars($rootName) . ' (' . htmlspecialchars($selected) . ')');
    if (empty($subtree)) {
        $html .= '<div class="account-list-empty">No accounts found for “' . htmlspecialchars($selected) . '”. Clear the selection to browse the full chart.</div>';
    } else {
        $html .= ap_hierarchical($subtree, $selected);
        if (count($subtree) === 1) {
            $html .= '<div class="account-list-empty">This account has no sub-accounts — clear the selection to browse the full chart.</div>';
        }
    }
} else {
    $suggested = suggestAccountsByKeyword($pdo, $desc, 5);
    if (!empty($suggested)) {
        $html .= ap_section('Suggested for “' . mb_strimwidth($desc, 0, 40, '…') . '”');
        foreach ($suggested as $a) {
            $html .= ap_option($a, $selected, 'suggested', (string)($a['reason'] ?? ''));
        }
    }

    $chartLabel = 'Chart of accounts';
    if ($catLabel !== '') {
        $chartLabel = $catLabel;
    }
    $html .= ap_section($chartLabel);
    $chartSql = "SELECT a.code, a.name, a.account_type, a.description, a.parent FROM accounts a";
    if ($catFilter !== '') {
        $chartSql .= ' WHERE ' . $catFilter;
    }
    $chartSql .= ' ORDER BY a.code';
    $all = $pdo->query($chartSql)->fetchAll(PDO::FETCH_ASSOC);
    $html .= ap_hierarchical($all, $selected);
}

if ($html === '') {
    $html = '<div class="account-list-empty">No accounts to show.</div>';
}
echo $html;