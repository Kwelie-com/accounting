<?php
require_once LIB_PATH . 'fpdf186/fpdf.php';
require_once LIB_PATH . 'fpdf186/rotation.php';
require_once(__DIR__ . '/documents/type/_shared/pdf_placeholders.php');
require_once(__DIR__ . '/documents/type/_shared/pdf_element_style.php');
require_once(__DIR__ . '/documents/type/_shared/pdf_coalesce.php');

class MyPDF extends PDF_Rotate {
    public $headerItems    = [];
    public $footerItems    = [];
    public $watermarkItems = [];
    public $mainItems      = [];
    public $headerBottomY = 0;
    public $footerTopY    = 0;
    public $PDFName        = 'output.pdf';

    public function computeHeaderBottom() {
        $maxY = 0;
        foreach ($this->headerItems as $el) {
            $type = $el['type'] ?? '';
            switch ($type) {
                case 'Line':
                    $y1 = (float)($el['y1'] ?? 0);
                    $y2 = (float)($el['y2'] ?? 0);
                    $candidate = max($y1, $y2);
                    if ($candidate > $maxY) {
                        $maxY = $candidate;
                    }
                    break;
                case 'Rect':
                case 'Cell':
                case 'MultiCell':
                case 'Image':
                case 'Text':
                    $y = (float)($el['y'] ?? 0);
                    if (isset($el['height'])) {
                        $candidate = $y + (float)$el['height'];
                        if ($candidate > $maxY) {
                            $maxY = $candidate;
                        }
                    } else {
                        if ($y > $maxY) {
                           $maxY = $y;
                        }
                    }
                    break;
            }
        }
        $this->headerBottomY = $maxY + 2;
    }

    public function computeFooterTop($pageHeight) {
        $minY = $pageHeight;
        foreach ($this->footerItems as $el) {
            $type = $el['type'] ?? '';
            switch ($type) {
                case 'Line':
                    $y1 = (float)($el['y1'] ?? 0);
                    $y2 = (float)($el['y2'] ?? 0);
                    $candidate = min($y1, $y2);
                    if ($candidate < $minY) {
                        $minY = $candidate;
                    }
                    break;
                case 'Rect':
                case 'Cell':
                case 'MultiCell':
                case 'Image':
                case 'Text':
                    $y = (float)($el['y'] ?? 0);
                    if ($y < $minY) {
                        $minY = $y;
                    }
                    break;
            }
        }
        $this->footerTopY = $minY - 2;
        if ($this->footerTopY < 0) {
            $this->footerTopY = 0;
        }
    }

    public function Header() {
        foreach ($this->watermarkItems as $item) {
            $this->renderElement($item, true);
        }
        foreach ($this->headerItems as $item) {
            $this->renderElement($item, true);
        }
        $this->SetY(max($this->y, $this->tMargin));
    }

    public function Footer() {
        foreach ($this->footerItems as $item) {
            $this->renderElement($item, true);
        }
    }

    public function renderElement($el, $isHeaderFooter=false) {
        $type = $el['type'] ?? '';
        switch ($type) {
            case 'Line':
                $x1 = (float)($el['x1'] ?? 0);
                $y1 = (float)($el['y1'] ?? 0);
                $x2 = (float)($el['x2'] ?? 0);
                $y2 = (float)($el['y2'] ?? 0);
                $lw = (float)el_coalesce_nested($el, 'border.width', 'lineWidth', 0.2);
                [$r, $g, $b] = el_coalesce_rgb_triplet($el, 'color');
                $this->SetLineWidth($lw);
                $this->SetDrawColor($r,$g,$b);
                $this->Line($x1,$y1,$x2,$y2);
                break;

            case 'Rect':
                $x   = (float)($el['x'] ?? 0);
                $y   = (float)($el['y'] ?? 0);
                $w   = (float)($el['width'] ?? 0);
                $h   = (float)($el['height'] ?? 0);
                $sty = $el['style'] ?? 'D';
                $lw  = (float)el_coalesce_nested($el, 'border.width', 'lineWidth', 0.2);
                [$dr, $dg, $db] = el_coalesce_rgb_triplet($el, 'border.color', 'color');
                [$fr, $fg, $fb] = el_coalesce_fill_color($el);
                $this->SetLineWidth($lw);
                $this->SetDrawColor($dr,$dg,$db);
                if (stripos($sty,'F')!==false) {
                    $this->SetFillColor($fr,$fg,$fb);
                }
                if (!in_array($sty,['D','F','DF','FD'])) { $sty='D'; }
                $this->Rect($x,$y,$w,$h,$sty);
                break;

            case 'Cell':
                {
                    $s = pdf_apply_text_element_style($this, $el, 'cell', $this->AliasNbPages);
                    $this->Cell($s['w'], $s['h'], $s['txt'], $s['borderSides'], $s['ln'], $s['align'], $s['fill']);
                }
                break;

            case 'MultiCell':
                {
                    $s = pdf_apply_text_element_style($this, $el, 'multicell', $this->AliasNbPages);
                    $this->MultiCell($s['w'], $s['lineHeight'], $s['txt'], $s['borderSides'], $s['align'], $s['fill']);
                }
                break;

            case 'Image':
                {
                    $x=(float)($el['x']??0);
                    $y=(float)($el['y']??0);
                    $w=(float)($el['width']??0);
                    $h=(float)($el['height']??0);
                    $imgFile=$el['image']??($el['value']??'');
                    $imgType=$el['imgType']??'';
                    $fullPath=__DIR__.'/documents/images/'.basename($imgFile);
                    if(file_exists($fullPath)){
                        $this->Image($fullPath,$x,$y,$w,$h,$imgType);
                    }else{
                        $this->SetXY($x,$y);
                        $this->Write(5,"[Missing image: $imgFile]");
                    }
                }
                break;

            case 'Text':
                {
                    $s = pdf_apply_text_element_style($this, $el, 'text', $this->AliasNbPages);
                    $this->Write(5, $s['txt']);
                }
                break;

            default:
                $funcName='render'.$type;
                if(function_exists($funcName)){
                    $funcName($this,$el,$GLOBALS['dialogData']);
                }else{
                    $fn='render'.$el['type'];
                    if(function_exists($fn)){
                        $fn($this,$el,$GLOBALS['dialogData']);
                    }
                }
                break;
        }
    }
}

function build_report_pdf(PDO $pdo, array $layoutData): MyPDF {
    $type = isset($layoutData['type']) ? $layoutData['type'] : '';
    $dialogData = isset($layoutData['dialogData']) ? $layoutData['dialogData'] : [];

    if ($type !== '' && !preg_match('/^[A-Za-z0-9_\-]+$/', $type)) {
        $type = '';
    }

    $GLOBALS['pdo'] = $pdo;
    $GLOBALS['dialogData'] = $dialogData;

    if ($type) {
        $typeFpdfFile = __DIR__ . "/documents/type/$type/fpdf.php";
        if (file_exists($typeFpdfFile)) {
            require_once $typeFpdfFile;
        }
    }

    $pageWidth  = (float)($layoutData['pageWidth']  ?? 210);
    $pageHeight = (float)($layoutData['pageHeight'] ?? 297);
    $orientation= ($layoutData['orientation'] === 'L') ? 'L' : 'P';

    $allElements = $layoutData['elements'] ?? [];
    $headerElements    = [];
    $footerElements    = [];
    $watermarkElements = [];
    $mainElements      = [];

    foreach ($allElements as $elem) {
        $bindVal = isset($elem['bind']) ? strtolower($elem['bind']) : 'none';
        switch ($bindVal) {
            case 'header':
                $headerElements[] = $elem;
                break;
            case 'footer':
                $footerElements[] = $elem;
                break;
            case 'watermark':
                $watermarkElements[] = $elem;
                break;
            default:
                $mainElements[] = $elem;
        }
    }

    $pdf = new MyPDF($orientation, 'mm', [$pageWidth, $pageHeight]);

    $fontManifestPath = $GLOBALS['pdf_font_manifest_test_path'] ?? (PRIVATE_PATH . '/fonts/font_manifest.json');
    if (file_exists($fontManifestPath)) {
        $customFonts = json_decode(file_get_contents($fontManifestPath), true);
        if (is_array($customFonts)) {
            foreach ($customFonts as $font) {
                if (isset($font['family']) && isset($font['files']['regular'])) {
                    $fpdfBasename = pathinfo($font['files']['regular'], PATHINFO_FILENAME);

                    $pdf->AddFont($font['family'], '', $fpdfBasename . '.php');
                    $pdf->AddFont($font['family'], 'B', $fpdfBasename . '.php');
                    $pdf->AddFont($font['family'], 'I', $fpdfBasename . '.php');
                    $pdf->AddFont($font['family'], 'BI', $fpdfBasename . '.php');
                }
            }
        }
    }

    $pdf->AliasNbPages('{nb}');
    $pdf->headerItems    = $headerElements;
    $pdf->footerItems    = $footerElements;
    $pdf->watermarkItems = $watermarkElements;
    $pdf->mainItems      = $mainElements;

    $pdf->computeHeaderBottom();
    $pdf->computeFooterTop($pageHeight);

    $pdf->SetMargins(0, $pdf->headerBottomY, 0);
    $pdf->SetAutoPageBreak(true, ($pageHeight - $pdf->footerTopY));

    $pdf->AddPage();

    $pdf->SetFont('Helvetica','',12);

    foreach ($pdf->mainItems as $element) {
        $pdf->renderElement($element, false);
    }

    $pdf->SetTitle($pdf->PDFName, true);
    return $pdf;
}