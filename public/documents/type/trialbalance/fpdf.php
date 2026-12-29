<?php
require_once(CORE_PATH . 'financial_reports.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once __DIR__ . '/../_shared/pdf_color.php';
require_once __DIR__ . '/../_shared/pdf_account_tree.php';
require_once __DIR__ . '/../_shared/pdf_scaffold.php';
require_once __DIR__ . '/../_shared/pdf_coalesce.php';

function renderTBTable($pdf, $element, $dialogData)
{



    global $pdo;
    el_sync_table_style_flat_to_nested($element);

    $tblBorderShow  = (bool)el_coalesce_nested($element, 'border.show',  'borderShow',  true);
    $tblBorderColor =       el_coalesce_nested($element, 'border.color', 'borderColor', '#000000');
    $tblBorderWidth = floatval(el_coalesce_nested($element, 'border.width', 'borderWidth', 1.0));

    $hdrFontFam   =       el_coalesce_nested($element, 'headerStyle.fontFam',   'headerFontFam',   'Courier');
    $hdrFontSty   =       el_coalesce_nested($element, 'headerStyle.fontSty',   'headerFontSty',   '');
    $hdrFontSize  = floatval(el_coalesce_nested($element, 'headerStyle.fontSize', 'headerFontSize', 12));
    $hdrFontColor =       el_coalesce_nested($element, 'headerStyle.fontColor', 'headerFontColor', '#000000');
    $hdrFill      = (bool)el_coalesce_nested($element, 'headerStyle.fill',      'headerFill',      true);
    $hdrFillColor =       el_coalesce_nested($element, 'headerStyle.fillColor',  'headerFillColor', '#cccccc');

    $dataFontFam   =       el_coalesce_nested($element, 'dataStyle.fontFam',   'dataFontFam',   'Courier');
    $dataFontSty   =       el_coalesce_nested($element, 'dataStyle.fontSty',   'dataFontSty',   '');
    $dataFontSize  = floatval(el_coalesce_nested($element, 'dataStyle.fontSize', 'dataFontSize', 12));
    $dataFontColor =       el_coalesce_nested($element, 'dataStyle.fontColor', 'dataFontColor', '#000000');
    $dataFill      =       el_coalesce_nested($element, 'dataStyle.fill',      'dataFill',      'stripe');
    $dataFillColor  =       el_coalesce_nested($element, 'dataStyle.fillColor',  'dataFillColor',  '#ffffff');
    $dataFillColor2 =       el_coalesce_nested($element, 'dataStyle.fillColor2', 'dataFillColor2', '#f3f3f3');

    $dataHierarchy = isset($element['dataHierarchy']) ? (bool)$element['dataHierarchy'] : true;
    $dataMulticolor= isset($element['dataMulticolor'])? (bool)$element['dataMulticolor']: true;
    $colorAsset    = el_coalesce_nested($element, 'colors.asset',   'colorAsset',   '#26A269');
    $colorLiab     = el_coalesce_nested($element, 'colors.liab',    'colorLiab',    '#1A5FB4');
    $colorEquity   = el_coalesce_nested($element, 'colors.equity',  'colorEquity',  '#DC8ADD');
    $colorTotals   = el_coalesce_nested($element, 'colors.totals',  'colorTotals',  '#000000');
    $colorRevenue  = el_coalesce_nested($element, 'colors.revenue', 'colorRevenue', '#20c997');
    $colorExpense  = el_coalesce_nested($element, 'colors.expense', 'colorExpense', '#dc3545');

    $hideCode     = isset($element['hideCode'])     ? (bool)$element['hideCode']     : false;
    $hideAcctType = isset($element['hideAcctType']) ? (bool)$element['hideAcctType'] : false;
    $hideNoBalance= isset($element['hideNoBalance'])? (bool)$element['hideNoBalance'] : false;
    $rollupARAP   = isset($element['rollupARAP'])   ? (bool)$element['rollupARAP']   : true;
    $showParents  = isset($element['showParents'])  ? (bool)$element['showParents']  : true;

    $x = floatval($element['x'] ?? 10);
    $y = floatval($element['y'] ?? 10);
    $w = floatval($element['width']  ?? 60);
    $h = floatval($element['height'] ?? 50);

    $bc        = hexToRgb($tblBorderColor);
    $borderR   = $bc['r'];
    $borderG   = $bc['g'];
    $borderB   = $bc['b'];

    $periodId = (int)($dialogData['financial_period_id'] ?? 0);
    $startDate = trim($dialogData['start_date'] ?? '');
    $endDate   = trim($dialogData['end_date']   ?? '');

    $calcStart = '';
    $calcEnd   = '';
    if ($periodId > 0) {
        $fp = getFinancialPeriod($pdo, $periodId);
        if ($fp) {
            $calcStart = $fp['start_date'];
            $calcEnd   = $fp['end_date'];
        }
    }
    if (!$calcStart || !$calcEnd) {
        if (!empty($startDate) && !empty($endDate)) {
            $calcStart = $startDate;
            $calcEnd   = $endDate;
        } else {
            $calcStart = date('Y-01-01');
            $calcEnd   = date('Y-m-d');
        }
    }

    $pdf->PDFName = 'Trial Balance '.$calcStart.' - '.$calcEnd.'.pdf';
    $trialBalance = calculateTrialBalanceForDateRange($pdo, $calcStart, $calcEnd);
    if ($rollupARAP) {
        $trialBalance = tb_rollup_control_accounts($trialBalance);
    }
    if (empty($trialBalance)) {
        return;
    }

    $accountTree = buildTBAccountTree($trialBalance);
    tb_stamp_has_value_descendant($accountTree);
    $flatRows    = [];
    traverseTBTree($accountTree, $flatRows);

    pdf_setup_border($pdf, $tblBorderWidth, $borderR, $borderG, $borderB, $x, $y);

    if ($tblBorderShow) {
        $pdf->Rect($x, $y, $w, $h, 'D');
    }
    $tblBorder = $tblBorderShow ? 1 : 0;

    $rowHeight = 8;
    $acctTypeW = 25.0;
    $codeW     = 20.0;
    $debitW    = 30.0;
    $creditW   = 30.0;
    $fixedTotal= $debitW + $creditW;

    if (!$hideAcctType) {
        $fixedTotal += $acctTypeW;
    }
    if (!$hideCode) {
        $fixedTotal += $codeW;
    }

    $nameW = $w - $fixedTotal;
    if ($nameW < 10) {
        $nameW = 10;
    }

    $fallbackCols = [];
    if (!$hideAcctType) {
        $fallbackCols[] = ['id' => 'acctType', 'label' => 'Type',   'width' => $acctTypeW];
    }
    if (!$hideCode) {
        $fallbackCols[] = ['id' => 'code',     'label' => 'Code',   'width' => $codeW];
    }
    $fallbackCols[] = ['id' => 'name',   'label' => 'Name',   'width' => $nameW];
    $fallbackCols[] = ['id' => 'debit',  'label' => 'Debit',  'width' => $debitW];
    $fallbackCols[] = ['id' => 'credit', 'label' => 'Credit', 'width' => $creditW];

    $driven = isset($element['columns']) && is_array($element['columns']) && count($element['columns']) > 0;
    $cols   = el_get_columns($element, $fallbackCols);

    if ($driven) {
        $fixedSum = 0.0;
        $remainderIdx = -1;
        foreach ($cols as $i => $c) {
            if (array_key_exists('width', $c) && $c['width'] === null) {
                $remainderIdx = $i;
            } else {
                $fixedSum += floatval($c['width'] ?? 0);
            }
        }
        if ($remainderIdx >= 0) {
            $remainderW = $w - $fixedSum;
            if ($remainderW < 10) {
                $remainderW = 10;
            }
            $cols[$remainderIdx]['width'] = $remainderW;
        }
    }

    pdf_apply_header_style($pdf, $hdrFontFam, $hdrFontSty, $hdrFontSize, $hdrFontColor, $hdrFillColor, $hdrFill);
    $pdf->SetX($x);
    foreach ($cols as $c) {
        $pdf->Cell($c['width'], $rowHeight, $c['label'], $tblBorder, 0, 'C', $hdrFill);
    }
    $pdf->Ln($rowHeight);

    $fills = pdf_apply_data_style($pdf, $dataFontFam, $dataFontSty, $dataFontSize, $dataFontColor, $dataFillColor, $dataFillColor2);
    $f1 = $fills['f1'];
    $f2 = $fills['f2'];
    $dfc = $fills['text'];
    $rowCount = 0;

    foreach ($flatRows as $r) {
        $debVal  = floatval($r['balance_debit']  ?? 0);
        $credVal = floatval($r['balance_credit'] ?? 0);

        $isZeroRow = abs($debVal) < 0.00001 && abs($credVal) < 0.00001;
        $keepAsParent = $showParents && !empty($r['has_value_descendant']);
        if ($hideNoBalance && $isZeroRow && !$keepAsParent) {
            continue;
        }

        $rowCount++;
        pdf_apply_row_fill($pdf, $rowCount, $dataFill, $f1, $f2);

        $typ = strtolower($r['account_type'] ?? '');
        $rowColor = $dataFontColor;
        if ($dataMulticolor) {
            if ($typ === 'asset')       $rowColor = $colorAsset;
            elseif ($typ === 'liability') $rowColor = $colorLiab;
            elseif ($typ === 'equity')    $rowColor = $colorEquity;
            elseif ($typ === 'revenue' || $typ === 'income') $rowColor = $colorRevenue;
            elseif ($typ === 'expense')   $rowColor = $colorExpense;
        }

        $rc = hexToRgb($rowColor);
        $pdf->SetTextColor($rc['r'], $rc['g'], $rc['b']);

        $depth = intval($r['depth'] ?? 0);
        $indent = $dataHierarchy ? str_repeat('   ', $depth) : '';
        $acctName = $r['name'] ?? '';
        $acctType = ucfirst(strtolower($r['account_type'] ?? ''));
        $acctCode = $r['code'] ?? '';
        $debStr   = number_format($debVal, 2);
        $credStr  = number_format($credVal, 2);

        $pdf->SetX($x);
        foreach ($cols as $c) {
            $cellTxt = '';
            $align   = 'L';
            switch ($c['id']) {
                case 'acctType':
                    $cellTxt = $acctType;
                    break;
                case 'code':
                    $cellTxt = $acctCode;
                    break;
                case 'name':
                    $cellTxt = $indent . $acctName;
                    break;
                case 'debit':
                    $cellTxt = $debStr;
                    $align   = 'R';
                    break;
                case 'credit':
                    $cellTxt = $credStr;
                    $align   = 'R';
                    break;
            }
            if (isset($c['align']) && in_array($c['align'], ['L','R','C'], true)) {
                $align = $c['align'];
            }
            $pdf->Cell($c['width'], $rowHeight, $cellTxt, $tblBorder, 0, $align, true);
        }
        $pdf->Ln($rowHeight);

        $pdf->SetTextColor($dfc['r'], $dfc['g'], $dfc['b']);
    }

    $totalDebitSum  = 0;
    $totalCreditSum = 0;
    foreach ($flatRows as $r) {
        $totalDebitSum  += floatval($r['balance_debit']  ?? 0);
        $totalCreditSum += floatval($r['balance_credit'] ?? 0);
    }
    $tc = hexToRgb($colorTotals);
    $pdf->SetTextColor($tc['r'], $tc['g'], $tc['b']);
    $pdf->SetX($x);

    foreach ($cols as $c) {
        $cellTxt = '';
        $align   = 'L';
        switch ($c['id']) {
            case 'acctType':
                $cellTxt = '';
                break;
            case 'code':
                $cellTxt = '';
                break;
            case 'name':
                $cellTxt = 'Total';
                break;
            case 'debit':
                $align   = 'R';
                $cellTxt = number_format($totalDebitSum, 2);
                break;
            case 'credit':
                $align   = 'R';
                $cellTxt = number_format($totalCreditSum, 2);
                break;
        }
        if (isset($c['align']) && in_array($c['align'], ['L','R','C'], true)) {
            $align = $c['align'];
        }
        $pdf->Cell($c['width'], $rowHeight, $cellTxt, $tblBorder, 0, $align, true);
    }
    $pdf->Ln($rowHeight);
    $pdf->SetTextColor(0,0,0);
}

function buildTBAccountTree(array $accounts, $parent=null): array
{
    return pdf_build_account_tree($accounts, $parent, true);
}

function traverseTBTree(array $tree, array &$sortedList, $depth=0): void
{
    pdf_traverse_account_tree($tree, $sortedList, $depth, 'depth');
}

function tb_stamp_has_value_descendant(array &$tree): void
{
    foreach ($tree as &$node) {
        $descendantHasValue = false;
        if (!empty($node['children'])) {
            tb_stamp_has_value_descendant($node['children']);
            foreach ($node['children'] as $child) {
                $childSelfHasValue = (abs((float)($child['balance_debit'] ?? 0)) >= 0.00001)
                    || (abs((float)($child['balance_credit'] ?? 0)) >= 0.00001);
                if ($childSelfHasValue || !empty($child['has_value_descendant'])) {
                    $descendantHasValue = true;
                    break;
                }
            }
        }
        $node['has_value_descendant'] = $descendantHasValue;
    }
    unset($node);
}

function hexToRgb($hex)
{
    return pdf_hex_to_rgb($hex);
}
