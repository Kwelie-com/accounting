<?php
require_once(MODULES_PATH . 'Client/core_clients.php');
require_once __DIR__ . '/../_shared/pdf_color.php';

function hexToRgbClientRequestFpdfInternal($hex) {
    return pdf_hex_to_rgb($hex);
}
function setFontAndColorFpdf($pdf, $element, $defaultFontSize = 10, $defaultFontFamily = 'Helvetica', $defaultColor = '#000000', $defaultStyle = '') {
$fontFamily = $element['fontFamily'] ?? $defaultFontFamily;
$fontSize = $element['fontSize'] ?? $defaultFontSize;
$fontStyle = $element['fontStyle'] ?? $defaultStyle;
$textColorHex = $element['textColor'] ?? $defaultColor;
if (!isset($element['textColor']) && isset($element['textR']) && isset($element['textG']) && isset($element['textB'])) {
$rgb = ['r' => $element['textR'], 'g' => $element['textG'], 'b' => $element['textB']];
} else {
$rgb = hexToRgbClientRequestFpdfInternal($textColorHex);
}
$pdf->SetFont($fontFamily, $fontStyle, $fontSize);
$pdf->SetTextColor($rgb['r'], $rgb['g'], $rgb['b']);
}
function applyCellPropertiesFpdf($pdf, $element) {
$borderStr = '';
if(!empty($element['borderL'])) $borderStr .= 'L';
if(!empty($element['borderT'])) $borderStr .= 'T';
if(!empty($element['borderR'])) $borderStr .= 'R';
if(!empty($element['borderB'])) $borderStr .= 'B';
if (empty($borderStr)) $borderStr = 0;
$pdf->SetLineWidth($element['lineWidth'] ?? 0.2);
$drawColorHex = $element['drawColor'] ?? '#000000';
if (!isset($element['drawColor']) && isset($element['r']) && isset($element['g']) && isset($element['b']) && !isset($element['textColor'])) {
$drawRgb = hexToRgbClientRequestFpdfInternal($drawColorHex);
} else {
$drawRgb = hexToRgbClientRequestFpdfInternal($drawColorHex);
}
$pdf->SetDrawColor($drawRgb['r'], $drawRgb['g'], $drawRgb['b']);
$fill = $element['fill'] ?? false;
if ($fill) {
$fillColorHex = $element['fillColor'] ?? '#FFFFFF';
if (!isset($element['fillColor']) && isset($element['fillR']) && isset($element['fillG']) && isset($element['fillB'])) {
$fillRgb = ['r' => $element['fillR'], 'g' => $element['fillG'], 'b' => $element['fillB']];
} else {
$fillRgb = hexToRgbClientRequestFpdfInternal($fillColorHex);
}
$pdf->SetFillColor($fillRgb['r'], $fillRgb['g'], $fillRgb['b']);
}
return ['border' => $borderStr, 'fill' => $fill];
}
function renderClientRequest_Field($pdf, $element, $dataValue, $defaultPlaceholder = "Field") {
$pdf->SetXY($element['x'], $element['y']);
setFontAndColorFpdf($pdf, $element,
$element['fontSize'] ?? 10,
$element['fontFamily'] ?? 'Helvetica',
$element['textColor'] ?? '#000000',
$element['fontStyle'] ?? ''
);
$cellProps = applyCellPropertiesFpdf($pdf, $element);
$textToRender = !empty($dataValue) ? $dataValue : ($element['value'] ?? $defaultPlaceholder);
$pdf->Cell($element['width'], $element['height'], $textToRender, $cellProps['border'], 0, $element['align'] ?? 'L', $cellProps['fill']);
}
function renderClientRequest_ClientInfo($pdf, $element, $dialogData) {
    global $pdo; $requestId = $dialogData['request_id'] ?? null; if (!$requestId) return; $request = getClientRequest($pdo, (int)$requestId);
    $clientInfoValue = $request['client_information'] ?? null;
    if (!$request || $clientInfoValue === null) {
        return;
    }
    $pdf->SetXY($element['x'], $element['y']);
    setFontAndColorFpdf($pdf, $element, $element['fontSize'] ?? 9, $element['fontFamily'] ?? 'Helvetica', $element['textColor'] ?? '#000000', $element['fontStyle'] ?? '');
    $cellProps = applyCellPropertiesFpdf($pdf, $element);
    $lineHeight = $element['lineHeight'] ?? 5;
    $pdf->MultiCell($element['width'], $lineHeight, $clientInfoValue, $cellProps['border'], $element['align'] ?? 'L', $cellProps['fill']);
}
function renderClientRequest_DocType($pdf, $element, $dialogData) {
global $pdo; $requestId = $dialogData['request_id'] ?? null; if (!$requestId) return; $request = getClientRequest($pdo, (int)$requestId); if (!$request) return;
$docType = $request['document_type'] ?? 'quote';
$label = '';
if ($docType === 'quote') $label = $element['labelQuote'] ?? 'QUOTE';
else if ($docType === 'estimate') $label = $element['labelEstimate'] ?? 'ESTIMATE';
else if ($docType === 'pro_forma') $label = $element['labelProForma'] ?? 'PRO FORMA INVOICE';
else $label = ucfirst(str_replace('_', ' ', $docType));
renderClientRequest_Field($pdf, $element, $label, 'DOCUMENT TYPE');
}
function renderClientRequest_ClientCode($pdf, $element, $dialogData) { global $pdo; $requestId = $dialogData['request_id'] ?? null; if (!$requestId) return; $request = getClientRequest($pdo, (int)$requestId); if (!$request) return; renderClientRequest_Field($pdf, $element, $request['client_account_code'] ?? '', 'CODE-XXX'); }
function renderClientRequest_ClientName($pdf, $element, $dialogData) { global $pdo; $requestId = $dialogData['request_id'] ?? null; if (!$requestId) return; $request = getClientRequest($pdo, (int)$requestId); if (!$request) return; renderClientRequest_Field($pdf, $element, $request['client_name'] ?? '', 'Client Name Placeholder'); }
function renderClientRequest_ClientEmail($pdf, $element, $dialogData) {
    global $pdo; $requestId = $dialogData['request_id'] ?? null; if (!$requestId) return; $request = getClientRequest($pdo, (int)$requestId);
    if (!$request || !isset($request['email'])) {
        return;
    }
    renderClientRequest_Field($pdf, $element, $request['email'], 'email@example.com');
}
function renderClientRequest_ClientPhone($pdf, $element, $dialogData) {
    global $pdo; $requestId = $dialogData['request_id'] ?? null; if (!$requestId) return; $request = getClientRequest($pdo, (int)$requestId);
    if (!$request || !isset($request['phone'])) {
        return;
    }
    renderClientRequest_Field($pdf, $element, $request['phone'], '(000) 000-0000');
}
function renderClientRequest_RequestNumber($pdf, $element, $dialogData) { global $pdo; $requestId = $dialogData['request_id'] ?? null; if (!$requestId) return; $request = getClientRequest($pdo, (int)$requestId); if (!$request) return; $displayNumber = $request['request_number'] . ($request['revision_number'] > 0 ? '_rev'.$request['revision_number'] : ''); renderClientRequest_Field($pdf, $element, $displayNumber, 'REQ-XXXX'); }
function renderClientRequest_AttentionName($pdf, $element, $dialogData) { global $pdo; $requestId = $dialogData['request_id'] ?? null; if (!$requestId) return; $request = getClientRequest($pdo, (int)$requestId); if (!$request || !isset($request['attention_name'])) return; renderClientRequest_Field($pdf, $element, $request['attention_name'], 'Attn: Full Name'); }
function renderClientRequest_AttentionNumber($pdf, $element, $dialogData) { global $pdo; $requestId = $dialogData['request_id'] ?? null; if (!$requestId) return; $request = getClientRequest($pdo, (int)$requestId); if (!$request || !isset($request['attention_number'])) return; renderClientRequest_Field($pdf, $element, $request['attention_number'], 'Contact Number'); }
function renderClientRequest_Date($pdf, $element, $dialogData) { global $pdo; $requestId = $dialogData['request_id'] ?? null; if (!$requestId) return; $request = getClientRequest($pdo, (int)$requestId); if (!$request) return; renderClientRequest_Field($pdf, $element, $request['date'], date('Y-m-d')); }
function formatCurrencyFpdf($number, $element) {
$symbol = $element['currencySymbol'] ?? '$';
$decimals = isset($element['currencyDecimals']) ? (int)$element['currencyDecimals'] : 2;
$decPoint = '.';
$thousandsSep = ',';
return $symbol . number_format((float)$number, $decimals, $decPoint, $thousandsSep);
}
function formatQtyFpdf($number, $element){
if(!empty($element['qtyForceInteger'])){
return number_format((float)$number, 0);
}
$decimals = isset($element['currencyDecimals']) ? (int)$element['currencyDecimals'] : 2;
return number_format((float)$number, $decimals);
}
function renderClientRequest_ItemsTable($pdf, $element, $dialogData) {
global $pdo;
$requestId = $dialogData['request_id'] ?? null;
if (!$requestId) { $pdf->Cell($element['width'] ?? 180, 10, "No Request ID", 1, 1, 'C'); return; }
$request = getClientRequest($pdo, (int)$requestId);
if (!$request || !isset($request['items'])) { $pdf->Cell($element['width'] ?? 180, 10, "Request #{$requestId} or items not found.", 1, 1, 'C'); return; }
$pdf->PDFName = ucfirst($request['document_type']).'_'.$request['request_number'].'.pdf';
$pdf->SetXY($element['x'], $element['y']);
$hFont = $element['headerFontFamily'] ?? 'Helvetica'; $hSize = $element['headerFontSize'] ?? 9; $hStyle = $element['headerFontStyle'] ?? 'B';
$hColorHex = $element['headerFontColor'] ?? '#000000'; $hFillHex = $element['headerFillColor'] ?? '#E0E0E0'; $hFill = $element['headerFill'] ?? true;
$dFont = $element['dataFontFamily'] ?? 'Helvetica'; $dSize = $element['dataFontSize'] ?? 8; $dStyle = $element['dataFontStyle'] ?? '';
$dColorHex = $element['dataFontColor'] ?? '#333333';
$dFillMode = $element['dataFill'] ?? 'stripe'; $dFill1Hex = $element['dataFillColor'] ?? '#FFFFFF'; $dFill2Hex = $element['dataFillColor2'] ?? '#F7F7F7';
$lineH = $element['lineHeight'] ?? 5;
$showVAT = $element['showVATColumn'] ?? true;
$showBorders = $element['showBorders'] ?? true;
$borderColorHex = $element['borderColor'] ?? '#000000';
$borderW = $element['borderWidth'] ?? 0.2;
$borderOpt = $showBorders ? 1 : 0;
if ($showBorders) {
$rgbBorder = hexToRgbClientRequestFpdfInternal($borderColorHex);
$pdf->SetDrawColor($rgbBorder['r'], $rgbBorder['g'], $rgbBorder['b']);
$pdf->SetLineWidth($borderW);
}
$defaultColWidths = ['desc' => 75, 'qty' => 15, 'unit_price' => 25, 'vat' => 25, 'line_total' => 30];
$colWidthsConfig = isset($element['colWidths']) && is_array($element['colWidths']) ? array_merge($defaultColWidths, $element['colWidths']) : $defaultColWidths;
$tableW = $element['width'] ?? 180;
$totalDefinedRatio = $colWidthsConfig['desc'] + $colWidthsConfig['qty'] + $colWidthsConfig['unit_price'] + ($showVAT ? $colWidthsConfig['vat'] : 0) + $colWidthsConfig['line_total'];
$scaleFactor = ($totalDefinedRatio > 0 && $tableW > 0) ? $tableW / $totalDefinedRatio : 1;
$cw = [];
$cw['desc'] = $colWidthsConfig['desc'] * $scaleFactor;
$cw['qty'] = $colWidthsConfig['qty'] * $scaleFactor;
$cw['unit_price'] = $colWidthsConfig['unit_price'] * $scaleFactor;
$cw['vat'] = $showVAT ? ($colWidthsConfig['vat'] * $scaleFactor) : 0;
$cw['line_total'] = $colWidthsConfig['line_total'] * $scaleFactor;
$lblDesc = $element['labelDesc'] ?? "Description";
$lblQty = $element['labelQty'] ?? "Qty";
$lblPrice = $element['labelPrice'] ?? "Unit Price";
$lblVAT = $element['labelVAT'] ?? "VAT";
$lblLineTotal = $element['labelLineTotal'] ?? "Line Total";
$pdf->SetFont($hFont, $hStyle, $hSize);
$hRGB = hexToRgbClientRequestFpdfInternal($hColorHex); $pdf->SetTextColor($hRGB['r'], $hRGB['g'], $hRGB['b']);
$hBgRGB = hexToRgbClientRequestFpdfInternal($hFillHex); $pdf->SetFillColor($hBgRGB['r'], $hBgRGB['g'], $hBgRGB['b']);
$pdf->Cell($cw['desc'], $lineH, $lblDesc, $borderOpt, 0, 'C', $hFill);
$pdf->Cell($cw['qty'], $lineH, $lblQty, $borderOpt, 0, 'C', $hFill);
$pdf->Cell($cw['unit_price'], $lineH, $lblPrice, $borderOpt, 0, 'C', $hFill);
if ($showVAT && $cw['vat'] > 0) $pdf->Cell($cw['vat'], $lineH, $lblVAT, $borderOpt, 0, 'C', $hFill);
$pdf->Cell($cw['line_total'], $lineH, $lblLineTotal, $borderOpt, 1, 'C', $hFill);
$pdf->SetFont($dFont, $dStyle, $dSize);
$dRGB = hexToRgbClientRequestFpdfInternal($dColorHex); $pdf->SetTextColor($dRGB['r'], $dRGB['g'], $dRGB['b']);
$dFill1RGB = hexToRgbClientRequestFpdfInternal($dFill1Hex); $dFill2RGB = hexToRgbClientRequestFpdfInternal($dFill2Hex);
$isStripe = 0;
foreach ($request['items'] as $item) {
$isStripe = 1 - $isStripe;
$currentFillCell = false;
if ($dFillMode === 'solid') { $pdf->SetFillColor($dFill1RGB['r'], $dFill1RGB['g'], $dFill1RGB['b']); $currentFillCell = true; }
else if ($dFillMode === 'stripe') { $pdf->SetFillColor($isStripe ? $dFill1RGB['r'] : $dFill2RGB['r'], $isStripe ? $dFill1RGB['g'] : $dFill2RGB['g'], $isStripe ? $dFill1RGB['b'] : $dFill2RGB['b']); $currentFillCell = true; }
else { $pdf->SetFillColor(255,255,255); }
$pdf->SetX($element['x']);
$currentY = $pdf->GetY(); $xPos = $element['x'];
$startX = $pdf->GetX();
$startY = $pdf->GetY();
$pdf->MultiCell($cw['desc'], $lineH, $item['description'], $borderOpt, 'L', $currentFillCell);
$heightOfDesc = $pdf->GetY() - $startY;
$pdf->SetXY($startX + $cw['desc'], $startY);
$pdf->Cell($cw['qty'], $heightOfDesc, formatQtyFpdf($item['quantity'], $element), $borderOpt, 0, 'R', $currentFillCell);
$pdf->Cell($cw['unit_price'], $heightOfDesc, formatCurrencyFpdf($item['unit_price'], $element), $borderOpt, 0, 'R', $currentFillCell);
if ($showVAT && $cw['vat'] > 0) $pdf->Cell($cw['vat'], $heightOfDesc, formatCurrencyFpdf($item['vat_amount'], $element), $borderOpt, 0, 'R', $currentFillCell);
$pdf->Cell($cw['line_total'], $heightOfDesc, formatCurrencyFpdf($item['line_total'], $element), $borderOpt, 0, 'R', $currentFillCell);
$pdf->SetY($startY + $heightOfDesc);
}
}
function renderClientRequest_TotalsTable($pdf, $element, $dialogData) {
global $pdo; $requestId = $dialogData['request_id'] ?? null; if (!$requestId) return;
$request = getClientRequest($pdo, (int)$requestId); if (!$request) return;
$fontFam = $element['fontFamily'] ?? 'Helvetica'; $fontSz = $element['fontSize'] ?? 9; $fontSty = $element['fontStyle'] ?? '';
$textColorHex = $element['textColor'] ?? '#000000';
setFontAndColorFpdf($pdf, $element, $fontSz, $fontFam, $textColorHex, $fontSty);
$lineH = $element['lineHeight'] ?? 5;
$showBorders = $element['showBorders'] ?? false;
$borderColorHex = $element['borderColor'] ?? '#000000';
$borderW = $element['borderWidth'] ?? 0.2;
$borderOpt = $showBorders ? 1 : 0;
if ($showBorders) {
$rgbBorder = hexToRgbClientRequestFpdfInternal($borderColorHex);
$pdf->SetDrawColor($rgbBorder['r'], $rgbBorder['g'], $rgbBorder['b']);
$pdf->SetLineWidth($borderW);
}
$labelW = $element['width'] * 0.65; $valueW = $element['width'] * 0.35;
$currX = $element['x']; $currY = $element['y'];
$lblSub = $element['labelSubtotal'] ?? "Subtotal:";
$lblVAT = $element['labelVatTotal'] ?? "VAT Total:";
$lblGrand = $element['labelGrandTotal'] ?? "GRAND TOTAL:";
$baseFontStyle = $fontSty;
$pdf->SetXY($currX, $currY);
$pdf->SetFont($fontFam, $baseFontStyle, $fontSz);
$pdf->Cell($labelW, $lineH, $lblSub, $borderOpt, 0, 'R');
$pdf->Cell($valueW, $lineH, formatCurrencyFpdf($request['total_amount'], $element), $borderOpt, 1, 'R');
$currY += $lineH;
$pdf->SetXY($currX, $currY);
$pdf->Cell($labelW, $lineH, $lblVAT, $borderOpt, 0, 'R');
$pdf->Cell($valueW, $lineH, formatCurrencyFpdf($request['vat_total'], $element), $borderOpt, 1, 'R');
$currY += $lineH;
$pdf->SetXY($currX, $currY);
$grandTotalStyle = $baseFontStyle; if (!str_contains($grandTotalStyle, 'B')) $grandTotalStyle .= 'B';
$pdf->SetFont($fontFam, $grandTotalStyle, $fontSz);
$pdf->Cell($labelW, $lineH, $lblGrand, $borderOpt, 0, 'R');
$pdf->Cell($valueW, $lineH, formatCurrencyFpdf($request['grand_total'], $element), $borderOpt, 1, 'R');
}
function renderClientRequest_Note($pdf, $element, $dialogData) {
    global $pdo;
    $requestId = $dialogData['request_id'] ?? null;
    if (!$requestId) return;
    $request = getClientRequest($pdo, (int)$requestId);
    if (!$request || !isset($request['notes'])) {
        return;
    }
    $pdf->SetXY($element['x'], $element['y']);
    setFontAndColorFpdf($pdf, $element,
        $element['fontSize'] ?? 9,
        $element['fontFamily'] ?? 'Helvetica',
        $element['textColor'] ?? '#000000',
        $element['fontStyle'] ?? ''
    );
    $cellProps = applyCellPropertiesFpdf($pdf, $element);
    $lineHeight = $element['lineHeight'] ?? 5;
    $textToRender = !empty($request['notes']) ? $request['notes'] : ($element['value'] ?? 'Notes Placeholder');
    $pdf->MultiCell($element['width'], $lineHeight, $textToRender, $cellProps['border'], $element['align'] ?? 'L', $cellProps['fill']);
}
?>
