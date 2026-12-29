<?php

require_once('components/auth.php');
require_once(CORE_PATH . 'account_categories.php');

$isHtmx = is_htmx_request();
$userId = (int)($_SESSION['user_id'] ?? 0);

if (!getUsersCanCustomizeCategories($pdo)) {
    if ($isHtmx) {
        http_response_code(403);
        echo '<div class="alert"><p>' . htmlspecialchars('Per-user account categories are disabled.') . '</p></div>';
        exit;
    }
    $_SESSION['flash_message'] = 'Per-user account categories are currently disabled by the administrator.';
    header('Location: index.php');
    exit;
}

function my_category_form_parse_rules(): array
{
    $types  = $_POST['rule_type']  ?? [];
    $values = $_POST['rule_value'] ?? [];
    if (!is_array($types))  { $types = []; }
    if (!is_array($values)) { $values = []; }
    $rules = [];
    $max = max(count($types), count($values));
    for ($i = 0; $i < $max; $i++) {
        $t = trim((string)($types[$i]  ?? ''));
        $v = trim((string)($values[$i] ?? ''));
        if ($t === '' || $v === '') { continue; }
        $rules[] = ['match_type' => $t, 'match_value' => $v];
    }
    return $rules;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require('my_category_form.php');
    $slug  = trim((string)($_POST['slug'] ?? ''));
    $label = trim((string)($_POST['label'] ?? ''));
    $order = (int)($_POST['sort_order'] ?? 0);
    $rules = my_category_form_parse_rules();

    if ($label === '') {
        $errors[] = 'A label is required.';
    }
    if (empty($errors)) {
        copyDefaultCategoriesToUser($pdo, $userId);
        if ($slug === '') {
            $base = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $label));
            $base = trim($base, '-');
            if ($base === '') { $base = 'category'; }
            $slug = $base;
            $n = 2;
            $existing = array_column(listAccountCategories($pdo, $userId), 'slug');
            while (in_array($slug, $existing, true)) { $slug = $base . '_' . $n; $n++; }
        }
        if (saveAccountCategory($pdo, $userId, $slug, $label, $order, $rules)) {
            if ($isHtmx) {
                header('HX-Trigger: ' . json_encode([
                    'refreshMyCategories' => '1',
                    'closeModal'          => 'Category saved.',
                ]));
                header('Content-Type: text/html; charset=utf-8');
                echo '<div class="success"><p>Category saved.</p></div>';
                exit;
            }
            $_SESSION['flash_message'] = 'Category "' . htmlspecialchars($label) . '" saved.';
            header('Location: my_categories.php');
            exit;
        }
        $errors[] = 'That category could not be saved.';
    }
}

if (!$isHtmx) {
    require_once('components/header.php');
}

$editSlug   = (string)($_GET['edit'] ?? '');
$editingCat = null;
if ($editSlug !== '') {
    foreach (getEffectiveCategories($pdo, $userId) as $c) {
        if ($c['slug'] === $editSlug) { $editingCat = $c; break; }
    }
}
$formLabel = $editingCat ? (string)$editingCat['label'] : (string)($_POST['label'] ?? '');
$formSlug  = $editingCat ? (string)$editingCat['slug'] : (string)($_POST['slug'] ?? '');
$formOrder = $editingCat ? (int)$editingCat['sort_order'] : (int)($_POST['sort_order'] ?? 0);
$formRules = $editingCat ? $editingCat['rules'] : my_category_form_parse_rules();
$ruleTypeOptions = [
    'type'        => 'Account type',
    'code_prefix' => 'Code starts with',
    'account'     => 'Account (and sub-accounts)',
    'name_like'   => 'Name contains',
];
?>
<?php if (!$isHtmx): ?><h1><?php echo $editingCat ? 'Edit category' : 'Add category'; ?></h1><?php endif; ?>
<?php if (!empty($errors)): ?>
    <div class="alert">
        <?php foreach ($errors as $error): ?>
            <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<div class="form-container">
    <form action="my_category_form.php" method="POST" id="category-form" <?php echo $isHtmx ? 'hx-post="my_category_form.php" hx-target="#modal-host" hx-swap="innerHTML"' : ''; ?>>
        <?php echo csrf_field(); ?>
        <input type="hidden" name="slug" value="<?php echo htmlspecialchars($formSlug, ENT_QUOTES); ?>">

        <label for="cat_label">Label</label>
        <input type="text" id="cat_label" name="label" required value="<?php echo htmlspecialchars($formLabel); ?>" placeholder="e.g. Bank">

        <label for="cat_order">Order</label>
        <input type="number" id="cat_order" name="sort_order" value="<?php echo $formOrder; ?>">

        <label>Rules (a category matches when ANY rule matches)</label>
        <p class="hint" style="font-size:0.85em; color: var(--color-muted);">
            Add one or more rules — an account is included if it matches <strong>any</strong> of them.
            Examples: <em>Account type = expense</em>, <em>Code starts with = 113</em>,
            <em>Account (and sub-accounts) = 1120</em>, <em>Name contains = bank</em>.
        </p>
        <div id="cat-rules">
            <?php
            $ruleRows = $formRules;
            if (empty($ruleRows)) { $ruleRows = [ [] ]; }
            foreach ($ruleRows as $ri => $r):
                $rt = (string)($r['match_type'] ?? '');
                $rv = (string)($r['match_value'] ?? '');
            ?>
            <div class="cat-rule-row" style="display:flex;gap:8px;align-items:center;margin-bottom:8px;flex-wrap:wrap;">
                <select name="rule_type[]" class="cat-rule-type">
                    <option value="">— match by —</option>
                    <?php foreach ($ruleTypeOptions as $val => $lbl): ?>
                    <option value="<?php echo htmlspecialchars($val); ?>" <?php echo $rt === $val ? 'selected' : ''; ?>><?php echo htmlspecialchars($lbl); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="rule_value[]" class="cat-rule-value" value="<?php echo htmlspecialchars($rv); ?>" placeholder="value">
                <button type="button" class="button delete-button button-sm cat-rule-remove" title="Remove rule">&times;</button>
            </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="button button-sm" id="cat-add-rule">+ Add rule</button>

        <div class="button-group" style="margin-top:14px;">
            <button type="submit" class="button"><?php echo $editingCat ? 'Save changes' : 'Add category'; ?></button>
            <?php if ($isHtmx): ?>
                <button type="button" class="button" onclick="closeModal()">Cancel</button>
            <?php else: ?>
                <a class="button" href="my_categories.php">Cancel</a>
            <?php endif; ?>
        </div>
    </form>
</div>
<script>
(function () {
    var wrap = document.getElementById('cat-rules');
    var addBtn = document.getElementById('cat-add-rule');
    if (!wrap || !addBtn) { return; }
    function newRow() {
        var row = document.createElement('div');
        row.className = 'cat-rule-row';
        row.style.cssText = 'display:flex;gap:8px;align-items:center;margin-bottom:8px;flex-wrap:wrap;';
        var sel = document.createElement('select');
        sel.name = 'rule_type[]';
        sel.className = 'cat-rule-type';
        sel.innerHTML = '<option value="">— match by —</option>'
            + '<option value="type">Account type</option>'
            + '<option value="code_prefix">Code starts with</option>'
            + '<option value="account">Account (and sub-accounts)</option>'
            + '<option value="name_like">Name contains</option>';
        var inp = document.createElement('input');
        inp.type = 'text';
        inp.name = 'rule_value[]';
        inp.className = 'cat-rule-value';
        inp.placeholder = 'value';
        var rm = document.createElement('button');
        rm.type = 'button';
        rm.className = 'button delete-button button-sm cat-rule-remove';
        rm.title = 'Remove rule';
        rm.textContent = '\u00d7';
        row.appendChild(sel); row.appendChild(inp); row.appendChild(rm);
        return row;
    }
    addBtn.addEventListener('click', function () { wrap.appendChild(newRow()); });
    wrap.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('.cat-rule-remove') : null;
        if (btn && btn.parentElement) { btn.parentElement.remove(); }
    });
})();
</script>
<?php if (!$isHtmx): ?>
<?php require_once('components/footer.php'); ?>
<?php endif; ?>