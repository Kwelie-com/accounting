<?php
require_once(CORE_PATH . 'financial_reports.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once __DIR__ . '/../_shared/pdf_color.php';
require_once __DIR__ . '/../_shared/pdf_account_tree.php';
require_once __DIR__ . '/../_shared/pdf_scaffold.php';
require_once __DIR__ . '/../_shared/pdf_coalesce.php';

function buildAccountTreeIS(array $items, $parent=null)
{
    return pdf_build_account_tree($items, $parent, false);
}

function traverseAccountTreeIS(array $tree, array &$flat, int $depth=0)
{
    pdf_traverse_account_tree($tree, $flat, $depth, 'level');
}

function renderISTable($pdf, $element, $dialogData)
{
    global $pdo;
    el_sync_table_style_flat_to_nested($element);
    $tblBorderShow  =       el_coalesce_nested($element, 'border.show',  'borderShow',  true);
    $tblBorderColor =       el_coalesce_nested($element, 'border.color', 'borderColor', '#000000');
    $tblBorderWidth = (float)el_coalesce_nested($element, 'border.width', 'borderWidth', 0.2);
    $hdrFontFam   = el_coalesce_nested($element, 'headerStyle.fontFam',   'headerFontFam',   'Helvetica');
    $hdrFontSty   = el_coalesce_nested($element, 'headerStyle.fontSty',   'headerFontSty',   'B');
    $hdrFontSize  = (float)el_coalesce_nested($element, 'headerStyle.fontSize', 'headerFontSize', 10);
    $hdrFontColor = el_coalesce_nested($element, 'headerStyle.fontColor', 'headerFontColor', '#000000');
    $hdrFill      = el_coalesce_nested($element, 'headerStyle.fill',      'headerFill',      true);
    $hdrFillColor = el_coalesce_nested($element, 'headerStyle.fillColor',  'headerFillColor', '#E0E0E0');
    $dataFontFam   = el_coalesce_nested($element, 'dataStyle.fontFam',   'dataFontFam',   'Helvetica');
    $dataFontSty   = el_coalesce_nested($element, 'dataStyle.fontSty',   'dataFontSty',   '');
    $dataFontSize  = (float)el_coalesce_nested($element, 'dataStyle.fontSize', 'dataFontSize', 9);
    $dataFontColor = el_coalesce_nested($element, 'dataStyle.fontColor', 'dataFontColor', '#333333');
    $dataFill      = el_coalesce_nested($element, 'dataStyle.fill',      'dataFill',      'stripe');
    $dataFillColor  = el_coalesce_nested($element, 'dataStyle.fillColor',  'dataFillColor',  '#FFFFFF');
    $dataFillColor2 = el_coalesce_nested($element, 'dataStyle.fillColor2', 'dataFillColor2', '#F7F7F7');
    $hideNoBalance  = $element['hideNoBalance'] ?? false;
    $dataHierarchy  = $element['dataHierarchy'] ?? true;
    $dataMulticolor = $element['dataMulticolor'] ?? true;
    $colorRevenue = el_coalesce_nested($element, 'colors.revenue', 'colorRevenue', '#28a745');
    $colorExpense = el_coalesce_nested($element, 'colors.expense', 'colorExpense', '#dc3545');
    $colorTotals  = el_coalesce_nested($element, 'colors.totals',  'colorTotals',  '#000000');

    $x = (float)($element['x'] ?? 10);
    $y = (float)($element['y'] ?? 10);
    $w = (float)($element['width']  ?? 190);
    $h = (float)($element['height'] ?? 150);

    $bc = hexToRgbIS($tblBorderColor);
    $borderR = $bc['r'];
    $borderG = $bc['g'];
    $borderB = $bc['b'];

    $fpId      = $dialogData['financial_period_id'] ?? '';
    $startDate = $dialogData['start_date'] ?? '';
    $endDate   = $dialogData['end_date']   ?? '';

    if (!empty($fpId)) {
        $fp = getFinancialPeriod($pdo, (int)$fpId);
        if ($fp) {
            $startDate = $fp['start_date'];
            $endDate   = $fp['end_date'];
        }
    }
    if (empty($startDate)) $startDate = date('Y-01-01');
    if (empty($endDate)) $endDate = date('Y-m-d');

    $pdf->PDFName = 'Income_Statement_' . $startDate . '_to_' . $endDate . '.pdf';
    $rawIS = generateIncomeStatement($pdo, $startDate, $endDate);
    if (empty($rawIS)) {
        return;
    }

    $totalRevenue  = 0.0;
    $totalExpenses = 0.0;
    $tempList = [];
    foreach ($rawIS as $acct) {
        $t    = strtolower($acct['account_type'] ?? '');
        $amt  = (float)($acct['total_amount'] ?? 0);
        if (in_array($t, ['revenue', 'income'])) {
            $totalRevenue  += $amt;
            $group = 'R';
        } elseif ($t === 'expense') {
            $totalExpenses += $amt;
            $group = 'E';
        } else {
            continue;
        }
        $tempList[] = [
            'code'   => $acct['code'] ?? null,
            'parent' => $acct['parent'] ?? null,
            'group'  => $group,
            'name'   => $acct['name'] ?? '',
            'amount' => $amt
        ];
    }
    $netIncome = $totalRevenue - $totalExpenses;

    $rows = [];
    if ($dataHierarchy) {
        $builtTree = buildAccountTreeIS($tempList, null);
        traverseAccountTreeIS($builtTree, $rows, 0);
    } else {
        $rows = $tempList;
    }

    $rows[] = [ 'group'=>'T', 'name'=>'Total Revenue', 'amount'=>$totalRevenue ];
    $rows[] = [ 'group'=>'T', 'name'=>'Total Expenses', 'amount'=>$totalExpenses ];
    $rows[] = [ 'group'=>'T', 'name'=>'Net Income', 'amount'=>$netIncome ];

    pdf_setup_border($pdf, $tblBorderWidth, $borderR, $borderG, $borderB, $x, $y);

    $tblBorder = $tblBorderShow ? 1 : 0;
    pdf_apply_header_style($pdf, $hdrFontFam, $hdrFontSty, $hdrFontSize, $hdrFontColor, $hdrFillColor, $hdrFill);

    $rowHeight = 8;
    $amountColW = 40.0;
    $nameColW   = $w - $amountColW;
    if ($nameColW < 20) $nameColW = 20;

    $fallbackCols = [
        ['id' => 'name',   'label' => 'Account Name', 'width' => $nameColW],
        ['id' => 'amount', 'label' => 'Amount',       'width' => $amountColW],
    ];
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
            if ($remainderW < 20) {
                $remainderW = 20;
            }
            $cols[$remainderIdx]['width'] = $remainderW;
        }
    }

    $pdf->SetX($x);
    foreach ($cols as $c) {
        $pdf->Cell($c['width'], $rowHeight, $c['label'], $tblBorder, 0, 'C', $hdrFill);
    }
    $pdf->Ln($rowHeight);

    $fills = pdf_apply_data_style($pdf, $dataFontFam, $dataFontSty, $dataFontSize, $dataFontColor, $dataFillColor, $dataFillColor2);
    $f1 = $fills['f1'];
    $f2 = $fills['f2'];
    $dfc = $fills['text'];

    $lineCount = 0;
    foreach ($rows as $r) {
        if ($hideNoBalance && abs($r['amount']) < 0.0001 && $r['group'] !== 'T') {
            continue;
        }
        $lineCount++;
        pdf_apply_row_fill($pdf, $lineCount, $dataFill, $f1, $f2);

        $rowColor = $dataFontColor;
        if ($dataMulticolor) {
            if ($r['group'] === 'R') $rowColor = $colorRevenue;
            elseif ($r['group'] === 'E') $rowColor = $colorExpense;
            elseif ($r['group'] === 'T') $rowColor = $colorTotals;
        }
        $rc = hexToRgbIS($rowColor);
        $pdf->SetTextColor($rc['r'], $rc['g'], $rc['b']);

        $level = (int)($r['level'] ?? 0);
        $indentSpaces = $dataHierarchy ? str_repeat('  ', $level) : '';
        $displayName  = $indentSpaces . $r['name'];
        $amtStr = number_format($r['amount'], 2);

        $pdf->SetX($x);
        foreach ($cols as $c) {
            $cellTxt = '';
            $align   = 'L';
            switch ($c['id']) {
                case 'name':
                    $cellTxt = $displayName;
                    break;
                case 'amount':
                    $cellTxt = $amtStr;
                    $align   = 'R';
                    break;
            }
            if (isset($c['align']) && in_array($c['align'], ['L','R','C'], true)) {
                $align = $c['align'];
            }
            $pdf->Cell($c['width'], $rowHeight, $cellTxt, $tblBorder, 0, $align, true);
        }
        $pdf->Ln($rowHeight);
    }

    $pdf->SetTextColor(0,0,0);
}

function hexToRgbIS($hex) {
    return pdf_hex_to_rgb($hex);
}
