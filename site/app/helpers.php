<?php
declare(strict_types=1);

/** Escape for HTML text and attribute contexts. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function starts_with(string $haystack, string $needle): bool
{
    return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
}

function ends_with(string $haystack, string $needle): bool
{
    return $needle === '' || substr($haystack, -strlen($needle)) === $needle;
}

function contains(string $haystack, string $needle): bool
{
    return $needle === '' || strpos($haystack, $needle) !== false;
}

/** Read a scalar field from a data array as a trimmed string ('' when missing). */
function field($item, string $key): string
{
    if (!is_array($item) || !array_key_exists($key, $item)) {
        return '';
    }
    $value = $item[$key];
    if (is_array($value)) {
        return implode(', ', array_map('strval', array_filter($value, 'is_scalar')));
    }
    return is_scalar($value) ? trim((string) $value) : '';
}

/** Read a list field from a data array (always an array). */
function field_list($item, string $key): array
{
    if (!is_array($item) || !isset($item[$key])) {
        return [];
    }
    $value = $item[$key];
    if (is_string($value)) {
        return array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));
    }
    return is_array($value) ? array_values($value) : [];
}

/** Absolute public URL of the site, without trailing slash. */
function site_url(string $path = ''): string
{
    $base = rtrim(Env::get('SITE_URL', 'https://calebfonyuy.suuynyuy.com'), '/');
    return $base . $path;
}

/** Cache-busted URL for a file under the site root. */
function asset(string $path): string
{
    $file = SITE_ROOT . $path;
    return is_file($file) ? $path . '?v=' . filemtime($file) : $path;
}

/** "name@example.com" → "name (at) example (dot) com" — the same light protection the old site used. */
function obfuscate_email(string $email): string
{
    return str_replace(['@', '.', '-'], [' (at) ', ' (dot) ', ' (dash) '], $email);
}

function ensure_dir(string $dir): bool
{
    return is_dir($dir) || @mkdir($dir, 0750, true) || is_dir($dir);
}

/** Atomic write (temp file + rename). */
function write_file_atomic(string $file, string $contents): bool
{
    if (!ensure_dir(dirname($file))) {
        return false;
    }
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $contents, LOCK_EX) === false) {
        return false;
    }
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function json_out($data, bool $pretty = true): string
{
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
    if ($pretty) {
        $flags |= JSON_PRETTY_PRINT;
    }
    return (string) json_encode($data, $flags);
}

/** Truncate to at most $max bytes without splitting a UTF-8 character (mbstring is optional). */
function mb_substr_safe(string $s, int $max): string
{
    if (strlen($s) <= $max) {
        return $s;
    }
    if (function_exists('mb_strcut')) {
        return mb_strcut($s, 0, $max, 'UTF-8');
    }
    $cut = substr($s, 0, $max);
    // Drop a trailing lead byte plus any continuation bytes that lost the rest of their character.
    return (string) preg_replace('/[\xC0-\xFF][\x80-\xBF]*$/', '', $cut);
}
