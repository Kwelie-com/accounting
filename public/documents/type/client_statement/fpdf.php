<?php
require_once(MODULES_PATH . 'Client/core_clients.php');
require_once __DIR__ . '/../_shared/pdf_color.php';

function hexToRgbClientStatementFpdfInternal($hex) {
    return pdf_hex_to_rgb($hex);
}

function formatCurrencyStatement($number, $symbol = '$') {
    return $symbol . number_format((float)$number, 2, '.', ',');
}

function renderClientStatement_Field($pdf, $element, $dataValue, $defaultPlaceholder = "Field") {
    $pdf->SetXY($element['x'], $element['y']);
    setFontAndColorStatementFpdf($pdf, $element);
    $cellProps = applyCellPropertiesStatementFpdf($pdf, $element);
    $textToRender = !empty($dataValue) ? $dataValue : ($element['value'] ?? $defaultPlaceholder);
    $pdf->Cell($element['width'], $element['height'], $textToRender, $cellProps['border'], 0, $element['align'] ?? 'L', $cellProps['fill']);
}

function renderClientStatement_MultiCellField($pdf, $element, $dataValue, $defaultPlaceholder = "Field") {
    $pdf->SetXY($element['x'], $element['y']);
    setFontAndColorStatementFpdf($pdf, $element);
    $cellProps = applyCellPropertiesStatementFpdf($pdf, $element);
    $lineHeight = $element['lineHeight'] ?? 5;
    $textToRender = !empty($dataValue) ? $dataValue : ($element['value'] ?? $defaultPlaceholder);
    $pdf->MultiCell($element['width'], $lineHeight, $textToRender, $cellProps['border'], $element['align'] ?? 'L', $cellProps['fill']);
}

function setFontAndColorStatementFpdf($pdf, $element, $defaultFontSize = 10, $defaultFontFamily = 'Helvetica', $defaultColor = '#000000', $defaultStyle = '') {
    $fontFamily = $element['fontFamily'] ?? $defaultFontFamily;
    $fontSize = $element['fontSize'] ?? $defaultFontSize;
    $fontStyle = $element['fontStyle'] ?? $defaultStyle;
    $textColorHex = $element['textColor'] ?? $defaultColor;
    $rgb = hexToRgbClientStatementFpdfInternal($textColorHex);
    $pdf->SetFont($fontFamily, $fontStyle, $fontSize);
    $pdf->SetTextColor($rgb['r'], $rgb['g'], $rgb['b']);
}

function applyCellPropertiesStatementFpdf($pdf, $element) {
    $borderStr = '';
    if(!empty($element['borderL'])) $borderStr .= 'L';
    if(!empty($element['borderT'])) $borderStr .= 'T';
    if(!empty($element['borderR'])) $borderStr .= 'R';
    if(!empty($element['borderB'])) $borderStr .= 'B';
    if (empty($borderStr)) $borderStr = 0;
    $pdf->SetLineWidth($element['lineWidth'] ?? 0.2);
    $drawColorHex = $element['drawColor'] ?? '#000000';
    $drawRgb = hexToRgbClientStatementFpdfInternal($drawColorHex);
    $pdf->SetDrawColor($drawRgb['r'], $drawRgb['g'], $drawRgb['b']);
    $fill = $element['fill'] ?? false;
    if ($fill) {
        $fillColorHex = $element['fillColor'] ?? '#FFFFFF';
        $fillRgb = hexToRgbClientStatementFpdfInternal($fillColorHex);
        $pdf->SetFillColor($fillRgb['r'], $fillRgb['g'], $fillRgb['b']);
    }
    return ['border' => $borderStr, 'fill' => $fill];
}

function renderClientStatement_ClientCode($pdf, $element, $dialogData) { global $pdo; $clientId = $dialogData['client_id'] ?? null; if (!$clientId) return; $client = getClient($pdo, (int)$clientId); if (!$client) return; renderClientStatement_Field($pdf, $element, $client['client_account_code'] ?? '', 'CODE-XXX'); }
function renderClientStatement_ClientName($pdf, $element, $dialogData) { global $pdo; $clientId = $dialogData['client_id'] ?? null; if (!$clientId) return; $client = getClient($pdo, (int)$clientId); if (!$client) return; renderClientStatement_Field($pdf, $element, $client['client_name'] ?? '', 'Client Name'); }
function renderClientStatement_ClientEmail($pdf, $element, $dialogData) { global $pdo; $clientId = $dialogData['client_id'] ?? null; if (!$clientId) return; $client = getClient($pdo, (int)$clientId); if (!$client) return; renderClientStatement_Field($pdf, $element, $client['email'] ?? '', 'email@example.com'); }
function renderClientStatement_ClientPhone($pdf, $element, $dialogData) { global $pdo; $clientId = $dialogData['client_id'] ?? null; if (!$clientId) return; $client = getClient($pdo, (int)$clientId); if (!$client) return; renderClientStatement_Field($pdf, $element, $client['phone'] ?? '', '(000) 000-0000'); }
function renderClientStatement_ClientInfo($pdf, $element, $dialogData) { global $pdo; $clientId = $dialogData['client_id'] ?? null; if (!$clientId) return; $client = getClient($pdo, (int)$clientId); if (!$client) return; renderClientStatement_MultiCellField($pdf, $element, $client['client_information'] ?? '', "Client Address\nCity, Postal Code"); }
function renderClientStatement_StatementDate($pdf, $element, $dialogData) { renderClientStatement_Field($pdf, $element, $dialogData['as_of_date'] ?? date('Y-m-d'), date('Y-m-d')); }

function renderClientStatement_TransactionsTable($pdf, $element, $dialogData) {
    global $pdo;
    $clientId = $dialogData['client_id'] ?? null;
    $asOfDate = $dialogData['as_of_date'] ?? date('Y-m-d');
    if (!$clientId) return;

    $statementData = getClientStatementData($pdo, (int)$clientId, $asOfDate);
    if (empty($statementData['transactions'])) return;

    $pdf->SetXY($element['x'], $element['y']);
    $hFont = $element['headerFontFamily'] ?? 'Helvetica'; $hSize = $element['headerFontSize'] ?? 9; $hStyle = $element['headerFontStyle'] ?? 'B';
    $hColor = hexToRgbClientStatementFpdfInternal($element['headerFontColor'] ?? '#FFFFFF');
    $hFill = hexToRgbClientStatementFpdfInternal($element['headerFillColor'] ?? '#444444');
    $dFont = $element['dataFontFamily'] ?? 'Helvetica'; $dSize = $element['dataFontSize'] ?? 8; $dStyle = '';
    $dColor = hexToRgbClientStatementFpdfInternal($element['dataFontColor'] ?? '#333333');
    $dFill2 = hexToRgbClientStatementFpdfInternal($element['dataFillColor2'] ?? '#F0F0F0');
    $showBorders = $element['showBorders'] ?? true;
    $currencySymbol = $element['currencySymbol'] ?? '$';
    $borderOpt = $showBorders ? 1 : 0;
    $borderColorHex = $element['borderColor'] ?? '#DDDDDD';
    $borderW = floatval($element['borderWidth'] ?? 0.2);
    $bc = hexToRgbClientStatementFpdfInternal($borderColorHex);
    $pdf->SetDrawColor($bc['r'], $bc['g'], $bc['b']);
    $pdf->SetLineWidth($borderW);

    $pdf->SetFont($hFont, $hStyle, $hSize);
    $pdf->SetTextColor($hColor['r'], $hColor['g'], $hColor['b']);
    $pdf->SetFillColor($hFill['r'], $hFill['g'], $hFill['b']);

    $w = $element['width'];
    $colWidths = [$w*0.15, $w*0.20, $w*0.35, $w*0.10, $w*0.10, $w*0.10];
    $headers = ["Date", "Reference", "Description", "Debit", "Credit", "Balance"];
    for($i=0; $i<count($headers); $i++) $pdf->Cell($colWidths[$i], 7, $headers[$i], 1, 0, 'C', true);
    $pdf->Ln();

    $pdf->SetFont($dFont, $dStyle, $dSize);
    $pdf->SetTextColor($dColor['r'], $dColor['g'], $dColor['b']);
    $fill = false;
    foreach ($statementData['transactions'] as $row) {
        $pdf->SetFillColor($fill ? $dFill2['r'] : 255, $fill ? $dFill2['g'] : 255, $fill ? $dFill2['b'] : 255);
        $pdf->SetX($element['x']);
        $pdf->Cell($colWidths[0], 6, $row['date'], $borderOpt, 0, 'L', true);
        $pdf->Cell($colWidths[1], 6, $row['reference'], $borderOpt, 0, 'L', true);
        $pdf->Cell($colWidths[2], 6, $row['description'], $borderOpt, 0, 'L', true);
        $pdf->Cell($colWidths[3], 6, $row['debit'] > 0 ? formatCurrencyStatement($row['debit'], $currencySymbol) : '', $borderOpt, 0, 'R', true);
        $pdf->Cell($colWidths[4], 6, $row['credit'] > 0 ? formatCurrencyStatement($row['credit'], $currencySymbol) : '', $borderOpt, 0, 'R', true);
        $pdf->Cell($colWidths[5], 6, formatCurrencyStatement($row['balance'], $currencySymbol), $borderOpt, 0, 'R', true);
        $pdf->Ln();
        $fill = !$fill;
    }
}

function renderClientStatement_AgingTable($pdf, $element, $dialogData) {
    global $pdo;
    $clientId = $dialogData['client_id'] ?? null;
    $asOfDate = $dialogData['as_of_date'] ?? date('Y-m-d');
    if (!$clientId) return;

    $statementData = getClientStatementData($pdo, (int)$clientId, $asOfDate);
    $aging = $statementData['aging'];

    $pdf->SetXY($element['x'], $element['y']);
    $font = $element['fontFamily'] ?? 'Helvetica';
    $size = $element['fontSize'] ?? 9;
    $hColor = hexToRgbClientStatementFpdfInternal($element['headerColor'] ?? '#000000');
    $vColor = hexToRgbClientStatementFpdfInternal($element['valueColor'] ?? '#000000');
    $hFill = hexToRgbClientStatementFpdfInternal($element['headerFillColor'] ?? '#0F5C46');
    $showBorders = $element['showBorders'] ?? true;
    $currencySymbol = $element['currencySymbol'] ?? '$';
    $borderOpt = $showBorders ? 'LTRB' : 0;
    $borderColorHex = $element['borderColor'] ?? '#DDDDDD';
    $borderW = floatval($element['borderWidth'] ?? 0.2);
    $bc = hexToRgbClientStatementFpdfInternal($borderColorHex);
    $pdf->SetDrawColor($bc['r'], $bc['g'], $bc['b']);
    $pdf->SetLineWidth($borderW);

    $w = $element['width'];
    $colWidth = $w / 6;

    $pdf->SetFont($font, 'B', $size);
    $pdf->SetTextColor($hColor['r'], $hColor['g'], $hColor['b']);
    $pdf->SetFillColor($hFill['r'], $hFill['g'], $hFill['b']);
    $headers = ["Current", "30 Days", "60 Days", "90 Days", "120+ Days", "Total Due"];
    foreach($headers as $header) $pdf->Cell($colWidth, 6, $header, $borderOpt, 0, 'C', true);
    $pdf->Ln();

    $pdf->SetFont($font, '', $size);
    $pdf->SetTextColor($vColor['r'], $vColor['g'], $vColor['b']);
    $pdf->SetX($element['x']);
    $pdf->Cell($colWidth, 6, formatCurrencyStatement($aging['current'], $currencySymbol), $borderOpt, 0, 'R');
    $pdf->Cell($colWidth, 6, formatCurrencyStatement($aging['30_days'], $currencySymbol), $borderOpt, 0, 'R');
    $pdf->Cell($colWidth, 6, formatCurrencyStatement($aging['60_days'], $currencySymbol), $borderOpt, 0, 'R');
    $pdf->Cell($colWidth, 6, formatCurrencyStatement($aging['90_days'], $currencySymbol), $borderOpt, 0, 'R');
    $pdf->Cell($colWidth, 6, formatCurrencyStatement($aging['120_plus_days'], $currencySymbol), $borderOpt, 0, 'R');
    $pdf->SetFont($font, 'B', $size);
    $pdf->Cell($colWidth, 6, formatCurrencyStatement($aging['total_due'], $currencySymbol), $borderOpt, 0, 'R');
    $pdf->Ln();
}
