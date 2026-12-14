<?php
declare(strict_types=1);

/** Housekeeping that runs at most once a day, triggered by normal traffic (no cron needed). */
final class Maintenance
{
    public static function daily(): void
    {
        $marker = PRIVATE_DIR . '/cache/maintenance-' . gmdate('Y-m-d');
        if (is_file($marker) || !ensure_dir(dirname($marker))) {
            return;
        }
        $fh = @fopen($marker, 'x');
        if ($fh === false) {
            return; // another request is doing it
        }
        fclose($fh);
        self::run();
    }

    public static function run(): void
    {
        $today = gmdate('Y-m-d');

        // Daily salts: keep only today's, so older visitor IDs can no longer be linked.
        foreach (glob(PRIVATE_DIR . '/keys/salt-*.key') ?: [] as $file) {
            if (basename($file) !== "salt-$today.key") {
                @unlink($file);
            }
        }
        foreach (glob(PRIVATE_DIR . '/cache/maintenance-*') ?: [] as $file) {
            if (basename($file) !== "maintenance-$today") {
                @unlink($file);
            }
        }
        // Rate-limit buckets older than a day.
        foreach (glob(PRIVATE_DIR . '/ratelimit/*.json') ?: [] as $file) {
            if (@filemtime($file) < time() - 86400) {
                @unlink($file);
            }
        }
        // Access logs past the retention period.
        $months = max(1, (int) Env::get('LOG_RETENTION_MONTHS', '12'));
        $oldest = gmdate('Y-m', (int) strtotime("first day of -$months months"));
        foreach (glob(PRIVATE_DIR . '/logs/access-*.jsonl') ?: [] as $file) {
            if (preg_match('/access-(\d{4}-\d{2})\.jsonl$/', $file, $m) && $m[1] < $oldest) {
                @unlink($file);
            }
        }
    }
}
