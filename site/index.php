<?php
/**
 * Single entry point. Apache (.htaccess) sends every request that is not a
 * static asset here; pages are rendered from the JSON files in data/.
 */
declare(strict_types=1);

// Local development: `php -S localhost:8080 index.php` from this folder.
if (PHP_SAPI === 'cli-server') {
    $p = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $publicFile = preg_match('#^/(assets/|favicon\.ico$|site\.webmanifest$)#', $p) && is_file(__DIR__ . $p);
    if ($publicFile) {
        return false;
    }
}

require __DIR__ . '/app/bootstrap.php';

(new App())->run();
