<?php
require_once(CORE_PATH . 'financial_reports.php');
require_once(CORE_PATH . 'vat_periods.php');
require_once __DIR__ . '/../_shared/pdf_color.php';
require_once __DIR__ . '/../_shared/pdf_scaffold.php';
require_once __DIR__ . '/../_shared/pdf_coalesce.php';

function renderVRTable($pdf, $element, $dialogData)
{
    global $pdo;
    el_sync_table_style_flat_to_nested($element);

    $h1FontFam   =       el_coalesce_nested($element, 'sections.0.fontFam',   'h1FontFam',   'Helvetica');
    $h1FontSty   =       el_coalesce_nested($element, 'sections.0.fontSty',   'h1FontSty',   'B');
    $h1FontSize  = floatval(el_coalesce_nested($element, 'sections.0.fontSize', 'h1FontSize', 16.0));
    $h1FontColor =       el_coalesce_nested($element, 'sections.0.fontColor', 'h1FontColor', '#000000');
    $h1Fill      = (bool)el_coalesce_nested($element, 'sections.0.fill',      'h1Fill',      true);
    $h1FillColor =       el_coalesce_nested($element, 'sections.0.fillColor', 'h1FillColor', '#FFFFFF');

    $borderShow  = (bool)el_coalesce_nested($element, 'border.show',  'borderShow',  true);
    $borderColor =       el_coalesce_nested($element, 'border.color', 'borderColor', '#000000');
    $borderWidth = floatval(el_coalesce_nested($element, 'border.width', 'borderWidth', 0.2));

    $hdrFontFam   =       el_coalesce_nested($element, 'headerStyle.fontFam',   'headerFontFam',   'Helvetica');
    $hdrFontSty   =       el_coalesce_nested($element, 'headerStyle.fontSty',   'headerFontSty',   'B');
    $hdrFontSize  = floatval(el_coalesce_nested($element, 'headerStyle.fontSize', 'headerFontSize', 10));
    $hdrFontColor =       el_coalesce_nested($element, 'headerStyle.fontColor', 'headerFontColor', '#000000');
    $hdrFill      = (bool)el_coalesce_nested($element, 'headerStyle.fill',      'headerFill',      true);
    $hdrFillColor =       el_coalesce_nested($element, 'headerStyle.fillColor',  'headerFillColor', '#E0E0E0');

    $dataFontFam   =       el_coalesce_nested($element, 'dataStyle.fontFam',   'dataFontFam',   'Helvetica');
    $dataFontSty   =       el_coalesce_nested($element, 'dataStyle.fontSty',   'dataFontSty',   '');
    $dataFontSize  = floatval(el_coalesce_nested($element, 'dataStyle.fontSize', 'dataFontSize', 9));
    $dataFontColor =       el_coalesce_nested($element, 'dataStyle.fontColor', 'dataFontColor', '#333333');
    $dataFill      =       el_coalesce_nested($element, 'dataStyle.fill',      'dataFill',      'stripe');
    $dataFillColor =       el_coalesce_nested($element, 'dataStyle.fillColor', 'dataFillColor', '#FFFFFF');
    $dataFillColor2=       el_coalesce_nested($element, 'dataStyle.fillColor2','dataFillColor2','#F7F7F7');

    $summaryOnly = isset($element['summaryOnly']) ? (bool)$element['summaryOnly'] : false;
    $x = isset($element['x']) ? floatval($element['x']) : 10;
    $y = isset($element['y']) ? floatval($element['y']) : 10;
    $w = isset($element['width']) ? floatval($element['width']) : 190;
    $h = isset($element['height'])? floatval($element['height']) : 150;

    $bc = hexToRgb($borderColor);
    $borderR = $bc['r'];
    $borderG = $bc['g'];
    $borderB = $bc['b'];

    $vatPeriodId = !empty($dialogData['vat_period_id']) ? (int)$dialogData['vat_period_id'] : 0;
    $startDate   = trim($dialogData['start_date'] ?? '');
    $endDate     = trim($dialogData['end_date']   ?? '');

    if ($vatPeriodId > 0) {
        $vp = getVATPeriod($pdo, $vatPeriodId);
        if ($vp) {
            $startDate = $vp['start_date'];
            $endDate   = $vp['end_date'];
        }
    }

    if ($element['summaryOnly']){
        $pdf->PDFName = 'VAT_Report_' . ($startDate ?: '...') . '_to_' . ($endDate ?: '...') . ' Summary.pdf';
    }else{
        $pdf->PDFName = 'VAT_Report_' . ($startDate ?: '...') . '_to_' . ($endDate ?: '...') . '.pdf';
    }

    if ($borderShow) {
        $pdf->SetLineWidth($borderWidth);
        $pdf->SetDrawColor($borderR, $borderG, $borderB);
    }
    $pdf->SetXY($x, $y);
    $pdf->SetLeftMargin($x);
    $pdf->SetRightMargin($pdf->GetPageWidth() - ($x + $w));

    $pdf->SetFont($h1FontFam, $h1FontSty, $h1FontSize);
    $h1rgb = hexToRgb($h1FontColor);
    $pdf->SetTextColor($h1rgb['r'],$h1rgb['g'],$h1rgb['b']);

    if (!$summaryOnly && !empty($startDate) && !empty($endDate)) {
        if ($h1Fill) {
            $hf = hexToRgb($h1FillColor);
            $pdf->SetFillColor($hf['r'],$hf['g'],$hf['b']);
            $pdf->Cell($w, 10, 'Transaction Listing by VAT Rate', 0, 1, 'C', true);
        } else {
            $pdf->Cell($w, 10, 'Transaction Listing by VAT Rate', 0, 1, 'C');
        }

        $grouped = fetchVATTransactionsByRate($pdo, $startDate, $endDate);
        foreach ($grouped as $rateId => $vatGroup) {
            $pdf->SetFont($h1FontFam, $h1FontSty, max($h1FontSize-1, 10));
            $label = $vatGroup['rate_name'] . ' (' . number_format($vatGroup['rate_value'],2) . '%)';
            if ($h1Fill) {
                $pdf->Cell($w, 8, $label, 0, 1, 'C', true);
            } else {
                $pdf->Cell($w, 8, $label, 0, 1, 'C');
            }

            pdf_apply_header_style($pdf, $hdrFontFam, $hdrFontSty, $hdrFontSize, $hdrFontColor, $hdrFillColor, $hdrFill);

            $colTotal = 190.0;
            $scale    = $w / $colTotal;
            $widths   = [35*$scale, 40*$scale, 40*$scale, 25*$scale, 50*$scale];
            $headerCols = ['Transaction Date','Debit Account','Credit Account','Amount','Description'];
            foreach ($headerCols as $i => $hcTitle) {
                $pdf->Cell($widths[$i], 6, $hcTitle, 1, 0, 'C', true);
            }
            $pdf->Ln(6);

            $fills = pdf_apply_data_style($pdf, $dataFontFam, $dataFontSty, $dataFontSize, $dataFontColor, $dataFillColor, $dataFillColor2);
            $f1 = $fills['f1'];
            $f2 = $fills['f2'];
            $dfc = $fills['text'];
            $rowCount=0;
            foreach ($vatGroup['transactions'] as $tx) {
                $rowCount++;
                pdf_apply_row_fill($pdf, $rowCount, $dataFill, $f1, $f2);
                $debitName  = $tx['debit_name']  ?: $tx['debit_account'];
                $creditName = $tx['credit_name'] ?: $tx['credit_account'];
                $pdf->Cell($widths[0], 6, $tx['transaction_date'], 1, 0, 'L', true);
                $pdf->Cell($widths[1], 6, $debitName,             1, 0, 'L', true);
                $pdf->Cell($widths[2], 6, $creditName,            1, 0, 'L', true);
                $pdf->Cell($widths[3], 6, number_format($tx['amount'],2), 1, 0, 'R', true);
                $pdf->Cell($widths[4], 6, $tx['description'],     1, 0, 'L', true);
                $pdf->Ln(6);
            }
            $pdf->Ln(4);
        }
        $pdf->SetXY($x, $pdf->GetY() + 5);
    }

    $vatReport = [];
    if (!empty($startDate) && !empty($endDate)) {
        $vatReport = generateVATReport($pdo, ($vatPeriodId>0 ? $vatPeriodId : null), $startDate, $endDate);
    }

    if (!empty($vatReport)) {
        $pdf->SetFont($h1FontFam, $h1FontSty, $h1FontSize);
        $pdf->SetTextColor($h1rgb['r'],$h1rgb['g'],$h1rgb['b']);
        if ($h1Fill) {
            $hf = hexToRgb($h1FillColor);
            $pdf->SetFillColor($hf['r'],$hf['g'],$hf['b']);
            $pdf->Cell($w, 10, 'VAT Report Results', 0, 1, 'C', true);
        } else {
            $pdf->Cell($w, 10, 'VAT Report Results', 0, 1, 'C');
        }

        $totalNetChange = 0;
        foreach ($vatReport as $row) {
            $totalNetChange += (float)$row['net_change'];
        }

        pdf_apply_header_style($pdf, $hdrFontFam, $hdrFontSty, $hdrFontSize, $hdrFontColor, $hdrFillColor, $hdrFill);

        $colTotal2 = 175.0;
        $scale2    = $w / $colTotal2;
        $fallbackCols = [
            ['id' => 'accountCode',  'label' => 'Account Code', 'width' => 25, 'field' => 'account_code'],
            ['id' => 'accountName',  'label' => 'Account Name', 'width' => 45, 'field' => 'account_name'],
            ['id' => 'accountType',  'label' => 'Account Type', 'width' => 30, 'field' => 'account_type'],
            ['id' => 'totalDebit',   'label' => 'Total Debit',  'width' => 25, 'field' => 'total_debit'],
            ['id' => 'totalCredit',  'label' => 'Total Credit', 'width' => 25, 'field' => 'total_credit'],
            ['id' => 'netChange',    'label' => 'Net Change',   'width' => 25, 'field' => 'net_change'],
        ];
        $driven = isset($element['columns']) && is_array($element['columns']) && count($element['columns']) > 0;
        $cols   = el_get_columns($element, $fallbackCols);
        $lineHeight = 7;
        foreach ($cols as $c) {
            $colW = $c['width'] * $scale2;
            $hdr  = $c['label'] ?? $c['header'] ?? '';
            $pdf->Cell($colW, $lineHeight, $hdr, 1, 0, 'C', true);
        }
        $pdf->Ln($lineHeight);

        $fills = pdf_apply_data_style($pdf, $dataFontFam, $dataFontSty, $dataFontSize, $dataFontColor, $dataFillColor, $dataFillColor2);
        $f1 = $fills['f1'];
        $f2 = $fills['f2'];
        $dfc = $fills['text'];
        $rowCount=0;
        foreach ($vatReport as $rw) {
            $rowCount++;
            pdf_apply_row_fill($pdf, $rowCount, $dataFill, $f1, $f2);
            foreach ($cols as $c) {
                $colW = $c['width'] * $scale2;
                $val  = $rw[$c['field']] ?? '';
                $align = 'L';
                if (in_array($c['field'], ['total_debit','total_credit','net_change'])) {
                    $val = number_format($val,2);
                    $align = 'R';
                }
                if (isset($c['align']) && in_array($c['align'], ['L','R','C'], true)) {
                    $align = $c['align'];
                }
                $pdf->Cell($colW, $lineHeight, $val, 1, 0, $align, true);
            }
            $pdf->Ln($lineHeight);
        }

        $pdf->SetFont($dataFontFam,'B',$dataFontSize+1);
        $netColIdx = -1;
        $netColW   = 0.0;
        $sumWidth  = 0.0;
        foreach ($cols as $i => $c) {
            $colW = $c['width'] * $scale2;
            $isNet = (isset($c['field']) && $c['field'] === 'net_change')
                  || (isset($c['id']) && $c['id'] === 'netChange');
            if ($isNet) {
                $netColIdx = $i;
                $netColW   = $colW;
            } else {
                $sumWidth += $colW;
            }
        }
        if ($netColIdx < 0) {
            $netColIdx = count($cols) - 1;
            $netColW   = $cols[$netColIdx]['width'] * $scale2;
            $sumWidth  = 0.0;
            for ($i = 0; $i < $netColIdx; $i++) {
                $sumWidth += $cols[$i]['width'] * $scale2;
            }
        }
        $pdf->Cell($sumWidth, $lineHeight, 'Total Net Change:', 1, 0, 'R');
        $pdf->Cell($netColW, $lineHeight, number_format($totalNetChange,2), 1, 0, 'R');
        $pdf->Ln($lineHeight);

        $remark = '';
        if ($totalNetChange > 0) {
            $remark = "Pay VAT of " . number_format($totalNetChange, 2);
        } elseif ($totalNetChange < 0) {
            $remark = "Refundable VAT of " . number_format(abs($totalNetChange), 2);
        } else {
            $remark = "No VAT payable or credit at this time.";
        }
        $pdf->Ln(3);
        $pdf->Cell($w, 8, $remark, 0, 1, 'C');
    }
}

function fetchVATTransactionsByRate(PDO $pdo, string $start, string $end): array
{
    $sql = "SELECT t.*, vr.rate_name, vr.rate_value,
            accD.name AS debit_name, accC.name AS credit_name
            FROM transactions t
            JOIN vat_rates vr ON t.vat_rates_id = vr.id
            LEFT JOIN accounts accD ON t.debit_account  = accD.code
            LEFT JOIN accounts accC ON t.credit_account = accC.code
            WHERE t.vat_rates_id != 0
            AND t.is_deleted = 0
            AND t.transaction_date BETWEEN :start AND :end
            ORDER BY t.transaction_date ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':start'=>$start, ':end'=>$end]);
    $results = [];
    while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
        $rateId = (int)$row['vat_rates_id'];
        if (!isset($results[$rateId])) {
            $results[$rateId] = [
                'rate_name' => $row['rate_name'],
                'rate_value'=> $row['rate_value'],
                'transactions'=> []
            ];
        }
        $results[$rateId]['transactions'][] = $row;
    }
    return $results;
}

if (!function_exists('hexToRgb')) {
    function hexToRgb($hex) {
        return pdf_hex_to_rgb($hex);
    }
}
?>
