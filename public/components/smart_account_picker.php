<?php
require_once CORE_PATH . 'account_categories.php';

function renderSmartAccountPicker($pdo, array $params): void
{
    $id          = (string)($params['id'] ?? '');
    $name        = (string)($params['name'] ?? '');
    $label       = (string)($params['label'] ?? '');
    $context     = (string)($params['context'] ?? 'debit');
    $required    = (bool)($params['required'] ?? true);
    $value       = (string)($params['value'] ?? '');
    $description = (string)($params['description'] ?? '');
    $compact     = (bool)($params['compact'] ?? false);

    $initialName = '';
    if ($value !== '' && function_exists('getAccount')) {
        $acct = getAccount($pdo, $value);
        $initialName = $acct ? (string)$acct['name'] : $value;
    }

    $idH      = htmlspecialchars($id);
    $nameH    = htmlspecialchars($name);
    $labelH   = htmlspecialchars($label);
    $contextH = htmlspecialchars($context);
    $valueH   = htmlspecialchars($value);
    $descH    = htmlspecialchars($description);

    $searchValue  = '';
    $readonlyAttr = '';
    $changeHidden = ' hidden';
    if ($value !== '') {
        $searchValue  = htmlspecialchars($initialName . ' (' . $value . ')');
        $readonlyAttr = ' readonly';
        $changeHidden = '';
    }

    $requiredAttr = $required ? ' data-required="true"' : '';
    $descAttr     = $description !== '' ? ' data-description="' . $descH . '"' : '';

    $ariaLabel = $label !== '' ? 'Choose ' . $label : 'Choose an account';
    $ariaLabelH = htmlspecialchars($ariaLabel);

    $compactClass = $compact ? ' compact' : '';
    echo '<div class="account-picker smart-account-picker' . $compactClass . '" data-context="' . $contextH . '"' . $requiredAttr . $descAttr . '>';
    if ($label !== '') {
        echo '<label for="' . $idH . '-search">' . $labelH . '</label>';
    }
    echo '<div class="account-picker-controls">';
    echo '<input type="hidden" id="' . $idH . '" name="' . $nameH . '" value="' . $valueH . '">';
    echo '<input type="text" id="' . $idH . '-search" class="account-picker-search" value="' . $searchValue . '"' . $readonlyAttr . ' placeholder="Click to browse, or type to search…" autocomplete="off">';
    echo '<button type="button" class="account-picker-change"' . $changeHidden . '>Change</button>';
    echo '</div>';
    if (!$compact) {
        $pickerUserId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
        $pickerCats   = getEffectiveCategories($pdo, $pickerUserId);
        echo '<div class="account-picker-cats" role="group" aria-label="Filter accounts by category">';
        echo '<button type="button" class="account-picker-cat active" data-cat="all">All</button>';
        foreach ($pickerCats as $pc) {
            $slugH  = htmlspecialchars((string)$pc['slug'], ENT_QUOTES);
            $labelH = htmlspecialchars((string)$pc['label']);
            echo '<button type="button" class="account-picker-cat" data-cat="' . $slugH . '">' . $labelH . '</button>';
        }
        echo '</div>';
    }
    echo '<div class="account-options-list closed" role="listbox" aria-label="' . $ariaLabelH . '">';
    echo '<div class="account-list-empty">Click to choose an account…</div>';
    echo '</div>';
    if (!$compact) {
        echo '<div class="account-picker-status" aria-live="polite"></div>';
    }
    echo '</div>';
}