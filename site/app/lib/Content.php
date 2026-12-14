<?php
declare(strict_types=1);

/**
 * Loads the editable JSON files in data/.
 *
 * The files are meant to be edited by hand on the host, so a typo must not
 * take the site down: when a file fails to parse, the last version that did
 * parse (kept in private/cache/) is used instead and the error is recorded
 * for the stats page.
 */
final class Content
{
    public const FILES = [
        'profile', 'education', 'experience', 'projects', 'publications',
        'presentations', 'teaching', 'service', 'skills', 'gallery',
    ];

    /** Files whose top level is an object rather than a list. */
    private const OBJECTS = ['profile', 'skills'];

    /** @var array<string,array> */
    private static $loaded = [];

    /** @var array<string,string> */
    private static $errors = [];

    public static function get(string $name): array
    {
        if (isset(self::$loaded[$name])) {
            return self::$loaded[$name];
        }
        if (!in_array($name, self::FILES, true)) {
            throw new InvalidArgumentException("Unknown data file: $name");
        }

        $file = DATA_DIR . "/$name.json";
        $backup = PRIVATE_DIR . "/cache/data/$name.json";
        $data = null;
        $error = null;

        $raw = is_readable($file) ? file_get_contents($file) : false;
        if ($raw === false) {
            $error = 'File is missing or unreadable';
        } else {
            $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw); // strip BOM added by some editors
            $decoded = json_decode((string) $raw, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $error = 'Invalid JSON: ' . json_last_error_msg();
            } elseif (!is_array($decoded)) {
                $error = 'Top level must be ' . (in_array($name, self::OBJECTS, true) ? 'an object' : 'a list');
            } else {
                $data = $decoded;
            }
        }

        if ($data !== null) {
            self::saveBackup($backup, (string) $raw);
        } else {
            self::$errors[$name] = $error;
            $fallback = is_readable($backup) ? json_decode((string) file_get_contents($backup), true) : null;
            $data = is_array($fallback) ? $fallback : [];
        }
        self::recordStatus($name, $error);

        return self::$loaded[$name] = $data;
    }

    /** @return array<string,string> errors seen during this request */
    public static function errors(): array
    {
        return self::$errors;
    }

    /** Persistent status of each data file: name => ['error' => ?string, 'since' => iso date]. */
    public static function status(): array
    {
        $file = PRIVATE_DIR . '/cache/data-status.json';
        $status = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        return is_array($status) ? $status : [];
    }

    /** Most recent modification time across all data files. */
    public static function lastModified(): int
    {
        $latest = 0;
        foreach (self::FILES as $name) {
            $mtime = @filemtime(DATA_DIR . "/$name.json");
            if ($mtime && $mtime > $latest) {
                $latest = $mtime;
            }
        }
        return $latest ?: time();
    }

    /** Clear in-memory state (tests). */
    public static function reset(): void
    {
        self::$loaded = [];
        self::$errors = [];
    }

    private static function saveBackup(string $backup, string $raw): void
    {
        if (is_readable($backup) && md5_file($backup) === md5($raw)) {
            return;
        }
        write_file_atomic($backup, $raw);
    }

    /** Only writes when a file's state changes, so normal requests do no writes. */
    private static function recordStatus(string $name, ?string $error): void
    {
        $status = self::status();
        $current = $status[$name]['error'] ?? null;
        if (isset($status[$name]) && $current === $error) {
            return;
        }
        $status[$name] = ['error' => $error, 'since' => gmdate('c')];
        write_file_atomic(PRIVATE_DIR . '/cache/data-status.json', json_out($status));
        if ($error !== null) {
            error_log("data/$name.json: $error (serving last good copy)");
        }
    }
}
