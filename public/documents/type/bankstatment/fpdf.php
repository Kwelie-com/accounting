<?php
require_once(CORE_PATH . 'accounts.php');
require_once(CORE_PATH . 'transactions.php');
require_once(CORE_PATH . 'financial_periods.php');
require_once __DIR__ . '/../_shared/pdf_color.php';

function renderBSRTable($pdf, $element, $dialogData)
{
    global $pdo;

    $borderShow   = !empty($element['borderShow']);
    $borderColor  = $element['borderColor'] ?? '#000000';
    $borderWidth  = floatval($element['borderWidth'] ?? 1.0);

    $hdrFam       = $element['headerFontFam']   ?? 'Courier';
    $hdrSty       = $element['headerFontSty']   ?? '';
    $hdrSize      = floatval($element['headerFontSize'] ?? 12);
    $hdrColor     = $element['headerFontColor'] ?? '#000000';
    $hdrFill      = !empty($element['headerFill']);
    $hdrFillColor = $element['headerFillColor'] ?? '#cccccc';

    $dataFam      = $element['dataFontFam']     ?? 'Courier';
    $dataSty      = $element['dataFontSty']     ?? '';
    $dataSize     = floatval($element['dataFontSize'] ?? 12);
    $dataColor    = $element['dataFontColor']   ?? '#000000';
    $dataFill     = $element['dataFill']        ?? 'stripe';
    $dataFillC1   = $element['dataFillColor']   ?? '#ffffff';
    $dataFillC2   = $element['dataFillColor2']  ?? '#f3f3f3';

    $x  = floatval($element['x'] ?? 10);
    $y  = floatval($element['y'] ?? 10);
    $w  = floatval($element['width']  ?? 60);
    $h  = floatval($element['height'] ?? 50);


    $bankAccount = $dialogData['bank_account'] ?? '';
    $fpId        = $dialogData['financial_period_id'] ?? '';
    $startDate   = trim($dialogData['start_date'] ?? '');
    $endDate     = trim($dialogData['end_date']   ?? '');
    if ($fpId) {
        $fp = getFinancialPeriod($pdo, (int)$fpId);
        if ($fp) {
            $startDate = $fp['start_date'];
            $endDate   = $fp['end_date'];
        }
    }
    if (!$startDate) $startDate = date('Y-01-01');
    if (!$endDate)   $endDate   = date('Y-m-d');

    if (empty($bankAccount)) {
        return;
    }
    $pdf->PDFName = 'Bank_Statement_' . ($startDate ?: '...') . '_to_' . ($endDate ?: '...') . ' '.$dialogData['bank_account'].'.pdf';
    $transactions = fetchBankTransactions($pdo, $bankAccount, $startDate, $endDate);
    $totalDebit  = 0.0;
    $totalCredit = 0.0;
    foreach ($transactions as $t) {
        if ($t['debit_account'] === $bankAccount) {
            $totalDebit += (float)$t['amount'];
        } else {
            $totalCredit+= (float)$t['amount'];
        }
    }
    $netChange = $totalDebit - $totalCredit;

    $bc = hexToRgb($borderColor);
    $pdf->SetLineWidth($borderWidth);
    $pdf->SetDrawColor($bc['r'],$bc['g'],$bc['b']);
    if ($borderShow) {
        $pdf->Rect($x, $y, $w, $h, 'D');
    }

    $colHeader = ["Date", "Debit Account", "Credit Account", "Amount", "Description"];
    $ratio = [15, 25, 25, 15, 40];
    $sumRatio = 120.0;
    $scaledWidths = [];
    foreach ($ratio as $r) {
        $scaledWidths[] = round(($r / $sumRatio) * $w, 2);
    }
    $rowH = 6;

    $hc = hexToRgb($hdrColor);
    $pdf->SetFont($hdrFam, $hdrSty, $hdrSize);
    $pdf->SetTextColor($hc['r'],$hc['g'],$hc['b']);
    $hf = hexToRgb($hdrFillColor);
    if ($hdrFill) {
        $pdf->SetFillColor($hf['r'],$hf['g'],$hf['b']);
    } else {
        $pdf->SetFillColor(255,255,255);
    }

    $pdf->SetXY($x, $y);
    for ($i=0; $i<count($colHeader); $i++) {
        $pdf->Cell($scaledWidths[$i], $rowH, $colHeader[$i], 1, 0, 'C', $hdrFill);
    }
    $pdf->Ln($rowH);

    $curY = $pdf->GetY();
    $pdf->SetXY($x, $curY);

    $dfc = hexToRgb($dataColor);
    $pdf->SetFont($dataFam, $dataSty, $dataSize);

    $rowCount=0;
    foreach ($transactions as $tx) {
        $rowCount++;
        $fillCol = [255,255,255];
        if ($dataFill === 'solid') {
            $fillCol = hexToRgb($dataFillC1);
        } elseif ($dataFill === 'stripe') {
            if ($rowCount % 2 === 1) {
                $fillCol = hexToRgb($dataFillC1);
            } else {
                $fillCol = hexToRgb($dataFillC2);
            }
        }
        $pdf->SetFillColor($fillCol['r'],$fillCol['g'],$fillCol['b']);
        $pdf->SetTextColor($dfc['r'],$dfc['g'],$dfc['b']);

        $pdf->SetX($x);

        $date  = $tx['transaction_date'];
        $dName = $tx['debit_name']  ?? $tx['debit_account'];
        $cName = $tx['credit_name'] ?? $tx['credit_account'];
        $amt   = number_format($tx['amount'], 2);
        $desc  = $tx['description'] ?? '';

        $vals = [$date, $dName, $cName, $amt, $desc];
        for ($i=0; $i<count($vals); $i++) {
            $align = ($i===3 ? 'R' : 'L');
            $pdf->Cell($scaledWidths[$i], $rowH, $vals[$i], 1, 0, $align, true);
        }
        $pdf->Ln($rowH);
    }

    $pdf->Ln(6);
    $pdf->SetFont($hdrFam, $hdrSty, $hdrSize);
    $pdf->SetTextColor($hc['r'],$hc['g'],$hc['b']);
    if ($hdrFill) {
        $pdf->SetFillColor($hf['r'],$hf['g'],$hf['b']);
    } else {
        $pdf->SetFillColor(255,255,255);
    }
    $pdf->SetX($x);
    $pdf->Cell($w, $rowH, "Totals for Selected Range", ($borderShow?1:0), 1, 'C', $hdrFill);

    $totRatio = [60,40];
    $scaledTotW = [];
    foreach ($totRatio as $r) {
        $scaledTotW[] = round(($r / 100.0) * $w, 2);
    }

    $pdf->SetFont($dataFam, $dataSty, $dataSize);
    $pdf->SetTextColor($dfc['r'],$dfc['g'],$dfc['b']);

    $pdf->SetX($x);
    $pdf->Cell($scaledTotW[0], $rowH, "Total Debit (IN):", ($borderShow?1:0), 0, 'L', false);
    $pdf->Cell($scaledTotW[1], $rowH, number_format($totalDebit,2), ($borderShow?1:0), 1, 'R', false);

    $pdf->SetX($x);
    $pdf->Cell($scaledTotW[0], $rowH, "Total Credit (OUT):", ($borderShow?1:0), 0, 'L', false);
    $pdf->Cell($scaledTotW[1], $rowH, number_format($totalCredit,2), ($borderShow?1:0), 1, 'R', false);

    $pdf->SetX($x);
    $pdf->Cell($scaledTotW[0], $rowH, "Net Change (IN - OUT):", ($borderShow?1:0), 0, 'L', false);
    $pdf->Cell($scaledTotW[1], $rowH, number_format($netChange,2), ($borderShow?1:0), 1, 'R', false);
}

function fetchBankTransactions(PDO $pdo, string $bankCode, string $start, string $end): array
{
    $sql = "
        SELECT
            t.id,
            t.transaction_date,
            t.debit_account,
            t.credit_account,
            t.amount,
            t.description,
            d.name AS debit_name,
            c.name AS credit_name
        FROM transactions t
        LEFT JOIN accounts d ON t.debit_account = d.code
        LEFT JOIN accounts c ON t.credit_account = c.code
        WHERE t.is_deleted = 0
          AND (t.debit_account = :bank OR t.credit_account = :bank)
          AND t.transaction_date BETWEEN :start AND :end
        ORDER BY t.transaction_date ASC, t.id ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':bank'  => $bankCode,
        ':start' => $start,
        ':end'   => $end,
    ]);
    return $stmt->fetchAll(\PDO::FETCH_ASSOC);
}

function hexToRgb($hex)
{
    return pdf_hex_to_rgb($hex);
}
