<?php
if (!function_exists('pdf_substitute_placeholders')) {
    function pdf_substitute_placeholders($txt, $pageNo, $nb) {
        if (!is_string($txt)) {
            $txt = (string)$txt;
        }
        $txt = preg_replace_callback(
            '/\{\{date\("([^"]+)"\)\}\}/',
            function ($matches) {
                return date($matches[1]);
            },
            $txt
        );
        $txt = str_replace('{{Page_Number}}', (string)$pageNo, $txt);
        $txt = str_replace('{nb}', (string)$nb, $txt);
        return $txt;
    }
}