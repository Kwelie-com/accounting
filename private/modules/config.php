<?php

if (defined('MODULE_BOOTSTRAP_LOADED')) {
    return;
}
define('MODULE_BOOTSTRAP_LOADED', true);

define('STATIC_CONFIG_PATH', __DIR__ . '/../config/');

$main_config_file = STATIC_CONFIG_PATH . 'config.php';

if (!file_exists($main_config_file)) {
    die('Critical Module Error: Cannot locate the main application configuration file at: ' . $main_config_file);
}

require_once $main_config_file;
