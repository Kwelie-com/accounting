<?php
if (defined('CONFIG_LOADED')) {
    return;
}
define('CONFIG_LOADED', true);

define('PRIVATE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', PRIVATE_PATH . '/../public/');

define('CORE_PATH', PRIVATE_PATH . '/core/');
$_donnotec_data_path = (getenv('DONNOTEC_DATA_PATH') !== false && getenv('DONNOTEC_DATA_PATH') !== '')
    ? rtrim(getenv('DONNOTEC_DATA_PATH'), '/') . '/'
    : PRIVATE_PATH . '/data/';
define('DATA_PATH', $_donnotec_data_path);
define('MODULES_PATH', PRIVATE_PATH . '/modules/');
$_donnotec_uploads_path = (getenv('DONNOTEC_UPLOADS_DIR') !== false && getenv('DONNOTEC_UPLOADS_DIR') !== '')
    ? rtrim(getenv('DONNOTEC_UPLOADS_DIR'), '/') . '/'
    : DATA_PATH . 'uploads/';
define('UPLOADS_PATH', $_donnotec_uploads_path);
define('MODULE_STORE_PATH', PRIVATE_PATH . '/module_store/');
define('LIB_PATH', PRIVATE_PATH . '/lib/');
$_donnotec_logs_path = (getenv('DONNOTEC_LOGS_PATH') !== false && getenv('DONNOTEC_LOGS_PATH') !== '')
    ? rtrim(getenv('DONNOTEC_LOGS_PATH'), '/') . '/'
    : PRIVATE_PATH . '/logs/';
define('LOGS_PATH', $_donnotec_logs_path);

define('DB_FILE', DATA_PATH . 'accounting_system.sqlite');
define('LOG_FILE', LOGS_PATH . 'system.log');

define('DEBUG_MODE', false);
if (DEBUG_MODE) {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    error_reporting(0);
}

define('ENVIRONMENT', 'development');
date_default_timezone_set('Africa/Johannesburg');

define('SESSION_LIFETIME', 3600);

define('APP_NAME', 'KWELIE Double Entry Accounting System');
define('DEFAULT_LANGUAGE', 'en');


define('NET_INCOME_ACC_CODE', '3250');
define('RETAINED_EARNINGS_ACC_CODE', '3200');

define('VAT_CONTROL_ACC_CODE', '2120');
define('VAT_PAYABLE_ACC_CODE', '2121');
define('VAT_RECEIVABLE_ACC_CODE', '2122');

define('ACCOUNTS_RECEIVABLE_ACC_CODE', '1120');
define('ACCOUNTS_PAYABLE_ACC_CODE', '2110');

define('CASH_BANK_ACC_CODE', '1130');

define('EXPENCE_ACC_CODE', '5000');
define('INCOME_ACC_CODE', '4000');

define('UNALLOCATED_ACC_CODE', '1300');
?>
