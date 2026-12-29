<?php
require_once(MODULES_PATH . 'Supplier/core_suppliers.php');
require_once __DIR__ . '/../_shared/pdf_color.php';

function hexToRgbGoodsReceiptFpdfInternal($hex) {
    return pdf_hex_to_rgb($hex);
}
function setFontAndColorGRFpdf($pdf, $element, $defaultFontSize = 10, $defaultFontFamily = 'Helvetica', $defaultColor = '#000000', $defaultStyle = '') {
$fontFamily = $element['fontFamily'] ?? $defaultFontFamily;
$fontSize = $element['fontSize'] ?? $defaultFontSize;
$fontStyle = $element['fontStyle'] ?? $defaultStyle;
$textColorHex = $element['textColor'] ?? $defaultColor;
$rgb = hexToRgbGoodsReceiptFpdfInternal($textColorHex);
$pdf->SetFont($fontFamily, $fontStyle, $fontSize);
$pdf->SetTextColor($rgb['r'], $rgb['g'], $rgb['b']);
}
function applyCellPropertiesGRFpdf($pdf, $element) {
$borderStr = '';
if(!empty($element['borderL'])) $borderStr .= 'L';
if(!empty($element['borderT'])) $borderStr .= 'T';
if(!empty($element['borderR'])) $borderStr .= 'R';
if(!empty($element['borderB'])) $borderStr .= 'B';
if (empty($borderStr)) $borderStr = 0;
$pdf->SetLineWidth($element['lineWidth'] ?? 0.2);
$drawColorHex = $element['drawColor'] ?? '#000000';
$drawRgb = hexToRgbGoodsReceiptFpdfInternal($drawColorHex);
$pdf->SetDrawColor($drawRgb['r'], $drawRgb['g'], $drawRgb['b']);
$fill = $element['fill'] ?? false;
if ($fill) {
$fillColorHex = $element['fillColor'] ?? '#FFFFFF';
$fillRgb = hexToRgbGoodsReceiptFpdfInternal($fillColorHex);
$pdf->SetFillColor($fillRgb['r'], $fillRgb['g'], $fillRgb['b']);
}
return ['border' => $borderStr, 'fill' => $fill];
}
function renderGoodsReceipt_Field($pdf, $element, $dataValue, $defaultPlaceholder = "Field") {
$pdf->SetXY($element['x'], $element['y']);
setFontAndColorGRFpdf($pdf, $element, $element['fontSize'] ?? 10, $element['fontFamily'] ?? 'Helvetica', $element['textColor'] ?? '#000000', $element['fontStyle'] ?? '');
$cellProps = applyCellPropertiesGRFpdf($pdf, $element);
$textToRender = !empty($dataValue) ? $dataValue : ($element['value'] ?? $defaultPlaceholder);
$pdf->Cell($element['width'], $element['height'], $textToRender, $cellProps['border'], 0, $element['align'] ?? 'L', $cellProps['fill']);
}
function renderGoodsReceipt_MultiCellField($pdf, $element, $dataValue, $defaultPlaceholder = "Field") {
$pdf->SetXY($element['x'], $element['y']);
setFontAndColorGRFpdf($pdf, $element, $element['fontSize'] ?? 9, $element['fontFamily'] ?? 'Helvetica', $element['textColor'] ?? '#000000', $element['fontStyle'] ?? '');
$cellProps = applyCellPropertiesGRFpdf($pdf, $element);
$lineHeight = $element['lineHeight'] ?? 5;
$textToRender = !empty($dataValue) ? $dataValue : ($element['value'] ?? $defaultPlaceholder);
$pdf->MultiCell($element['width'], $lineHeight, $textToRender, $cellProps['border'], $element['align'] ?? 'L', $cellProps['fill']);
}
function formatCurrencyGRFpdf($number, $element) {
$symbol = $element['currencySymbol'] ?? 'R';
$decimals = isset($element['currencyDecimals']) ? (int)$element['currencyDecimals'] : 2;
return $symbol . number_format((float)$number, $decimals, '.', ',');
}


function renderGoodsReceipt_SupplierCode($pdf, $element, $dialogData) { global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return; $gr = getGoodsReceipt($pdo, (int)$grId); if (!$gr) return; renderGoodsReceipt_Field($pdf, $element, $gr['supplier_account_code'] ?? '', 'CODE-XXX'); }
function renderGoodsReceipt_SupplierName($pdf, $element, $dialogData) { global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return; $gr = getGoodsReceipt($pdo, (int)$grId); if (!$gr) return; renderGoodsReceipt_Field($pdf, $element, $gr['supplier_name'] ?? '', 'Supplier Name'); }
function renderGoodsReceipt_SupplierEmail($pdf, $element, $dialogData) { global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return; $gr = getGoodsReceipt($pdo, (int)$grId); if (!$gr) return; renderGoodsReceipt_Field($pdf, $element, $gr['email'] ?? '', 'email@example.com'); }
function renderGoodsReceipt_SupplierPhone($pdf, $element, $dialogData) { global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return; $gr = getGoodsReceipt($pdo, (int)$grId); if (!$gr) return; renderGoodsReceipt_Field($pdf, $element, $gr['phone'] ?? '', '(000) 000-0000'); }
function renderGoodsReceipt_SupplierInfo($pdf, $element, $dialogData) { global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return; $gr = getGoodsReceipt($pdo, (int)$grId); if (!$gr) return; renderGoodsReceipt_MultiCellField($pdf, $element, $gr['supplier_information'] ?? '', "Supplier Address\nCity, Postal Code"); }
function renderGoodsReceipt_GRNumber($pdf, $element, $dialogData) { global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return; $gr = getGoodsReceipt($pdo, (int)$grId); if (!$gr) return; renderGoodsReceipt_Field($pdf, $element, $gr['gr_number'] ?? '', 'GR-XXXX'); }
function renderGoodsReceipt_PONumber($pdf, $element, $dialogData) { global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return; $gr = getGoodsReceipt($pdo, (int)$grId); if (!$gr || !isset($gr['request_number'])) return; renderGoodsReceipt_Field($pdf, $element, $gr['request_number'], 'PO No.'); }
function renderGoodsReceipt_AttentionName($pdf, $element, $dialogData) { global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return; $gr = getGoodsReceipt($pdo, (int)$grId); if (!$gr || !isset($gr['attention_name'])) return; renderGoodsReceipt_Field($pdf, $element, $gr['attention_name'], 'Attn: Full Name'); }
function renderGoodsReceipt_AttentionNumber($pdf, $element, $dialogData) { global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return; $gr = getGoodsReceipt($pdo, (int)$grId); if (!$gr || !isset($gr['attention_number'])) return; renderGoodsReceipt_Field($pdf, $element, $gr['attention_number'], 'Contact Number'); }
function renderGoodsReceipt_Date($pdf, $element, $dialogData) { global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return; $gr = getGoodsReceipt($pdo, (int)$grId); if (!$gr) return; renderGoodsReceipt_Field($pdf, $element, $gr['date'], date('Y-m-d')); }
function renderGoodsReceipt_ReceivedBy($pdf, $element, $dialogData) { global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return; $gr = getGoodsReceipt($pdo, (int)$grId); if (!$gr) return; renderGoodsReceipt_Field($pdf, $element, $gr['received_by'] ?? '', 'Received By'); }

function renderGoodsReceipt_DocType($pdf, $element, $dialogData) {
    global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return; $gr = getGoodsReceipt($pdo, (int)$grId); if (!$gr) return;
    $label = $element['labelGoodsReceipt'] ?? 'GOODS RECEIPT';
    renderGoodsReceipt_Field($pdf, $element, $label, 'GOODS RECEIPT');
}

function renderGoodsReceipt_Note($pdf, $element, $dialogData) {
    global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return; $gr = getGoodsReceipt($pdo, (int)$grId);
    if (!$gr || !isset($gr['notes'])) return;
    renderGoodsReceipt_MultiCellField($pdf, $element, $gr['notes'], 'Notes...');
}

function renderGoodsReceipt_ItemsTable($pdf, $element, $dialogData) {
    global $pdo;
    $grId = $dialogData['gr_id'] ?? null;
    if (!$grId) { $pdf->Cell($element['width'] ?? 180, 10, "No Goods Receipt ID", 1, 1, 'C'); return; }
    $gr = getGoodsReceipt($pdo, (int)$grId);
    if (!$gr || !isset($gr['items'])) { $pdf->Cell($element['width'] ?? 180, 10, "Goods Receipt #{$grId} or items not found.", 1, 1, 'C'); return; }

    $pdf->PDFName = 'GoodsReceipt_' . ($gr['gr_number'] ?? $grId) . '.pdf';
    $pdf->SetXY($element['x'], $element['y']);

    $hFont = $element['headerFontFamily'] ?? 'Helvetica'; $hSize = $element['headerFontSize'] ?? 9; $hStyle = $element['headerFontStyle'] ?? 'B';
    $hColorHex = $element['headerFontColor'] ?? '#FFFFFF'; $hFillHex = $element['headerFillColor'] ?? '#4F81BD'; $hFill = $element['headerFill'] ?? true;
    $dFont = $element['dataFontFamily'] ?? 'Helvetica'; $dSize = $element['dataFontSize'] ?? 8; $dStyle = $element['dataFontStyle'] ?? '';
    $dColorHex = $element['dataFontColor'] ?? '#000000';
    $dFillMode = $element['dataFill'] ?? 'stripe'; $dFill1Hex = $element['dataFillColor'] ?? '#FFFFFF'; $dFill2Hex = $element['dataFillColor2'] ?? '#DCE6F1';
    $lineH = $element['lineHeight'] ?? 7;
    $showBorders = $element['showBorders'] ?? true;
    $borderColorHex = $element['borderColor'] ?? '#DDDDDD';
    $borderW = $element['borderWidth'] ?? 0.2;
    $borderOpt = $showBorders ? 1 : 0;

    if ($showBorders) {
        $rgbBorder = hexToRgbGoodsReceiptFpdfInternal($borderColorHex);
        $pdf->SetDrawColor($rgbBorder['r'], $rgbBorder['g'], $rgbBorder['b']);
        $pdf->SetLineWidth($borderW);
    }

    $tableW = $element['width'] ?? 190;
    $colWidthsConfig = ['desc' => 80, 'qty' => 20, 'received' => 25, 'unit_price' => 30, 'line_total' => 35];
    $totalDefinedRatio = $colWidthsConfig['desc'] + $colWidthsConfig['qty'] + $colWidthsConfig['received'] + $colWidthsConfig['unit_price'] + $colWidthsConfig['line_total'];
    $scaleFactor = ($totalDefinedRatio > 0 && $tableW > 0) ? $tableW / $totalDefinedRatio : 1;
    $cw = [];
    $cw['desc'] = $colWidthsConfig['desc'] * $scaleFactor;
    $cw['qty'] = $colWidthsConfig['qty'] * $scaleFactor;
    $cw['received'] = $colWidthsConfig['received'] * $scaleFactor;
    $cw['unit_price'] = $colWidthsConfig['unit_price'] * $scaleFactor;
    $cw['line_total'] = $colWidthsConfig['line_total'] * $scaleFactor;

    $pdf->SetFont($hFont, $hStyle, $hSize);
    $hRGB = hexToRgbGoodsReceiptFpdfInternal($hColorHex); $pdf->SetTextColor($hRGB['r'], $hRGB['g'], $hRGB['b']);
    $hBgRGB = hexToRgbGoodsReceiptFpdfInternal($hFillHex); $pdf->SetFillColor($hBgRGB['r'], $hBgRGB['g'], $hBgRGB['b']);
    $pdf->Cell($cw['desc'], $lineH, $element['labelDesc'] ?? "Description", $borderOpt, 0, 'C', $hFill);
    $pdf->Cell($cw['qty'], $lineH, $element['labelQty'] ?? "Qty", $borderOpt, 0, 'C', $hFill);
    $pdf->Cell($cw['received'], $lineH, $element['labelReceived'] ?? "Received", $borderOpt, 0, 'C', $hFill);
    $pdf->Cell($cw['unit_price'], $lineH, $element['labelPrice'] ?? "Unit Price", $borderOpt, 0, 'C', $hFill);
    $pdf->Cell($cw['line_total'], $lineH, $element['labelLineTotal'] ?? "Total", $borderOpt, 1, 'C', $hFill);

    $pdf->SetFont($dFont, $dStyle, $dSize);
    $dRGB = hexToRgbGoodsReceiptFpdfInternal($dColorHex); $pdf->SetTextColor($dRGB['r'], $dRGB['g'], $dRGB['b']);
    $dFill1RGB = hexToRgbGoodsReceiptFpdfInternal($dFill1Hex); $dFill2RGB = hexToRgbGoodsReceiptFpdfInternal($dFill2Hex);
    $isStripe = 0;
    foreach ($gr['items'] as $item) {
        $isStripe = 1 - $isStripe;
        $currentFillCell = false;
        if ($dFillMode === 'solid') { $pdf->SetFillColor($dFill1RGB['r'], $dFill1RGB['g'], $dFill1RGB['b']); $currentFillCell = true; }
        else if ($dFillMode === 'stripe') { $pdf->SetFillColor($isStripe ? $dFill1RGB['r'] : $dFill2RGB['r'], $isStripe ? $dFill1RGB['g'] : $dFill2RGB['g'], $isStripe ? $dFill1RGB['b'] : $dFill2RGB['b']); $currentFillCell = true; }
        else { $pdf->SetFillColor(255,255,255); }

        $pdf->SetX($element['x']);
        $startY = $pdf->GetY();
        $pdf->MultiCell($cw['desc'], $lineH, $item['description'], $borderOpt, 'L', $currentFillCell);
        $heightOfDesc = $pdf->GetY() - $startY;
        $pdf->SetXY($element['x'] + $cw['desc'], $startY);
        $pdf->Cell($cw['qty'], $heightOfDesc, number_format($item['quantity'], 2), $borderOpt, 0, 'R', $currentFillCell);
        $pdf->Cell($cw['received'], $heightOfDesc, number_format($item['received_quantity'], 2), $borderOpt, 0, 'R', $currentFillCell);
        $pdf->Cell($cw['unit_price'], $heightOfDesc, formatCurrencyGRFpdf($item['unit_price'], $element), $borderOpt, 0, 'R', $currentFillCell);
        $pdf->Cell($cw['line_total'], $heightOfDesc, formatCurrencyGRFpdf($item['line_total'], $element), $borderOpt, 0, 'R', $currentFillCell);
        $pdf->SetY($startY + $heightOfDesc);
    }
}

function renderGoodsReceipt_TotalsTable($pdf, $element, $dialogData) {
    global $pdo; $grId = $dialogData['gr_id'] ?? null; if (!$grId) return;
    $gr = getGoodsReceipt($pdo, (int)$grId); if (!$gr || !isset($gr['items'])) return;

    $subtotal = 0;
    foreach ($gr['items'] as $item) {
        $subtotal += (float)($item['line_total'] ?? 0);
    }

    setFontAndColorGRFpdf($pdf, $element);
    $lineH = $element['lineHeight'] ?? 7;
    $showBorders = $element['showBorders'] ?? false;
    $borderOpt = $showBorders ? 1 : 0;
    if ($showBorders) {
        $rgbBorder = hexToRgbGoodsReceiptFpdfInternal($element['borderColor'] ?? '#000000');
        $pdf->SetDrawColor($rgbBorder['r'], $rgbBorder['g'], $rgbBorder['b']);
        $pdf->SetLineWidth($element['borderWidth'] ?? 0.2);
    }

    $labelW = $element['width'] * 0.65; $valueW = $element['width'] * 0.35;
    $currX = $element['x']; $currY = $element['y'];

    $pdf->SetXY($currX, $currY);
    $totalStyle = ($element['fontStyle'] ?? ''); if (!str_contains($totalStyle, 'B')) $totalStyle .= 'B';
    $pdf->SetFont($element['fontFamily'] ?? 'Helvetica', $totalStyle, $element['fontSize'] ?? 10);
    $pdf->Cell($labelW, $lineH, $element['labelTotal'] ?? "Total:", $borderOpt, 0, 'R');
    $pdf->Cell($valueW, $lineH, formatCurrencyGRFpdf($subtotal, $element), $borderOpt, 1, 'R');
}
?>