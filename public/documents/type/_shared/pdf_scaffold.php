<?php
require_once __DIR__ . '/pdf_color.php';

if (!function_exists('pdf_setup_border')) {
    function pdf_setup_border($pdf, $width, $r, $g, $b, $x, $y) {
        $pdf->SetLineWidth($width);
        $pdf->SetDrawColor($r, $g, $b);
        $pdf->SetXY($x, $y);
    }
}

if (!function_exists('pdf_apply_header_style')) {
    function pdf_apply_header_style($pdf, $fam, $sty, $size, $textHex, $fillHex, $fill) {
        $pdf->SetFont($fam, $sty, $size);
        $tc = pdf_hex_to_rgb($textHex);
        $pdf->SetTextColor($tc['r'], $tc['g'], $tc['b']);
        if ($fill) {
            $fc = pdf_hex_to_rgb($fillHex);
            $pdf->SetFillColor($fc['r'], $fc['g'], $fc['b']);
        } else {
            $pdf->SetFillColor(255, 255, 255);
        }
    }
}

if (!function_exists('pdf_apply_data_style')) {
    function pdf_apply_data_style($pdf, $fam, $sty, $size, $textHex, $fill1Hex, $fill2Hex) {
        $pdf->SetFont($fam, $sty, $size);
        $dfc = pdf_hex_to_rgb($textHex);
        $pdf->SetTextColor($dfc['r'], $dfc['g'], $dfc['b']);
        return [
            'text' => $dfc,
            'f1'   => pdf_hex_to_rgb($fill1Hex),
            'f2'   => pdf_hex_to_rgb($fill2Hex),
        ];
    }
}

if (!function_exists('pdf_apply_row_fill')) {
    function pdf_apply_row_fill($pdf, $rowIndex, $mode, array $f1, array $f2) {
        if ($mode === 'solid') {
            $pdf->SetFillColor($f1['r'], $f1['g'], $f1['b']);
        } elseif ($mode === 'stripe') {
            if ($rowIndex % 2 === 1) {
                $pdf->SetFillColor($f1['r'], $f1['g'], $f1['b']);
            } else {
                $pdf->SetFillColor($f2['r'], $f2['g'], $f2['b']);
            }
        } else {
            $pdf->SetFillColor(255, 255, 255);
        }
    }
}