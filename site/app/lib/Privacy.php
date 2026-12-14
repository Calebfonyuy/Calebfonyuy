<?php
declare(strict_types=1);

/**
 * Pseudonymisation helpers. Raw IP addresses are never written to disk.
 *
 * - visitorId(): hash of IP + user agent with a salt that changes every day
 *   and is then deleted, so visitors can be counted per day but not tracked
 *   across days (in line with CNIL guidance for consent-exempt audience
 *   measurement).
 * - ipKey(): keyed hash used only for short-lived rate limiting.
 * - truncatedIp(): network part only (IPv4 /24, IPv6 /48), safe to log.
 */
final class Privacy
{
    /** @var string|null */
    private static $secret = null;

    public static function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /** IP with the host part zeroed: 203.0.113.42 -> 203.0.113.0, 2001:db8:1:2::5 -> 2001:db8:1::. */
    public static function truncatedIp(): ?string
    {
        $packed = @inet_pton(self::clientIp());
        if ($packed === false) {
            return null;
        }
        $keep = strlen($packed) === 4 ? 3 : 6;
        $masked = substr($packed, 0, $keep) . str_repeat("\0", strlen($packed) - $keep);
        $ip = inet_ntop($masked);
        return $ip === false ? null : $ip;
    }

    public static function visitorId(): string
    {
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        return substr(hash('sha256', self::dailySalt() . '|' . self::clientIp() . '|' . $ua), 0, 16);
    }

    public static function ipKey(): string
    {
        return substr(hash_hmac('sha256', self::clientIp(), self::secret()), 0, 32);
    }

    /** Long-lived secret: APP_SECRET from .env, else generated once into private/. */
    public static function secret(): string
    {
        if (self::$secret !== null) {
            return self::$secret;
        }
        $env = Env::get('APP_SECRET');
        if ($env !== null && strlen($env) >= 16) {
            return self::$secret = $env;
        }
        return self::$secret = self::keyFile(PRIVATE_DIR . '/keys/app-secret.key');
    }

    public static function dailySalt(): string
    {
        return self::keyFile(PRIVATE_DIR . '/keys/salt-' . gmdate('Y-m-d') . '.key');
    }

    private static function keyFile(string $file): string
    {
        $key = is_readable($file) ? trim((string) file_get_contents($file)) : '';
        if (strlen($key) >= 32) {
            return $key;
        }
        $key = bin2hex(random_bytes(32));
        if (ensure_dir(dirname($file))) {
            // 'x' mode: if another request created it first, use theirs.
            $fh = @fopen($file, 'x');
            if ($fh !== false) {
                fwrite($fh, $key);
                fclose($fh);
                @chmod($file, 0600);
            } else {
                $existing = trim((string) @file_get_contents($file));
                if (strlen($existing) >= 32) {
                    return $existing;
                }
            }
        }
        return $key;
    }
}
