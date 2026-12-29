<?php
require_once(CORE_PATH . 'financial_reports.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once __DIR__ . '/../_shared/pdf_color.php';
require_once __DIR__ . '/../_shared/pdf_account_tree.php';
require_once __DIR__ . '/../_shared/pdf_scaffold.php';
require_once __DIR__ . '/../_shared/pdf_coalesce.php';

function renderBSTable($pdf, $element, $dialogData)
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

    $dataFill       =       el_coalesce_nested($element, 'dataStyle.fill',       'dataFill',       'stripe');
    $dataFillColor  =       el_coalesce_nested($element, 'dataStyle.fillColor',  'dataFillColor',  '#ffffff');
    $dataFillColor2 =       el_coalesce_nested($element, 'dataStyle.fillColor2', 'dataFillColor2', '#f3f3f3');

    $dataHierarchy  = isset($element['dataHierarchy'])  ? (bool)$element['dataHierarchy']  : true;
    $dataMulticolor = isset($element['dataMulticolor']) ? (bool)$element['dataMulticolor'] : true;

    $colorAsset  = el_coalesce_nested($element, 'colors.asset',  'colorAsset',  '#26A269');
    $colorLiab   = el_coalesce_nested($element, 'colors.liab',   'colorLiab',   '#1A5FB4');
    $colorEquity = el_coalesce_nested($element, 'colors.equity', 'colorEquity', '#DC8ADD');
    $colorTotals = el_coalesce_nested($element, 'colors.totals', 'colorTotals', '#000000');

    $hideCode     = isset($element['hideCode'])     ? (bool)$element['hideCode']     : false;
    $hideAcctType = isset($element['hideAcctType']) ? (bool)$element['hideAcctType'] : false;
    $hideNoBalance= isset($element['hideNoBalance'])? (bool)$element['hideNoBalance'] : false;

    $x = isset($element['x']) ? floatval($element['x']) : 10;
    $y = isset($element['y']) ? floatval($element['y']) : 10;
    $w = isset($element['width']) ? floatval($element['width']) : 60;
    $h = isset($element['height'])? floatval($element['height']) : 50;

    $bc = hexToRgb($tblBorderColor);
    $borderR = $bc['r'];
    $borderG = $bc['g'];
    $borderB = $bc['b'];

    $asOfDate = !empty($dialogData['as_of_date']) ? $dialogData['as_of_date'] : date('Y-m-d');
    $pdf->PDFName = 'Balance Sheet '.$asOfDate.'.pdf';
    $rawBalanceSheet = generateBalanceSheet($pdo, $asOfDate);
    if (empty($rawBalanceSheet)) {
        return;
    }

    if (!empty($dialogData['financial_period_id'])) {
        $fpId = (int)$dialogData['financial_period_id'];
        $fp   = getFinancialPeriod($pdo, $fpId);
        if ($fp) {
            $isClosed = isFinancialPeriodClosed($pdo, $fpId);
            $incomeStmt = generateIncomeStatement($pdo, $fp['start_date'], $fp['end_date']);
            $totalRev=0;
            $totalExp=0;
            foreach ($incomeStmt as $acct) {
                $t = strtolower($acct['account_type']);
                if (in_array($t, ['revenue','income'])) {
                    $totalRev += (float)$acct['total_amount'];
                } elseif ($t==='expense') {
                    $totalExp += (float)$acct['total_amount'];
                }
            }
            $netIncome = $totalRev - $totalExp;
            $netName   = $isClosed ? 'Net Income' : 'Temporary Net Income';

            $foundNI = false;
            foreach ($rawBalanceSheet as &$rbs) {
                if (isset($rbs['code']) && $rbs['code']===NET_INCOME_ACC_CODE) {
                    $rbs['name']         = $netName;
                    $rbs['total_amount'] = $netIncome;
                    $foundNI = true;
                    break;
                }
            }
            unset($rbs);
            if (!$foundNI) {
                $rawBalanceSheet[] = [
                  'account_type'=>'Equity',
                  'code'        => NET_INCOME_ACC_CODE,
                  'name'        => $netName,
                  'parent'      => null,
                  'total_amount'=> $netIncome
                ];
            }
        }
    } else {
        $yearStart = date('Y-01-01', strtotime($asOfDate));
        $incomeStmt = generateIncomeStatement($pdo, $yearStart, $asOfDate);
        $totalRev=0;
        $totalExp=0;
        foreach ($incomeStmt as $acct) {
            $t = strtolower($acct['account_type']);
            if (in_array($t, ['revenue','income'])) $totalRev += (float)$acct['total_amount'];
            elseif ($t==='expense')                $totalExp += (float)$acct['total_amount'];
        }
        $netIncome = $totalRev - $totalExp;
        $netName   = 'Net Income (Temporary)';

        $foundNI = false;
        foreach ($rawBalanceSheet as &$rbs) {
            if (isset($rbs['code']) && $rbs['code']===NET_INCOME_ACC_CODE) {
                $rbs['name']         = $netName;
                $rbs['total_amount'] = $netIncome;
                $foundNI = true;
                break;
            }
        }
        unset($rbs);
        if (!$foundNI) {
            $rawBalanceSheet[] = [
              'account_type'=>'Equity',
              'code'        => NET_INCOME_ACC_CODE,
              'name'        => $netName,
              'parent'      => null,
              'total_amount'=> $netIncome
            ];
        }
    }

    $accountTree = buildAccountTree($rawBalanceSheet);
    $flatRows = [];
    traverseAccountTree($accountTree, $flatRows);

    $totals = ['asset'=>0.0, 'liability'=>0.0, 'equity'=>0.0];
    $processedAccounts = [];
    $currentType = null;

    foreach ($flatRows as $acct) {
        $type = strtolower($acct['account_type'] ?? '');
        if (in_array($type, ['asset','liability','equity'])) {
            if ($currentType !== $type) {
                if ($currentType !== null) {
                    $processedAccounts[] = [
                        'account_type'=>'Subtotal',
                        'type'=>'t',
                        'code'=>'',
                        'name'=>'Total '.ucfirst($currentType),
                        'total_amount'=>$totals[$currentType],
                        'row_class'=>'subtotal',
                        'depth'=>0
                    ];
                }
                $currentType = $type;
            }
            $totals[$type] += floatval($acct['total_amount'] ?? 0);
        }
        $processedAccounts[] = $acct;
    }
    if ($currentType !== null) {
        $processedAccounts[] = [
            'account_type'=>'Subtotal',
            'type'=>'t',
            'code'=>'',
            'name'=>'Total '.ucfirst($currentType),
            'total_amount'=>$totals[$currentType],
            'row_class'=>'subtotal',
            'depth'=>0
        ];
    }

    foreach ($processedAccounts as &$p) {
        $p['balance'] = $p['total_amount'] ?? 0.0;
    }
    unset($p);
    $rows = $processedAccounts;

    pdf_setup_border($pdf, $tblBorderWidth, $borderR, $borderG, $borderB, $x, $y);

    if ($tblBorderShow) {
        $pdf->Rect($x, $y, $w, $h, 'D');
    }
    $tblBorder = $tblBorderShow ? 1 : 0;
    $rowHeight = 8;

    $codeW     = 20.0;
    $acctTypeW = 25.0;
    $balanceW  = 25.0;

    $hasCode = !$hideCode;
    $hasAcctType = !$hideAcctType;

    $fixedTotal  = 0;
    if ($hasCode) {
        $fixedTotal += $codeW;
    }
    if ($hasAcctType) {
        $fixedTotal += $acctTypeW;
    }
    $fixedTotal += $balanceW;
    $nameW = $w - $fixedTotal;
    if ($nameW < 10) {
        $nameW = 10;
    }

    $fallbackCols = [];
    if ($hasCode) {
        $fallbackCols[] = ['id'=>'code','label'=>'Code','width'=>$codeW];
    }
    if ($hasAcctType) {
        $fallbackCols[] = ['id'=>'acctType','label'=>'Type','width'=>$acctTypeW];
    }
    $fallbackCols[] = ['id'=>'name','label'=>'Name','width'=>$nameW];
    $fallbackCols[] = ['id'=>'balance','label'=>'Balance','width'=>$balanceW];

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

    $colCount = count($cols);
    if ($colCount < 1) {
        return;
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

    $rowCount=0;
    foreach ($rows as $r) {
        if ($hideNoBalance && abs(floatval($r['balance']))<0.00001) {
            continue;
        }
        $rowCount++;

        pdf_apply_row_fill($pdf, $rowCount, $dataFill, $f1, $f2);

        $typ= strtolower($r['account_type'] ?? '');
        if (!empty($r['type']) && $r['type']==='t') {
            $rowColor = $colorTotals;
        } else {
            switch($typ){
                case 'asset':     $rowColor=$colorAsset;  break;
                case 'liability': $rowColor=$colorLiab;   break;
                case 'equity':    $rowColor=$colorEquity; break;
                case 'subtotal':  $rowColor=$colorTotals; break;
                default:          $rowColor=$dataFontColor; break;
            }
        }
        if (!$dataMulticolor) {
            $rowColor = $dataFontColor;
        }
        $rc=hexToRgb($rowColor);
        $pdf->SetTextColor($rc['r'],$rc['g'],$rc['b']);

        $depth=(int)($r['depth']??0);
        $indent = $dataHierarchy ? str_repeat('  ',$depth) : '';

        $displayCode = $r['code'] ?? '';
        $displayType = '';
        if (!empty($r['type']) && $r['type']==='t') {
            $displayType = 'SubTotal';
        } else {
            $displayType = strtoupper($r['account_type'] ?? '');
        }

        $displayName = $r['name'] ?? '';
        if (!$driven && $hideCode && $displayCode !== '') {
            $displayName = $displayCode.' '.$displayName;
            $displayCode = '';
        }
        if (!$driven && $hideAcctType) {
            $displayType = '';
        }
        $balStr= number_format(floatval($r['balance']),2);

        $pdf->SetX($x);
        foreach ($cols as $c) {
            $cellText='';
            $align='L';
            switch($c['id']){
                case 'code':
                    $cellText=$displayCode;
                    break;
                case 'acctType':
                    $cellText=$displayType;
                    break;
                case 'name':
                    $cellText=$indent.$displayName;
                    break;
                case 'balance':
                    $cellText=$balStr;
                    $align='R';
                    break;
            }
            if (isset($c['align']) && in_array($c['align'], ['L','R','C'], true)) {
                $align = $c['align'];
            }
            $pdf->Cell($c['width'], $rowHeight, $cellText, $tblBorder, 0, $align, true);
        }
        $pdf->Ln($rowHeight);
        $pdf->SetTextColor($dfc['r'],$dfc['g'],$dfc['b']);
    }

    $pdf->SetTextColor(0,0,0);
    $pdf->Ln(3);
}

function buildAccountTree(array $accounts, $parent=null): array {
    return pdf_build_account_tree($accounts, $parent, true);
}
function traverseAccountTree(array $tree, array &$sortedList, $depth=0): void {
    pdf_traverse_account_tree($tree, $sortedList, $depth, 'depth');
}
function hexToRgb($hex) {
    return pdf_hex_to_rgb($hex);
}
