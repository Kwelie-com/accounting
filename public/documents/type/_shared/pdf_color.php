<?php
if (!function_exists('pdf_hex_to_rgb')) {
    function pdf_hex_to_rgb($hex) {
        $hex = str_replace('#', '', $hex);
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        $val = hexdec($hex);
        return [
            'r' => ($val >> 16) & 255,
            'g' => ($val >> 8)  & 255,
            'b' => $val & 255,
        ];
    }
}