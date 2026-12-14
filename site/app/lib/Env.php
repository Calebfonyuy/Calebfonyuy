<?php
declare(strict_types=1);

/**
 * Minimal .env reader (KEY=value, optional quotes, # comments). No variable
 * interpolation, so password hashes containing "$" are read literally.
 */
final class Env
{
    /** @var array<string,string> */
    private static $vars = [];

    public static function load(string $file): void
    {
        if (!is_readable($file)) {
            return;
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            $len = strlen($value);
            if ($len >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$len - 1] === $value[0]) {
                $value = substr($value, 1, -1);
            }
            self::$vars[$key] = $value;
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (isset(self::$vars[$key]) && self::$vars[$key] !== '') {
            return self::$vars[$key];
        }
        $env = getenv($key);
        return ($env !== false && $env !== '') ? $env : $default;
    }

    /** For tests. */
    public static function set(string $key, string $value): void
    {
        self::$vars[$key] = $value;
    }
}
