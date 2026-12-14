<?php
/**
 * Check the data files before uploading them:  php tools/validate.php [path/to/data]
 *
 * Validates JSON syntax, required fields, date formats and URLs. Exits 1 on problems.
 * Pass a folder to check copies downloaded from the host.
 */
declare(strict_types=1);

$dataDir = $argv[1] ?? dirname(__DIR__) . '/site/data';
if (!is_dir($dataDir)) {
    fwrite(STDERR, "Not a folder: $dataDir\n");
    exit(2);
}
putenv('PORTFOLIO_DATA_DIR=' . realpath($dataDir));
// Use a throwaway private folder so validation never touches the site's cache.
$tmp = sys_get_temp_dir() . '/portfolio-validate-' . getmypid();
putenv("PORTFOLIO_PRIVATE_DIR=$tmp");

require dirname(__DIR__) . '/site/app/bootstrap.php';

$problems = Sections::validate();
exec('rm -rf ' . escapeshellarg($tmp));

if ($problems) {
    echo count($problems) . " problem(s) in $dataDir:\n";
    foreach ($problems as $p) {
        echo "  - $p\n";
    }
    exit(1);
}
echo "All data files in $dataDir are valid.\n";
