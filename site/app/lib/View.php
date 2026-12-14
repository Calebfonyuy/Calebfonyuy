<?php
declare(strict_types=1);

final class View
{
    /** Render app/views/<name>.php with the given variables. */
    public static function render(string $name, array $vars = []): string
    {
        $file = APP_DIR . "/views/$name.php";
        if (!is_file($file)) {
            throw new RuntimeException("View not found: $name");
        }
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            include $file;
            return (string) ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }

    /**
     * Render a full page inside the layout.
     *
     * $opts: title, description, path (canonical), markdown (alt path), json (alt path),
     *        jsonld (array of blocks), noindex (bool)
     */
    public static function page(string $slug, string $content, array $opts = []): string
    {
        $profile = Sections::publicProfile();
        $pages = Sections::pages();
        $name = field($profile, 'name');
        $pageTitle = $opts['title'] ?? ($pages[$slug]['title'] ?? '');
        $title = ($slug === 'home' || $pageTitle === '') ? $name . ' — ' . field($profile, 'title') : "$pageTitle — $name";
        $jsonld = $opts['jsonld'] ?? [];
        array_unshift($jsonld, Schema::person());

        return self::render('layout', [
            'slug' => $slug,
            'pages' => $pages,
            'profile' => $profile,
            'title' => $title,
            'description' => $opts['description'] ?? self::description($slug, $profile),
            'canonical' => isset($opts['path']) ? site_url($opts['path']) : null,
            'markdown' => $opts['markdown'] ?? null,
            'json' => $opts['json'] ?? null,
            'jsonld' => $jsonld,
            'noindex' => !empty($opts['noindex']),
            'content' => $content,
            'updated' => Content::lastModified(),
        ]);
    }

    public static function jsonLd(array $data): string
    {
        // JSON_HEX_TAG keeps "</script>" inside strings from closing the tag.
        return (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private static function description(string $slug, array $profile): string
    {
        $who = field($profile, 'name') . ', ' . field($profile, 'title');
        if ($slug === 'home') {
            return field($profile, 'summary') ?: $who;
        }
        $pages = Sections::pages();
        return ($pages[$slug]['description'] ?? $pages[$slug]['title'] ?? '') . ' — ' . $who . '.';
    }
}
