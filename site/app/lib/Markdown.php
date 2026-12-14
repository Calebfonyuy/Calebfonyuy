<?php
declare(strict_types=1);

/** Markdown and plain-text outputs for agents (/<page>.md, /llms.txt, /llms-full.txt). */
final class Markdown
{
    public static function page(string $slug, int $level = 1): string
    {
        $pages = Sections::pages();
        $h = str_repeat('#', $level);
        $out = '';
        switch ($slug) {
            case 'home':
                return self::home($level);
            case 'contact':
                $p = Sections::publicProfile();
                $out = "$h Contact\n\n";
                if (field($p, 'location') !== '') {
                    $out .= '- **Location:** ' . field($p, 'location') . "\n";
                }
                $out .= '- **Email:** ' . field($p, 'email') . "\n";
                $out .= '- **Contact form:** ' . site_url('/contact') . "\n";
                return $out;
            case 'photography':
                $out = "$h Photography\n\n";
                foreach (Content::get('gallery') as $i => $photo) {
                    if (!is_array($photo)) {
                        continue;
                    }
                    $alt = field($photo, 'alt') ?: (field($photo, 'title') ?: 'Photo ' . ($i + 1));
                    $out .= '![' . self::inline($alt) . '](' . field($photo, 'url') . ")\n\n";
                }
                return $out;
        }

        $out = "$h " . $pages[$slug]['title'] . "\n\n";
        $sub = str_repeat('#', $level + 1);
        $entryLevel = $level + 1;
        $groups = Sections::groups($slug);
        $hasHeadings = count(array_filter(array_column($groups, 'heading'))) > 0;
        $empty = true;
        foreach ($groups as $group) {
            if ($hasHeadings && $group['heading']) {
                $out .= "$sub {$group['heading']}\n\n";
                $entryLevel = $level + 2;
            }
            foreach ($group['entries'] as $entry) {
                $empty = false;
                $out .= self::entry($entry, $entryLevel);
            }
        }
        if ($empty) {
            $out .= "_Nothing listed yet._\n";
        }
        return rtrim($out) . "\n";
    }

    public static function home(int $level = 1): string
    {
        $p = Sections::publicProfile();
        $h = str_repeat('#', $level);
        $out = "$h " . field($p, 'name') . "\n\n";
        $line = implode(' — ', array_filter([field($p, 'title'), field($p, 'affiliation')], 'strlen'));
        if ($line !== '') {
            $out .= "**$line**\n\n";
        }
        if (field($p, 'summary') !== '') {
            $out .= '> ' . field($p, 'summary') . "\n\n";
        }
        if (field($p, 'bio') !== '') {
            $out .= field($p, 'bio') . "\n\n";
        }
        $out .= '- **Email:** ' . field($p, 'email') . "\n";
        foreach (field_list($p, 'socials') as $s) {
            if (is_array($s)) {
                $out .= '- **' . field($s, 'name') . ':** ' . field($s, 'url') . "\n";
            }
        }
        return $out;
    }

    /** Whole CV in one document. */
    public static function full(): string
    {
        $parts = [self::home(1)];
        foreach (array_keys(Sections::pages()) as $slug) {
            if ($slug === 'home') {
                continue;
            }
            $parts[] = self::page($slug, 2);
        }
        return implode("\n", $parts);
    }

    public static function llmsTxt(): string
    {
        $p = Sections::publicProfile();
        $out = '# ' . field($p, 'name') . "\n\n";
        $summary = field($p, 'summary') ?: field($p, 'title');
        if ($summary !== '') {
            $out .= "> $summary\n\n";
        }
        $out .= "Personal website of " . field($p, 'name') . ". Every page is available as Markdown "
            . "(append `.md` to the path) and its data as JSON under `/api/`. "
            . "The full CV is also available in the JSON Resume format.\n\n";
        $out .= "## Pages\n\n";
        foreach (Sections::pages() as $slug => $page) {
            $md = $slug === 'home' ? '/index.md' : $page['path'] . '.md';
            $out .= '- [' . $page['title'] . '](' . site_url($md) . '): ' . $page['description'] . "\n";
        }
        $out .= "\n## Data\n\n";
        $out .= '- [CV in JSON Resume format](' . site_url('/cv.json') . "): all sections in one JSON document\n";
        $out .= '- [JSON API index](' . site_url('/api/index.json') . "): list of per-section JSON endpoints\n";
        $out .= "\n## Optional\n\n";
        $out .= '- [Full CV as one Markdown file](' . site_url('/llms-full.txt') . ")\n";
        return $out;
    }

    private static function entry(array $e, int $level): string
    {
        $h = str_repeat('#', $level);
        $out = '';
        if ($e['rating'] !== null && $e['subtitle'] === '' && $e['text'] === '') {
            // Compact one-line form for skills.
            return '- ' . self::inline($e['title']) . ' — ' . $e['rating'] . "/5\n";
        }
        $out .= "$h " . self::inline($e['title']) . "\n\n";
        $line = array_filter(array_merge([$e['subtitle']], $e['meta'], [$e['date']]), 'strlen');
        if ($line) {
            $out .= '*' . self::inline(implode(' · ', $line)) . "*\n\n";
        }
        if ($e['text'] !== '') {
            $out .= $e['text'] . "\n\n";
        }
        foreach ($e['facts'] as [$label, $value]) {
            $out .= "- **$label:** $value\n";
        }
        foreach ($e['bullets'] as $b) {
            $out .= "- $b\n";
        }
        if ($e['facts'] || $e['bullets']) {
            $out .= "\n";
        }
        if ($e['url'] !== '') {
            $out .= '[' . $e['url_label'] . '](' . $e['url'] . ")\n\n";
        }
        return $out;
    }

    /** Escape characters that would otherwise turn plain text into Markdown syntax. */
    private static function inline(string $text): string
    {
        return addcslashes($text, '*_[]`');
    }
}
