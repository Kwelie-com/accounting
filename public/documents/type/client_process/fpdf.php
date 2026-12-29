<?php
require_once(MODULES_PATH . 'Client/core_clients.php');
require_once __DIR__ . '/../_shared/pdf_color.php';

function hexToRgbClientProcessFpdfInternal($hex) {
    return pdf_hex_to_rgb($hex);
}
function setFontAndColorProcessFpdf($pdf, $element, $defaultFontSize = 10, $defaultFontFamily = 'Helvetica', $defaultColor = '#000000', $defaultStyle = '') {
$fontFamily = $element['fontFamily'] ?? $defaultFontFamily;
$fontSize = $element['fontSize'] ?? $defaultFontSize;
$fontStyle = $element['fontStyle'] ?? $defaultStyle;
$textColorHex = $element['textColor'] ?? $defaultColor;
$rgb = hexToRgbClientProcessFpdfInternal($textColorHex);
$pdf->SetFont($fontFamily, $fontStyle, $fontSize);
$pdf->SetTextColor($rgb['r'], $rgb['g'], $rgb['b']);
}
function applyCellPropertiesProcessFpdf($pdf, $element) {
$borderStr = '';
if(!empty($element['borderL'])) $borderStr .= 'L';
if(!empty($element['borderT'])) $borderStr .= 'T';
if(!empty($element['borderR'])) $borderStr .= 'R';
if(!empty($element['borderB'])) $borderStr .= 'B';
if (empty($borderStr)) $borderStr = 0;
$pdf->SetLineWidth($element['lineWidth'] ?? 0.2);
$drawColorHex = $element['drawColor'] ?? '#000000';
$drawRgb = hexToRgbClientProcessFpdfInternal($drawColorHex);
$pdf->SetDrawColor($drawRgb['r'], $drawRgb['g'], $drawRgb['b']);
$fill = $element['fill'] ?? false;
if ($fill) {
$fillColorHex = $element['fillColor'] ?? '#FFFFFF';
$fillRgb = hexToRgbClientProcessFpdfInternal($fillColorHex);
$pdf->SetFillColor($fillRgb['r'], $fillRgb['g'], $fillRgb['b']);
}
return ['border' => $borderStr, 'fill' => $fill];
}
function renderClientProcess_Field($pdf, $element, $dataValue, $defaultPlaceholder = "Field") {
$pdf->SetXY($element['x'], $element['y']);
setFontAndColorProcessFpdf($pdf, $element, $element['fontSize'] ?? 10, $element['fontFamily'] ?? 'Helvetica', $element['textColor'] ?? '#000000', $element['fontStyle'] ?? '');
$cellProps = applyCellPropertiesProcessFpdf($pdf, $element);
$textToRender = !empty($dataValue) ? $dataValue : ($element['value'] ?? $defaultPlaceholder);
$pdf->Cell($element['width'], $element['height'], $textToRender, $cellProps['border'], 0, $element['align'] ?? 'L', $cellProps['fill']);
}
function renderClientProcess_ClientInfo($pdf, $element, $dialogData) {
global $pdo; $processId = $dialogData['process_id'] ?? null; if (!$processId) return; $process = getClientProcess($pdo, (int)$processId);
$clientInfoValue = $process['client_information'] ?? null;
if (!$process || $clientInfoValue === null) return;
$pdf->SetXY($element['x'], $element['y']);
setFontAndColorProcessFpdf($pdf, $element, $element['fontSize'] ?? 9, $element['fontFamily'] ?? 'Helvetica', $element['textColor'] ?? '#000000', $element['fontStyle'] ?? '');
$cellProps = applyCellPropertiesProcessFpdf($pdf, $element);
$lineHeight = $element['lineHeight'] ?? 5;
$pdf->MultiCell($element['width'], $lineHeight, $clientInfoValue, $cellProps['border'], $element['align'] ?? 'L', $cellProps['fill']);
}
function renderClientProcess_DocType($pdf, $element, $dialogData) {
global $pdo; $processId = $dialogData['process_id'] ?? null; if (!$processId) return; $process = getClientProcess($pdo, (int)$processId); if (!$process) return;
$docType = $process['document_type'] ?? 'job_card';
$label = '';
if ($docType === 'job_card') $label = $element['labelJobCard'] ?? 'JOB CARD';
else if ($docType === 'delivery_note') $label = $element['labelDeliveryNote'] ?? 'DELIVERY NOTE';
else $label = ucfirst(str_replace('_', ' ', $docType));
renderClientProcess_Field($pdf, $element, $label, 'DOCUMENT TYPE');
}
function renderClientProcess_ClientCode($pdf, $element, $dialogData) { global $pdo; $processId = $dialogData['process_id'] ?? null; if (!$processId) return; $process = getClientProcess($pdo, (int)$processId); if (!$process) return; renderClientProcess_Field($pdf, $element, $process['client_account_code'] ?? '', 'CODE-XXX'); }
function renderClientProcess_ClientName($pdf, $element, $dialogData) { global $pdo; $processId = $dialogData['process_id'] ?? null; if (!$processId) return; $process = getClientProcess($pdo, (int)$processId); if (!$process) return; renderClientProcess_Field($pdf, $element, $process['client_name'] ?? '', 'Client Name Placeholder'); }
function renderClientProcess_ClientEmail($pdf, $element, $dialogData) { global $pdo; $processId = $dialogData['process_id'] ?? null; if (!$processId) return; $process = getClientProcess($pdo, (int)$processId); if (!$process || !isset($process['email'])) return; renderClientProcess_Field($pdf, $element, $process['email'], 'email@example.com'); }
function renderClientProcess_ClientPhone($pdf, $element, $dialogData) { global $pdo; $processId = $dialogData['process_id'] ?? null; if (!$processId) return; $process = getClientProcess($pdo, (int)$processId); if (!$process || !isset($process['phone'])) return; renderClientProcess_Field($pdf, $element, $process['phone'], '(000) 000-0000'); }
function renderClientProcess_ProcessNumber($pdf, $element, $dialogData) { global $pdo; $processId = $dialogData['process_id'] ?? null; if (!$processId) return; $process = getClientProcess($pdo, (int)$processId); if (!$process) return; renderClientProcess_Field($pdf, $element, $process['process_number'], 'PROC-XXXX'); }
function renderClientProcess_OrderNumber($pdf, $element, $dialogData) { global $pdo; $processId = $dialogData['process_id'] ?? null; if (!$processId) return; $process = getClientProcess($pdo, (int)$processId); if (!$process || !isset($process['order_number'])) return; renderClientProcess_Field($pdf, $element, $process['order_number'], 'Order No.'); }
function renderClientProcess_SupplierNumber($pdf, $element, $dialogData) { global $pdo; $processId = $dialogData['process_id'] ?? null; if (!$processId) return; $process = getClientProcess($pdo, (int)$processId); if (!$process || !isset($process['supplier_number'])) return; renderClientProcess_Field($pdf, $element, $process['supplier_number'], 'Supplier No.'); }
function renderClientProcess_AttentionName($pdf, $element, $dialogData) { global $pdo; $processId = $dialogData['process_id'] ?? null; if (!$processId) return; $process = getClientProcess($pdo, (int)$processId); if (!$process || !isset($process['attention_name'])) return; renderClientProcess_Field($pdf, $element, $process['attention_name'], 'Attn: Full Name'); }
function renderClientProcess_AttentionNumber($pdf, $element, $dialogData) { global $pdo; $processId = $dialogData['process_id'] ?? null; if (!$processId) return; $process = getClientProcess($pdo, (int)$processId); if (!$process || !isset($process['attention_number'])) return; renderClientProcess_Field($pdf, $element, $process['attention_number'], 'Contact Number'); }
function renderClientProcess_Date($pdf, $element, $dialogData) { global $pdo; $processId = $dialogData['process_id'] ?? null; if (!$processId) return; $process = getClientProcess($pdo, (int)$processId); if (!$process) return; renderClientProcess_Field($pdf, $element, $process['date'], date('Y-m-d')); }
function renderClientProcess_Note($pdf, $element, $dialogData) {
global $pdo; $processId = $dialogData['process_id'] ?? null; if (!$processId) return; $process = getClientProcess($pdo, (int)$processId);
if (!$process || !isset($process['notes'])) return;
$pdf->SetXY($element['x'], $element['y']);
setFontAndColorProcessFpdf($pdf, $element, $element['fontSize'] ?? 9, $element['fontFamily'] ?? 'Helvetica', $element['textColor'] ?? '#000000', $element['fontStyle'] ?? '');
$cellProps = applyCellPropertiesProcessFpdf($pdf, $element);
$lineHeight = $element['lineHeight'] ?? 5;
$textToRender = !empty($process['notes']) ? $process['notes'] : ($element['value'] ?? 'Notes Placeholder');
$pdf->MultiCell($element['width'], $lineHeight, $textToRender, $cellProps['border'], $element['align'] ?? 'L', $cellProps['fill']);
}
?>
