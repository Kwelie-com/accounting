<?php
require_once __DIR__ . '/pdf_color.php';

if (!function_exists('el_get_nested')) {
    function el_get_nested(array $el, $path) {
        if ($path === null || $path === '') return null;
        $cur = $el;
        foreach (explode('.', (string)$path) as $seg) {
            if (ctype_digit((string)$seg)) $seg = (int)$seg;
            if (!is_array($cur) || !array_key_exists($seg, $cur)) return null;
            $cur = $cur[$seg];
        }
        return $cur;
    }
}

if (!function_exists('el_coalesce_nested')) {
    function el_coalesce_nested(array $el, $nestedPath, $flatKey, $default = null) {
        $v = el_get_nested($el, $nestedPath);
        if ($v !== null) return $v;
        return isset($el[$flatKey]) ? $el[$flatKey] : $default;
    }
}

if (!function_exists('el_get_columns')) {
    function el_get_columns(array $el, array $fallback) {
        if (isset($el['columns']) && is_array($el['columns']) && count($el['columns']) > 0) {
            return $el['columns'];
        }
        return $fallback;
    }
}

if (!function_exists('el_coalesce_fill_enabled')) {
    function el_coalesce_fill_enabled(array $el) {
        $v = el_get_nested($el, 'fill.enabled');
        if ($v !== null) return (bool)$v;
        return isset($el['fill']) ? (bool)$el['fill'] : false;
    }
}

if (!function_exists('el_coalesce_fill_color')) {
    function el_coalesce_fill_color(array $el, $default = '#ffffff') {
        $hex = el_get_nested($el, 'fill.color');
        if ($hex === null && isset($el['fillColor'])) $hex = $el['fillColor'];
        if ($hex !== null) {
            $c = pdf_hex_to_rgb($hex);
            return [$c['r'], $c['g'], $c['b']];
        }
        if (isset($el['fillR']) || isset($el['fillG']) || isset($el['fillB'])) {
            return [(int)($el['fillR'] ?? 255), (int)($el['fillG'] ?? 255), (int)($el['fillB'] ?? 255)];
        }
        $c = pdf_hex_to_rgb($default);
        return [$c['r'], $c['g'], $c['b']];
    }
}

if (!function_exists('el_coalesce_rgb_triplet')) {
    function el_coalesce_rgb_triplet(array $el, $hexPath, $flatHex = null, $rKey = 'r', $gKey = 'g', $bKey = 'b', $defaultHex = '#000000') {
        $hex = el_get_nested($el, $hexPath);
        if ($hex === null && $flatHex !== null && isset($el[$flatHex])) $hex = $el[$flatHex];
        if ($hex !== null) {
            $c = pdf_hex_to_rgb($hex);
            return [$c['r'], $c['g'], $c['b']];
        }
        if (isset($el[$rKey]) || isset($el[$gKey]) || isset($el[$bKey])) {
            return [(int)($el[$rKey] ?? 0), (int)($el[$gKey] ?? 0), (int)($el[$bKey] ?? 0)];
        }
        $c = pdf_hex_to_rgb($defaultHex);
        return [$c['r'], $c['g'], $c['b']];
    }
}

if (!function_exists('el_sync_table_style_flat_to_nested')) {
    function el_sync_table_style_flat_to_nested(array &$el) {
        $two = [
            'borderShow'      => ['border', 'show'],
            'borderColor'     => ['border', 'color'],
            'borderWidth'     => ['border', 'width'],
            'headerFontFam'   => ['headerStyle', 'fontFam'],
            'headerFontSty'   => ['headerStyle', 'fontSty'],
            'headerFontSize'  => ['headerStyle', 'fontSize'],
            'headerFontColor' => ['headerStyle', 'fontColor'],
            'headerFill'      => ['headerStyle', 'fill'],
            'headerFillColor' => ['headerStyle', 'fillColor'],
            'dataFontFam'     => ['dataStyle', 'fontFam'],
            'dataFontSty'     => ['dataStyle', 'fontSty'],
            'dataFontSize'    => ['dataStyle', 'fontSize'],
            'dataFontColor'   => ['dataStyle', 'fontColor'],
            'dataFill'        => ['dataStyle', 'fill'],
            'dataFillColor'   => ['dataStyle', 'fillColor'],
            'dataFillColor2'  => ['dataStyle', 'fillColor2'],
            'colorAsset'      => ['colors', 'asset'],
            'colorLiab'       => ['colors', 'liab'],
            'colorEquity'     => ['colors', 'equity'],
            'colorTotals'     => ['colors', 'totals'],
            'colorRevenue'    => ['colors', 'revenue'],
            'colorExpense'    => ['colors', 'expense'],
        ];
        foreach ($two as $flat => $path) {
            if (isset($el[$flat])) {
                if (!isset($el[$path[0]]) || !is_array($el[$path[0]])) $el[$path[0]] = [];
                $el[$path[0]][$path[1]] = $el[$flat];
            }
        }
        $sec = [
            'h1FontFam' => 'fontFam', 'h1FontSty' => 'fontSty', 'h1FontSize' => 'fontSize',
            'h1FontColor' => 'fontColor', 'h1Fill' => 'fill', 'h1FillColor' => 'fillColor',
        ];
        if (isset($el['sections']) && is_array($el['sections']) && isset($el['sections'][0]) && is_array($el['sections'][0])) {
            foreach ($sec as $flat => $leaf) {
                if (isset($el[$flat])) $el['sections'][0][$leaf] = $el[$flat];
            }
        }
    }
}