<?php

require_once('components/auth.php');
if (!checkRole(['accounts'])) {
    die('Access denied.');
}

if (!checkRole(['accounts'])) {
    die('Access denied.');
}

if (!isset($_POST['layoutJSON'])) {
    die("No layout data received.");
}

$layoutData = json_decode($_POST['layoutJSON'], true);
if (!$layoutData) {
    die("Invalid layout JSON.");
}

require_once __DIR__ . '/render_pdf.php';
$pdf = build_report_pdf($pdo, $layoutData);
$pdf->Output('I', $pdf->PDFName);
exit;

?>