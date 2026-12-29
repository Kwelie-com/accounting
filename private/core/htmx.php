<?php

if (!function_exists('is_htmx_request')) {
    function is_htmx_request(): bool {
        $hdr = $_SERVER['HTTP_HX_REQUEST'] ?? '';
        return is_string($hdr) && strtolower($hdr) === 'true';
    }
}