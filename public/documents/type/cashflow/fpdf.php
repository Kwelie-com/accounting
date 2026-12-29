<?php
require_once(CORE_PATH . 'financial_reports.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once(CORE_PATH . 'accounts.php');
require_once __DIR__ . '/../_shared/pdf_color.php';
require_once __DIR__ . '/../_shared/pdf_scaffold.php';
require_once __DIR__ . '/../_shared/pdf_coalesce.php';

function cftableCoalesce(array $el, $camel, $lower, $default = null, $nested = null)
{
    if ($nested !== null) { $v = el_get_nested($el, $nested); if ($v !== null) return $v; }
    return $el[$camel] ?? $el[$lower] ?? $default;
}
function cftableNonEmpty(array $el, $camel, $lower, $default, $nested = null)
{
    if ($nested !== null) { $v = el_get_nested($el, $nested); if (!empty($v)) return $v; }
    if (!empty($el[$camel])) return $el[$camel];
    if (!empty($el[$lower])) return $el[$lower];
    return $default;
}
function cftableFloat(array $el, $camel, $lower, $default, $nested = null)
{
    if ($nested !== null) { $v = el_get_nested($el, $nested); if (isset($v)) return floatval($v); }
    if (isset($el[$camel])) return floatval($el[$camel]);
    if (isset($el[$lower])) return floatval($el[$lower]);
    return $default;
}
function cftableBool(array $el, $camel, $lower, $nested = null)
{
    if ($nested !== null) { $v = el_get_nested($el, $nested); if (!empty($v)) return true; }
    return !empty($el[$camel]) || !empty($el[$lower]);
}

function renderCFTable($pdf, $element, $dialogData)
{
    global $pdo;
    el_sync_table_style_flat_to_nested($element);

    $borderShow     = cftableBool($element, 'borderShow', 'bordershow', 'border.show');
    $borderColorHex = cftableNonEmpty($element, 'borderColor', 'bordercolor', '#000000', 'border.color');
    $borderWidth    = cftableFloat($element, 'borderWidth', 'borderwidth', 1.0, 'border.width');

    $headerFontFam  = cftableCoalesce($element, 'headerFontFam', 'headerfontfam', 'Courier', 'headerStyle.fontFam');
    $headerFontSty  = el_coalesce_nested($element, 'headerStyle.fontSty', 'headerFontSty', '');
    $headerFontSize = cftableFloat($element, 'headerFontSize', 'headerfontsize', 12, 'headerStyle.fontSize');
    $headerFontColor= cftableCoalesce($element, 'headerFontColor', 'headerfontcolor', '#000000', 'headerStyle.fontColor');
    $headerFill     = cftableBool($element, 'headerFill', 'headerfill', 'headerStyle.fill');
    $headerFillColor= cftableCoalesce($element, 'headerFillColor', 'headerfillcolor', '#cccccc', 'headerStyle.fillColor');

    $dataFontFam    = cftableCoalesce($element, 'dataFontFam', 'datafontfam', 'Courier', 'dataStyle.fontFam');
    $dataFontSty    = el_coalesce_nested($element, 'dataStyle.fontSty', 'dataFontSty', '');
    $dataFontSize   = cftableFloat($element, 'dataFontSize', 'datafontsize', 12, 'dataStyle.fontSize');
    $dataFontColor  = cftableCoalesce($element, 'dataFontColor', 'datafontcolor', '#000000', 'dataStyle.fontColor');
    $dataFill       = cftableCoalesce($element, 'dataFill', 'datafill', 'stripe', 'dataStyle.fill');
    $dataFillColor1 = cftableCoalesce($element, 'dataFillColor', 'datafillcolor', '#ffffff', 'dataStyle.fillColor');
    $dataFillColor2 = cftableCoalesce($element, 'dataFillColor2', 'datafillcolor2', '#f3f3f3', 'dataStyle.fillColor2');

    $x = isset($element['x']) ? floatval($element['x']) : 10;
    $y = isset($element['y']) ? floatval($element['y']) : 10;
    $w = isset($element['width'])  ? floatval($element['width'])  : 60;
    $h = isset($element['height']) ? floatval($element['height']) : 50;

    $bc = hexToRgb($borderColorHex);
    pdf_setup_border($pdf, $borderWidth, $bc['r'], $bc['g'], $bc['b'], $x, $y);

    if ($borderShow) {
        $pdf->Rect($x, $y, $w, $h, 'D');
    }

    $selectedPeriodId = isset($dialogData['financial_period_id']) ? (int)$dialogData['financial_period_id'] : 0;
    $startDate        = trim($dialogData['start_date'] ?? '');
    $endDate          = trim($dialogData['end_date']   ?? '');

    if ($selectedPeriodId > 0) {
        $fp = getFinancialPeriod($pdo, $selectedPeriodId);
        if ($fp) {
            $startDate = $fp['start_date'];
            $endDate   = $fp['end_date'];
        }
    }
    if (empty($startDate)) $startDate = date('Y-01-01');
    if (empty($endDate))   $endDate   = date('Y-m-d');

    $pdf->PDFName = 'CashFlowStatement_' . $startDate . '_to_' . $endDate . '.pdf';

    $statementData = generateCashFlowStatement($pdo, $startDate, $endDate);
    $flow = [
        'Operating Activities' => 0.0,
        'Investing Activities' => 0.0,
        'Financing Activities' => 0.0
    ];

    require_once(CORE_PATH . 'accounts.php');
    $acctList = listAccounts($pdo);
    $typesMap = [];
    foreach ($acctList as $ac) {
        $typesMap[$ac['code']] = strtolower($ac['account_type']);
    }

    $investingKeywords  = ['investment','fixed asset'];
    $financingKeywords  = ['liability','equity'];
    foreach ($statementData as $txn) {
        $amt = floatval($txn['amount']);
        $dt  = $typesMap[$txn['debit_account']]  ?? '';
        $ct  = $typesMap[$txn['credit_account']] ?? '';

        $isInvesting = false;
        $isFinancing = false;
        $isOperating = false;
        if (in_array($dt, $investingKeywords) || in_array($ct, $investingKeywords)) {
            $isInvesting = true;
        } elseif (in_array($dt, $financingKeywords) || in_array($ct, $financingKeywords)) {
            $isFinancing = true;
        } else {
            $isOperating = true;
        }

        if ($isOperating)  $flow['Operating Activities']  += $amt;
        if ($isInvesting)  $flow['Investing Activities']  += $amt;
        if ($isFinancing)  $flow['Financing Activities']  += $amt;
    }
    $netIncrease = $flow['Operating Activities'] + $flow['Investing Activities'] + $flow['Financing Activities'];

    $rows = [
        ['label' => 'Operating Activities',   'value' => $flow['Operating Activities']],
        ['label' => 'Investing Activities',   'value' => $flow['Investing Activities']],
        ['label' => 'Financing Activities',   'value' => $flow['Financing Activities']],
        ['label' => 'Net Increase in Cash',   'value' => $netIncrease]
    ];

    $col1W = 0.6 * $w;
    $col2W = 0.4 * $w;
    $rowHeight = 8;

    $fallbackCols = [
        ['id' => 'label',  'label' => 'Cash Flow Activities', 'width' => $col1W],
        ['id' => 'amount', 'label' => 'Amount',               'width' => $col2W],
    ];
    $driven = isset($element['columns']) && is_array($element['columns']) && count($element['columns']) > 0;
    $cols   = el_get_columns($element, $fallbackCols);
    if ($driven) {
        $scale = $w / 190.0;
        $fixedSum = 0.0;
        $remainderIdx = -1;
        foreach ($cols as $i => $c) {
            if (array_key_exists('width', $c) && $c['width'] === null) {
                $remainderIdx = $i;
            } else {
                $fixedSum += floatval($c['width'] ?? 0) * $scale;
            }
        }
        foreach ($cols as $i => $c) {
            if ($i === $remainderIdx) {
                $cols[$i]['width'] = $w - $fixedSum;
            } else {
                $cols[$i]['width'] = floatval($c['width']) * $scale;
            }
        }
    }

    pdf_apply_header_style($pdf, $headerFontFam, $headerFontSty, $headerFontSize, $headerFontColor, $headerFillColor, $headerFill);
    $pdf->SetXY($x, $y);
    $borderOpt = $borderShow ? 1 : 0;

    foreach ($cols as $c) {
        $pdf->Cell($c['width'], $rowHeight, $c['label'], $borderOpt, 0, 'C', $headerFill);
    }
    $pdf->Ln($rowHeight);

    $fills = pdf_apply_data_style($pdf, $dataFontFam, $dataFontSty, $dataFontSize, $dataFontColor, $dataFillColor1, $dataFillColor2);
    $f1 = $fills['f1'];
    $f2 = $fills['f2'];
    $dfc = $fills['text'];

    $rowIndex = 0;
    foreach ($rows as $r) {
        $rowIndex++;
        pdf_apply_row_fill($pdf, $rowIndex, $dataFill, $f1, $f2);

        $pdf->SetX($x);
        foreach ($cols as $c) {
            $cellTxt = '';
            $align   = 'L';
            switch ($c['id']) {
                case 'label':
                    $cellTxt = $r['label'];
                    break;
                case 'amount':
                    $cellTxt = number_format($r['value'], 2);
                    $align   = 'R';
                    break;
            }
            if (isset($c['align']) && in_array($c['align'], ['L','R','C'], true)) {
                $align = $c['align'];
            }
            $pdf->Cell($c['width'], $rowHeight, $cellTxt, $borderOpt, 0, $align, true);
        }
        $pdf->Ln($rowHeight);
    }

}

function hexToRgb($hex) {
    return pdf_hex_to_rgb($hex);
}

