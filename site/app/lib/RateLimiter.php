<?php
declare(strict_types=1);

/** Sliding-window limiter backed by small JSON files in private/ratelimit/. */
final class RateLimiter
{
    /**
     * Records a hit and returns true if it is within the limit.
     * Fails open (returns true) if the storage is not writable.
     */
    public static function hit(string $bucket, string $key, int $max, int $windowSeconds): bool
    {
        $file = self::path($bucket, $key);
        if ($file === null) {
            return true;
        }
        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            return true;
        }
        try {
            flock($fh, LOCK_EX);
            $hits = json_decode((string) stream_get_contents($fh), true);
            $now = time();
            $hits = array_values(array_filter(is_array($hits) ? $hits : [], static function ($t) use ($now, $windowSeconds) {
                return is_int($t) && $t > $now - $windowSeconds;
            }));
            $allowed = count($hits) < $max;
            if ($allowed) {
                $hits[] = $now;
            }
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string) json_encode($hits));
            fflush($fh);
            return $allowed;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    /** True when the limit is already reached, without recording a hit. */
    public static function exceeded(string $bucket, string $key, int $max, int $windowSeconds): bool
    {
        $file = self::path($bucket, $key);
        if ($file === null || !is_readable($file)) {
            return false;
        }
        $hits = json_decode((string) file_get_contents($file), true);
        $now = time();
        $recent = array_filter(is_array($hits) ? $hits : [], static function ($t) use ($now, $windowSeconds) {
            return is_int($t) && $t > $now - $windowSeconds;
        });
        return count($recent) >= $max;
    }

    private static function path(string $bucket, string $key): ?string
    {
        $dir = PRIVATE_DIR . '/ratelimit';
        if (!ensure_dir($dir)) {
            return null;
        }
        return $dir . '/' . preg_replace('/[^a-z0-9_-]/i', '', $bucket) . '-' . substr(hash('sha256', $key), 0, 32) . '.json';
    }
}
