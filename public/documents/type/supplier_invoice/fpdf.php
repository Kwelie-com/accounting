<?php
require_once(MODULES_PATH . 'Supplier/core_suppliers.php');
require_once __DIR__ . '/../_shared/pdf_color.php';

function hexToRgbSupplierInvoiceFpdfInternal($hex) {
    return pdf_hex_to_rgb($hex);
}

function setFontAndColorInvoiceFpdf($pdf, $element, $defaultFontSize = 10, $defaultFontFamily = 'Helvetica', $defaultColor = '#000000', $defaultStyle = '') {
    $fontFamily = $element['fontFamily'] ?? $defaultFontFamily;
    $fontSize = $element['fontSize'] ?? $defaultFontSize;
    $fontStyle = $element['fontStyle'] ?? $defaultStyle;
    $textColorHex = $element['textColor'] ?? $defaultColor;
    $rgb = hexToRgbSupplierInvoiceFpdfInternal($textColorHex);
    $pdf->SetFont($fontFamily, $fontStyle, $fontSize);
    $pdf->SetTextColor($rgb['r'], $rgb['g'], $rgb['b']);
}

function applyCellPropertiesInvoiceFpdf($pdf, $element) {
    $borderStr = '';
    if(!empty($element['borderL'])) $borderStr .= 'L';
    if(!empty($element['borderT'])) $borderStr .= 'T';
    if(!empty($element['borderR'])) $borderStr .= 'R';
    if(!empty($element['borderB'])) $borderStr .= 'B';
    if (empty($borderStr)) $borderStr = 0;
    $pdf->SetLineWidth($element['lineWidth'] ?? 0.2);
    $drawColorHex = $element['drawColor'] ?? '#000000';
    $drawRgb = hexToRgbSupplierInvoiceFpdfInternal($drawColorHex);
    $pdf->SetDrawColor($drawRgb['r'], $drawRgb['g'], $drawRgb['b']);
    $fill = $element['fill'] ?? false;
    if ($fill) {
        $fillColorHex = $element['fillColor'] ?? '#FFFFFF';
        $fillRgb = hexToRgbSupplierInvoiceFpdfInternal($fillColorHex);
        $pdf->SetFillColor($fillRgb['r'], $fillRgb['g'], $fillRgb['b']);
    }
    return ['border' => $borderStr, 'fill' => $fill];
}

function renderSupplierInvoice_Field($pdf, $element, $dataValue, $defaultPlaceholder = "Field") {
    $pdf->SetXY($element['x'], $element['y']);
    setFontAndColorInvoiceFpdf($pdf, $element);
    $cellProps = applyCellPropertiesInvoiceFpdf($pdf, $element);
    $textToRender = !empty($dataValue) ? $dataValue : ($element['value'] ?? $defaultPlaceholder);
    $pdf->Cell($element['width'], $element['height'], $textToRender, $cellProps['border'], 0, $element['align'] ?? 'L', $cellProps['fill']);
}

function renderSupplierInvoice_MultiCellField($pdf, $element, $dataValue, $defaultPlaceholder = "Field") {
    $pdf->SetXY($element['x'], $element['y']);
    setFontAndColorInvoiceFpdf($pdf, $element);
    $cellProps = applyCellPropertiesInvoiceFpdf($pdf, $element);
    $lineHeight = $element['lineHeight'] ?? 5;
    $textToRender = !empty($dataValue) ? $dataValue : ($element['value'] ?? $defaultPlaceholder);
    $pdf->MultiCell($element['width'], $lineHeight, $textToRender, $cellProps['border'], $element['align'] ?? 'L', $cellProps['fill']);
}

function formatCurrencyInvoiceFpdf($number, $element) {
    $symbol = $element['currencySymbol'] ?? 'R';
    $decimals = isset($element['currencyDecimals']) ? (int)$element['currencyDecimals'] : 2;
    return $symbol . number_format((float)$number, $decimals, '.', ',');
}


function renderSupplierInvoice_SupplierCode($pdf, $element, $dialogData) { global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return; $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return; renderSupplierInvoice_Field($pdf, $element, $invoice['supplier_account_code'] ?? '', 'CODE-XXX'); }
function renderSupplierInvoice_SupplierName($pdf, $element, $dialogData) { global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return; $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return; renderSupplierInvoice_Field($pdf, $element, $invoice['supplier_name'] ?? '', 'Supplier Name'); }
function renderSupplierInvoice_SupplierEmail($pdf, $element, $dialogData) { global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return; $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return; renderSupplierInvoice_Field($pdf, $element, $invoice['email'] ?? '', 'email@example.com'); }
function renderSupplierInvoice_SupplierPhone($pdf, $element, $dialogData) { global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return; $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return; renderSupplierInvoice_Field($pdf, $element, $invoice['phone'] ?? '', '(000) 000-0000'); }
function renderSupplierInvoice_SupplierInfo($pdf, $element, $dialogData) { global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return; $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return; renderSupplierInvoice_MultiCellField($pdf, $element, $invoice['supplier_information'] ?? '', "Supplier Address\nCity, Postal Code"); }
function renderSupplierInvoice_InvoiceNumber($pdf, $element, $dialogData) { global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return; $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return; renderSupplierInvoice_Field($pdf, $element, $invoice['bill_number'], 'BILL-00001'); }
function renderSupplierInvoice_PONumber($pdf, $element, $dialogData) { global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return; $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return; renderSupplierInvoice_Field($pdf, $element, $invoice['po_number'] ?? '', 'PO-00001'); }
function renderSupplierInvoice_SupplierInvoiceRef($pdf, $element, $dialogData) { global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return; $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return; renderSupplierInvoice_Field($pdf, $element, $invoice['supplier_invoice_ref'] ?? '', 'SUP-INC-001'); }
function renderSupplierInvoice_Date($pdf, $element, $dialogData) { global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return; $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return; renderSupplierInvoice_Field($pdf, $element, $invoice['date'], date('Y-m-d')); }
function renderSupplierInvoice_DueDate($pdf, $element, $dialogData) { global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return; $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return; renderSupplierInvoice_Field($pdf, $element, $invoice['due_date'] ?? '', date('Y-m-d')); }
function renderSupplierInvoice_AttentionName($pdf, $element, $dialogData) { global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return; $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return; renderSupplierInvoice_Field($pdf, $element, $invoice['attention_name'] ?? '', 'Attn: Full Name'); }
function renderSupplierInvoice_AttentionNumber($pdf, $element, $dialogData) { global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return; $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return; renderSupplierInvoice_Field($pdf, $element, $invoice['attention_number'] ?? '', 'Contact Number'); }
function renderSupplierInvoice_Note($pdf, $element, $dialogData) { global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return; $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return; renderSupplierInvoice_MultiCellField($pdf, $element, $invoice['notes'] ?? '', 'Thank you for your business!'); }

function renderSupplierInvoice_DocType($pdf, $element, $dialogData) {
    global $pdo;
    $docId = $dialogData['bill_id'] ?? null;
    $docType = $dialogData['document_type'] ?? 'invoice';
    if (!$docId) return;

    $label = '';
    if ($docType === 'credit_note') {
        $label = $element['labelCreditNote'] ?? 'CREDIT NOTE';
    } else {
        $label = $element['labelInvoice'] ?? 'SUPPLIER INVOICE';
    }

    renderSupplierInvoice_Field($pdf, $element, $label, 'DOCUMENT');
}

function renderSupplierInvoice_ItemsTable($pdf, $element, $dialogData) {
    global $pdo;
    $invoiceId = $dialogData['bill_id'] ?? null;
    if (!$invoiceId) { $pdf->Cell($element['width'] ?? 180, 10, "No Invoice ID", 1, 1, 'C'); return; }
    $invoice = getSupplierInvoice($pdo, (int)$invoiceId);
    if (!$invoice || !isset($invoice['items'])) { $pdf->Cell($element['width'] ?? 180, 10, "Invoice #{$invoiceId} or items not found.", 1, 1, 'C'); return; }

    $pdf->PDFName = 'Invoice_'.$invoice['bill_number'].'.pdf';
    $pdf->SetXY($element['x'], $element['y']);

    $hFont = $element['headerFontFamily'] ?? 'Helvetica'; $hSize = $element['headerFontSize'] ?? 9; $hStyle = $element['headerFontStyle'] ?? 'B';
    $hColorHex = $element['headerFontColor'] ?? '#FFFFFF'; $hFillHex = $element['headerFillColor'] ?? '#4F81BD'; $hFill = $element['headerFill'] ?? true;
    $dFont = $element['dataFontFamily'] ?? 'Helvetica'; $dSize = $element['dataFontSize'] ?? 8; $dStyle = $element['dataFontStyle'] ?? '';
    $dColorHex = $element['dataFontColor'] ?? '#000000';
    $dFillMode = $element['dataFill'] ?? 'stripe'; $dFill1Hex = $element['dataFillColor'] ?? '#FFFFFF'; $dFill2Hex = $element['dataFillColor2'] ?? '#DCE6F1';
    $lineH = $element['lineHeight'] ?? 7;
    $showVAT = $element['showVATColumn'] ?? true;
    $showBorders = $element['showBorders'] ?? true;
    $borderColorHex = $element['borderColor'] ?? '#DDDDDD';
    $borderW = $element['borderWidth'] ?? 0.2;
    $borderOpt = $showBorders ? 1 : 0;

    if ($showBorders) {
        $rgbBorder = hexToRgbSupplierInvoiceFpdfInternal($borderColorHex);
        $pdf->SetDrawColor($rgbBorder['r'], $rgbBorder['g'], $rgbBorder['b']);
        $pdf->SetLineWidth($borderW);
    }

    $tableW = $element['width'] ?? 190;
    $colWidthsConfig = ['desc' => 85, 'qty' => 20, 'unit_price' => 30, 'vat' => 25, 'line_total' => 30];
    $totalDefinedRatio = $colWidthsConfig['desc'] + $colWidthsConfig['qty'] + $colWidthsConfig['unit_price'] + ($showVAT ? $colWidthsConfig['vat'] : 0) + $colWidthsConfig['line_total'];
    $scaleFactor = ($totalDefinedRatio > 0 && $tableW > 0) ? $tableW / $totalDefinedRatio : 1;
    $cw = [];
    $cw['desc'] = $colWidthsConfig['desc'] * $scaleFactor;
    $cw['qty'] = $colWidthsConfig['qty'] * $scaleFactor;
    $cw['unit_price'] = $colWidthsConfig['unit_price'] * $scaleFactor;
    $cw['vat'] = $showVAT ? ($colWidthsConfig['vat'] * $scaleFactor) : 0;
    $cw['line_total'] = $colWidthsConfig['line_total'] * $scaleFactor;

    $pdf->SetFont($hFont, $hStyle, $hSize);
    $hRGB = hexToRgbSupplierInvoiceFpdfInternal($hColorHex); $pdf->SetTextColor($hRGB['r'], $hRGB['g'], $hRGB['b']);
    $hBgRGB = hexToRgbSupplierInvoiceFpdfInternal($hFillHex); $pdf->SetFillColor($hBgRGB['r'], $hBgRGB['g'], $hBgRGB['b']);
    $pdf->Cell($cw['desc'], $lineH, $element['labelDesc'] ?? "Description", $borderOpt, 0, 'C', $hFill);
    $pdf->Cell($cw['qty'], $lineH, $element['labelQty'] ?? "Qty", $borderOpt, 0, 'C', $hFill);
    $pdf->Cell($cw['unit_price'], $lineH, $element['labelPrice'] ?? "Unit Price", $borderOpt, 0, 'C', $hFill);
    if ($showVAT && $cw['vat'] > 0) $pdf->Cell($cw['vat'], $lineH, $element['labelVAT'] ?? "VAT", $borderOpt, 0, 'C', $hFill);
    $pdf->Cell($cw['line_total'], $lineH, $element['labelLineTotal'] ?? "Total", $borderOpt, 1, 'C', $hFill);

    $pdf->SetFont($dFont, $dStyle, $dSize);
    $dRGB = hexToRgbSupplierInvoiceFpdfInternal($dColorHex); $pdf->SetTextColor($dRGB['r'], $dRGB['g'], $dRGB['b']);
    $dFill1RGB = hexToRgbSupplierInvoiceFpdfInternal($dFill1Hex); $dFill2RGB = hexToRgbSupplierInvoiceFpdfInternal($dFill2Hex);
    $isStripe = 0;
    foreach ($invoice['items'] as $item) {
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
        $pdf->Cell($cw['unit_price'], $heightOfDesc, formatCurrencyInvoiceFpdf($item['unit_price'], $element), $borderOpt, 0, 'R', $currentFillCell);
        if ($showVAT && $cw['vat'] > 0) $pdf->Cell($cw['vat'], $heightOfDesc, formatCurrencyInvoiceFpdf($item['vat_amount'], $element), $borderOpt, 0, 'R', $currentFillCell);
        $pdf->Cell($cw['line_total'], $heightOfDesc, formatCurrencyInvoiceFpdf($item['line_total'], $element), $borderOpt, 0, 'R', $currentFillCell);
        $pdf->SetY($startY + $heightOfDesc);
    }
}

function renderSupplierInvoice_TotalsTable($pdf, $element, $dialogData) {
    global $pdo; $invoiceId = $dialogData['bill_id'] ?? null; if (!$invoiceId) return;
    $invoice = getSupplierInvoice($pdo, (int)$invoiceId); if (!$invoice) return;

    setFontAndColorInvoiceFpdf($pdf, $element);
    $lineH = $element['lineHeight'] ?? 7;
    $showBorders = $element['showBorders'] ?? false;
    $borderOpt = $showBorders ? 1 : 0;
    if ($showBorders) {
        $rgbBorder = hexToRgbSupplierInvoiceFpdfInternal($element['borderColor'] ?? '#000000');
        $pdf->SetDrawColor($rgbBorder['r'], $rgbBorder['g'], $rgbBorder['b']);
        $pdf->SetLineWidth($element['borderWidth'] ?? 0.2);
    }

    $labelW = $element['width'] * 0.65; $valueW = $element['width'] * 0.35;
    $currX = $element['x']; $currY = $element['y'];

    $pdf->SetXY($currX, $currY);
    $pdf->SetFont($element['fontFamily'] ?? 'Helvetica', $element['fontStyle'] ?? '', $element['fontSize'] ?? 10);
    $pdf->Cell($labelW, $lineH, $element['labelSubtotal'] ?? "Subtotal:", $borderOpt, 0, 'R');
    $pdf->Cell($valueW, $lineH, formatCurrencyInvoiceFpdf($invoice['sub_total'], $element), $borderOpt, 1, 'R');
    $currY += $lineH;

    $pdf->SetXY($currX, $currY);
    $pdf->Cell($labelW, $lineH, $element['labelVatTotal'] ?? "VAT Total:", $borderOpt, 0, 'R');
    $pdf->Cell($valueW, $lineH, formatCurrencyInvoiceFpdf($invoice['vat_total'], $element), $borderOpt, 1, 'R');
    $currY += $lineH;

    $pdf->SetXY($currX, $currY);
    $grandTotalStyle = ($element['fontStyle'] ?? ''); if (!str_contains($grandTotalStyle, 'B')) $grandTotalStyle .= 'B';
    $pdf->SetFont($element['fontFamily'] ?? 'Helvetica', $grandTotalStyle, $element['fontSize'] ?? 10);
    $pdf->Cell($labelW, $lineH, $element['labelGrandTotal'] ?? "GRAND TOTAL:", $borderOpt, 0, 'R');
    $pdf->Cell($valueW, $lineH, formatCurrencyInvoiceFpdf($invoice['grand_total'], $element), $borderOpt, 1, 'R');
}
?>
