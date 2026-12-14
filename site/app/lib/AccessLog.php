<?php
declare(strict_types=1);

/**
 * One JSON object per line in private/logs/access-YYYY-MM.jsonl.
 * Logging failures never affect the response.
 */
final class AccessLog
{
    public static function file(string $month): string
    {
        return PRIVATE_DIR . "/logs/access-$month.jsonl";
    }

    public static function write(string $method, string $path, Response $response): void
    {
        try {
            $ua = mb_substr_safe((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 400);
            [$class, $bot] = ClientClassifier::classify($ua);
            $entry = [
                'ts' => gmdate('Y-m-d\TH:i:s\Z'),
                'method' => $method,
                'path' => mb_substr_safe($path, 300),
                'status' => $response->status,
                'bytes' => $response->bytesSent,
                'kind' => $response->kind,
                'ref' => self::referrer(),
                'ua' => $ua,
                'class' => $class,
                'bot' => $bot,
                'ip' => Privacy::truncatedIp(),
                'visitor' => Privacy::visitorId(),
                'lang' => self::language(),
            ];
            if (!empty($_SERVER['QUERY_STRING'])) {
                $entry['query'] = mb_substr_safe((string) $_SERVER['QUERY_STRING'], 200);
            }
            if ($response->event !== null) {
                $entry['event'] = $response->event;
            }
            $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
            if (ensure_dir(PRIVATE_DIR . '/logs')) {
                @file_put_contents(self::file(gmdate('Y-m')), $line, FILE_APPEND | LOCK_EX);
            }
            Maintenance::daily();
        } catch (Throwable $e) {
            error_log('Access log failed: ' . $e->getMessage());
        }
    }

    /** Referrer without query string or fragment (those can carry personal data). */
    private static function referrer(): ?string
    {
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($ref === '') {
            return null;
        }
        $parts = parse_url($ref);
        if (!$parts || empty($parts['host'])) {
            return null;
        }
        return mb_substr_safe(($parts['scheme'] ?? 'https') . '://' . $parts['host'] . ($parts['path'] ?? '/'), 300);
    }

    private static function language(): ?string
    {
        $al = (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
        if (preg_match('/^\s*([a-zA-Z]{1,8}(?:-[a-zA-Z0-9]{1,8})?)/', $al, $m)) {
            return $m[1];
        }
        return null;
    }
}

