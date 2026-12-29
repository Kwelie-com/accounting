<?php
require_once __DIR__ . '/pdf_placeholders.php';
require_once __DIR__ . '/pdf_coalesce.php';

if (!function_exists('pdf_apply_text_element_style')) {
    function pdf_apply_text_element_style($pdf, $el, $mode, $nb = '{nb}') {
        $x    = (float)($el['x'] ?? 0);
        $y    = (float)($el['y'] ?? 0);
        $fFam = $el['fontFamily'] ?? 'Helvetica';
        $fSty = $el['fontStyle']  ?? '';
        $fSize = (float)($el['fontSize'] ?? 12);
        $pdf->SetFont($fFam, $fSty, $fSize);

        if ($mode === 'text') {
            [$tr, $tg, $tb] = el_coalesce_rgb_triplet($el, 'color');
            $pdf->SetTextColor($tr, $tg, $tb);
            $pdf->SetXY($x, $y);
            $txt = pdf_substitute_placeholders($el['value'] ?? '(no text)', $pdf->PageNo(), $nb);
            return ['txt' => $txt];
        }

        $w   = (float)($el['width'] ?? 0);
        $height = $el['height'] ?? null;
        $borderSides = '';
        if (!empty(el_coalesce_nested($el, 'border.left',   'borderLeft')))   $borderSides .= 'L';
        if (!empty(el_coalesce_nested($el, 'border.top',    'borderTop')))    $borderSides .= 'T';
        if (!empty(el_coalesce_nested($el, 'border.right',  'borderRight')))  $borderSides .= 'R';
        if (!empty(el_coalesce_nested($el, 'border.bottom', 'borderBottom'))) $borderSides .= 'B';
        $align = $el['align'] ?? 'L';
        $fill  = el_coalesce_fill_enabled($el);
        $lw = (float)el_coalesce_nested($el, 'border.width', 'lineWidth', 0.2);
        [$dr, $dg, $db] = el_coalesce_rgb_triplet($el, 'border.color', 'color');
        [$fr, $fg, $fb] = el_coalesce_fill_color($el);
        [$tr, $tg, $tb] = el_coalesce_rgb_triplet($el, 'textColor', null, 'textR', 'textG', 'textB');
        $txt = pdf_substitute_placeholders($el['value'] ?? '', $pdf->PageNo(), $nb);

        $pdf->SetLineWidth($lw);
        $pdf->SetDrawColor($dr, $dg, $db);
        $pdf->SetFillColor($fr, $fg, $fb);
        $pdf->SetTextColor($tr, $tg, $tb);
        $pdf->SetXY($x, $y);

        if ($mode === 'cell') {
            return [
                'w' => $w, 'h' => ($height !== null ? (float)$height : 0.0),
                'ln' => (int)($el['ln'] ?? 0),
                'txt' => $txt, 'borderSides' => $borderSides, 'align' => $align, 'fill' => $fill,
            ];
        }
        return [
            'w' => $w, 'lineHeight' => ($height !== null ? (float)$height : 5.0),
            'txt' => $txt, 'borderSides' => $borderSides, 'align' => $align, 'fill' => $fill,
        ];
    }
}