<?php
declare(strict_types=1);

/**
 * Dates in the data files are "YYYY", "YYYY-MM" or "YYYY-MM-DD".
 * An "end" of "present" marks something ongoing.
 */
final class Dates
{
    private const MONTHS = [
        1 => 'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December',
    ];

    /** @return array{y:int,m:?int,d:?int}|null */
    public static function parse(string $value): ?array
    {
        if (!preg_match('/^(\d{4})(?:-(\d{1,2})(?:-(\d{1,2}))?)?$/', trim($value), $m)) {
            return null;
        }
        $month = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : null;
        $day = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : null;
        if ($month !== null && ($month < 1 || $month > 12)) {
            return null;
        }
        if ($day !== null && !checkdate((int) $month, $day, (int) $m[1])) {
            return null;
        }
        return ['y' => (int) $m[1], 'm' => $month, 'd' => $day];
    }

    public static function isPresent(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['present', 'now', 'current', 'ongoing'], true);
    }

    /** "2024-10-09" → "9 October 2024"; unparseable text is returned as is. */
    public static function format(string $value): string
    {
        if (self::isPresent($value)) {
            return 'Present';
        }
        $p = self::parse($value);
        if ($p === null) {
            return trim($value);
        }
        $out = (string) $p['y'];
        if ($p['m'] !== null) {
            $out = self::MONTHS[$p['m']] . ' ' . $out;
        }
        if ($p['d'] !== null) {
            $out = $p['d'] . ' ' . $out;
        }
        return $out;
    }

    /**
     * Human-readable date for an entry: uses "date_text" if given, else
     * "date", else "start"–"end".
     */
    public static function forEntry(array $item): string
    {
        $text = field($item, 'date_text');
        if ($text !== '') {
            return $text;
        }
        $date = field($item, 'date');
        if ($date !== '') {
            return self::format($date);
        }
        $start = field($item, 'start');
        $end = field($item, 'end');
        if ($start === '') {
            return $end === '' ? '' : self::format($end);
        }
        if ($end === '' || $end === $start) {
            return self::format($start);
        }
        return self::format($start) . ' – ' . self::format($end);
    }

    /** Normalised ISO-ish value for machine outputs, or null. */
    public static function iso(string $value): ?string
    {
        $p = self::parse($value);
        if ($p === null) {
            return null;
        }
        $out = sprintf('%04d', $p['y']);
        if ($p['m'] !== null) {
            $out .= sprintf('-%02d', $p['m']);
        }
        if ($p['d'] !== null) {
            $out .= sprintf('-%02d', $p['d']);
        }
        return $out;
    }
}
