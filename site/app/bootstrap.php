<?php
/**
 * Application bootstrap. Compatible with PHP 7.4+.
 */
declare(strict_types=1);

define('SITE_ROOT', dirname(__DIR__));
define('APP_DIR', __DIR__);
define('DATA_DIR', getenv('PORTFOLIO_DATA_DIR') ?: SITE_ROOT . '/data');
define('PRIVATE_DIR', getenv('PORTFOLIO_PRIVATE_DIR') ?: SITE_ROOT . '/private');

spl_autoload_register(static function (string $class): void {
    $file = APP_DIR . '/lib/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require APP_DIR . '/helpers.php';

if (is_file(SITE_ROOT . '/vendor/autoload.php')) {
    require SITE_ROOT . '/vendor/autoload.php';
}

Env::load(PRIVATE_DIR . '/.env');

date_default_timezone_set('UTC');
error_reporting(E_ALL);
ini_set('display_errors', Env::get('APP_DEBUG') === 'true' ? '1' : '0');
ini_set('log_errors', '1');
if (ensure_dir(PRIVATE_DIR . '/logs')) {
    ini_set('error_log', PRIVATE_DIR . '/logs/php-errors.log');
}
