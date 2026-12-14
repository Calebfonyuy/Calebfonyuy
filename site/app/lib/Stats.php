<?php
declare(strict_types=1);

/** Password-protected access statistics at /stats. */
final class Stats
{
    public static function enabled(): bool
    {
        return Env::get('STATS_USER') !== null && Env::get('STATS_PASSWORD_HASH') !== null;
    }

    public static function authorized(): bool
    {
        [$user, $pass] = self::credentials();
        if ($user === null) {
            return false;
        }
        // Lock out after 10 failed attempts per hour per connection, even for the right password.
        if (RateLimiter::exceeded('stats-login', Privacy::ipKey(), 10, 3600)) {
            return false;
        }
        $ok = hash_equals((string) Env::get('STATS_USER'), $user)
            && password_verify($pass, (string) Env::get('STATS_PASSWORD_HASH'));
        if (!$ok) {
            RateLimiter::hit('stats-login', Privacy::ipKey(), 10, 3600);
        }
        return $ok;
    }

    /** @return string[] months with logs, newest first (YYYY-MM) */
    public static function months(): array
    {
        $months = [];
        foreach (glob(PRIVATE_DIR . '/logs/access-*.jsonl') ?: [] as $file) {
            if (preg_match('/access-(\d{4}-\d{2})\.jsonl$/', $file, $m)) {
                $months[] = $m[1];
            }
        }
        rsort($months);
        return $months;
    }

    public static function compute(string $month): array
    {
        $s = [
            'month' => $month,
            'total' => 0,
            'by_class' => [],
            'by_kind' => [],
            'by_status' => [],
            'top_pages' => [],
            'not_found' => [],
            'bots' => [],
            'referrers' => [],
            'machine_formats' => [],
            'daily' => [],
            'contact' => [],
            'languages' => [],
        ];
        $file = AccessLog::file($month);
        $fh = is_readable($file) ? fopen($file, 'r') : false;
        if ($fh === false) {
            return $s;
        }
        $ownHost = (string) parse_url(site_url('/'), PHP_URL_HOST);
        $dailyVisitors = [];
        while (($line = fgets($fh)) !== false) {
            $r = json_decode($line, true);
            if (!is_array($r) || !isset($r['path'], $r['status'])) {
                continue;
            }
            $s['total']++;
            $class = (string) ($r['class'] ?? 'unknown');
            $path = (string) $r['path'];
            $status = (int) $r['status'];
            $day = substr((string) ($r['ts'] ?? ''), 0, 10);

            self::inc($s['by_class'], $class);
            self::inc($s['by_kind'], (string) ($r['kind'] ?? '?'));
            self::inc($s['by_status'], (string) $status);

            if ($status === 404) {
                self::inc($s['not_found'], $path);
            } elseif ($status < 400) {
                self::inc($s['top_pages'], $path);
            }
            if (!empty($r['bot'])) {
                $key = $r['bot'] . ' (' . $class . ')';
                self::inc($s['bots'], $key);
            }
            $ref = (string) ($r['ref'] ?? '');
            $refHost = $ref !== '' ? (string) parse_url($ref, PHP_URL_HOST) : '';
            if ($refHost !== '' && $refHost !== $ownHost) {
                self::inc($s['referrers'], $refHost);
            }
            if (in_array($r['kind'] ?? '', ['md', 'json', 'txt', 'xml'], true) && $status < 400) {
                self::inc($s['machine_formats'], $path . ' — ' . $class);
            }
            if (!empty($r['event']) && starts_with((string) $r['event'], 'contact:')) {
                self::inc($s['contact'], substr((string) $r['event'], 8));
            }
            if (!empty($r['lang']) && $class === 'human') {
                self::inc($s['languages'], (string) $r['lang']);
            }
            if ($day !== '') {
                if (!isset($s['daily'][$day])) {
                    $s['daily'][$day] = ['requests' => 0, 'human_requests' => 0, 'visitors' => 0, 'human_visitors' => 0, 'bot_requests' => 0];
                }
                $s['daily'][$day]['requests']++;
                $visitor = (string) ($r['visitor'] ?? '');
                if ($class === 'human') {
                    $s['daily'][$day]['human_requests']++;
                } elseif ($class !== 'unknown') {
                    $s['daily'][$day]['bot_requests']++;
                }
                if ($visitor !== '' && !isset($dailyVisitors[$day][$visitor])) {
                    $dailyVisitors[$day][$visitor] = true;
                    $s['daily'][$day]['visitors']++;
                    if ($class === 'human') {
                        $s['daily'][$day]['human_visitors']++;
                    }
                }
            }
        }
        fclose($fh);

        foreach (['by_class', 'by_kind', 'by_status', 'top_pages', 'not_found', 'bots', 'referrers', 'machine_formats', 'contact', 'languages'] as $k) {
            arsort($s[$k]);
        }
        foreach (['top_pages', 'not_found', 'bots', 'referrers', 'machine_formats', 'languages'] as $k) {
            $s[$k] = array_slice($s[$k], 0, 25, true);
        }
        ksort($s['daily']);
        return $s;
    }

    /** @return array{0:?string,1:string} */
    private static function credentials(): array
    {
        if (isset($_SERVER['PHP_AUTH_USER'])) {
            return [(string) $_SERVER['PHP_AUTH_USER'], (string) ($_SERVER['PHP_AUTH_PW'] ?? '')];
        }
        // CGI/FastCGI hosts: .htaccess copies the header into an environment variable.
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (stripos($header, 'Basic ') === 0) {
            $decoded = (string) base64_decode(substr($header, 6), true);
            if (contains($decoded, ':')) {
                [$u, $p] = explode(':', $decoded, 2);
                return [$u, $p];
            }
        }
        return [null, ''];
    }

    private static function inc(array &$counter, string $key): void
    {
        $counter[$key] = ($counter[$key] ?? 0) + 1;
    }
}
