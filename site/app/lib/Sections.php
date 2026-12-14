<?php
declare(strict_types=1);

/**
 * The page registry, and the conversion of each data file into a common
 * "entry" shape that the HTML, Markdown and validation code all share:
 *
 *   ['title', 'subtitle', 'meta' => string[], 'date', 'text',
 *    'facts' => [[label, value]], 'bullets' => string[],
 *    'url', 'url_label', 'rating' => ?int]
 */
final class Sections
{
    /** Pages in navigation order. 'data' is the JSON file behind the page. */
    public static function pages(): array
    {
        return [
            'home' => ['path' => '/', 'title' => 'Home', 'data' => 'profile',
                'description' => 'Profile and bio'],
            'education' => ['path' => '/education', 'title' => 'Education', 'data' => 'education',
                'description' => 'Degrees and schooling'],
            'professional-experience' => ['path' => '/professional-experience', 'title' => 'Professional Experience',
                'data' => 'experience', 'description' => 'Research and industry positions'],
            'teaching' => ['path' => '/teaching', 'title' => 'Teaching', 'data' => 'teaching',
                'description' => 'Courses and lectures taught'],
            'publications' => ['path' => '/publications', 'title' => 'Publications', 'data' => 'publications',
                'description' => 'Research papers'],
            // 'presentations' => ['path' => '/presentations', 'title' => 'Presentations', 'data' => 'presentations',
            //     'description' => 'Talks and presentations'],
            'technical-skills' => ['path' => '/technical-skills', 'title' => 'Technical Skills', 'data' => 'skills',
                'description' => 'Technologies and certifications'],
            'service' => ['path' => '/service', 'title' => 'Volunteering', 'data' => 'service',
                'description' => 'Volunteering and community service'],
            'projects' => ['path' => '/projects', 'title' => 'Projects', 'data' => 'projects',
                'description' => 'Software projects'],
            'contact' => ['path' => '/contact', 'title' => 'Contact', 'data' => 'profile',
                'description' => 'How to get in touch, with a contact form'],
            'photography' => ['path' => '/photography', 'title' => 'Photography', 'data' => 'gallery',
                'description' => 'Photo gallery'],
        ];
    }

    public static function byPath(string $path): ?string
    {
        foreach (self::pages() as $slug => $page) {
            if ($page['path'] === $path) {
                return $slug;
            }
        }
        return null;
    }

    /** Sections rendered from the generic list template (and exported as Markdown lists). */
    public static function isList(string $slug): bool
    {
        return !in_array($slug, ['home', 'contact', 'photography'], true);
    }

    /** @return array<int,array{heading:?string,entries:array}> */
    public static function groups(string $slug): array
    {
        switch ($slug) {
            case 'teaching':
                return [self::group(null, Content::get('teaching'), static function (array $t): array {
                    return self::entry([
                        'title' => field($t, 'title'),
                        'subtitle' => self::join([field($t, 'institution'), field($t, 'location')]),
                        'date' => Dates::forEntry($t),
                        'text' => field($t, 'description'),
                        'url' => field($t, 'url'),
                    ]);
                })];

            case 'publications':
                return [self::group(null, Content::get('publications'), static function (array $p): array {
                    return self::entry([
                        'title' => field($p, 'title'),
                        'subtitle' => implode(', ', array_map('strval', field_list($p, 'authors'))),
                        'meta' => array_filter([field($p, 'venue')]),
                        'date' => field($p, 'year') !== '' ? field($p, 'year') : Dates::forEntry($p),
                        'text' => field($p, 'abstract'),
                        'url' => field($p, 'url'),
                        'url_label' => 'Read the paper',
                    ]);
                })];

            case 'presentations':
                return [self::group(null, Content::get('presentations'), static function (array $p): array {
                    return self::entry([
                        'title' => field($p, 'title'),
                        'subtitle' => self::join([field($p, 'event'), field($p, 'location')]),
                        'date' => Dates::forEntry($p),
                        'text' => field($p, 'description'),
                        'url' => field($p, 'url'),
                        'url_label' => 'View slides',
                    ]);
                })];

            case 'education':
                return [self::group(null, Content::get('education'), static function (array $ed): array {
                    return self::entry([
                        'title' => field($ed, 'degree'),
                        'subtitle' => field($ed, 'institution'),
                        'meta' => array_filter([field($ed, 'location')]),
                        'date' => Dates::forEntry($ed),
                        'text' => field($ed, 'description'),
                    ]);
                })];

            case 'professional-experience':
                return [self::group(null, Content::get('experience'), static function (array $x): array {
                    $facts = [];
                    foreach (field_list($x, 'details') as $d) {
                        if (is_array($d)) {
                            $facts[] = [field($d, 'label'), field($d, 'value')];
                        }
                    }
                    return self::entry([
                        'title' => field($x, 'title'),
                        'subtitle' => self::join([field($x, 'organization'), field($x, 'location')]),
                        'date' => self::join([Dates::forEntry($x), field($x, 'employment_type')]),
                        'text' => field($x, 'description'),
                        'facts' => $facts,
                    ]);
                })];

            case 'technical-skills':
                $skills = Content::get('skills');
                return [
                    self::group('Certifications', field_list($skills, 'certifications'), static function (array $c): array {
                        return self::entry([
                            'title' => field($c, 'name'),
                            'subtitle' => field($c, 'issuer'),
                            'date' => Dates::forEntry($c),
                            'text' => field($c, 'description'),
                            'url' => field($c, 'url'),
                            'url_label' => 'View certificate',
                        ]);
                    }),
                    self::group('Technologies', field_list($skills, 'skills'), static function (array $s): array {
                        $level = (int) field($s, 'level');
                        return self::entry([
                            'title' => field($s, 'name'),
                            'rating' => $level > 0 ? min($level, 5) : null,
                        ]);
                    }),
                ];

            case 'service':
                return [self::group(null, Content::get('service'), static function (array $s): array {
                    return self::entry([
                        'title' => field($s, 'title'),
                        'subtitle' => field($s, 'role'),
                        'meta' => array_filter([field($s, 'location')]),
                        'date' => Dates::forEntry($s),
                        'text' => field($s, 'description'),
                        'url' => field($s, 'url'),
                        'url_label' => 'Event website',
                    ]);
                })];

            case 'projects':
                return [self::group(null, Content::get('projects'), static function (array $p): array {
                    $tech = array_map('strval', field_list($p, 'technologies'));
                    $tasks = [];
                    foreach (field_list($p, 'tasks') as $task) {
                        $tasks[] = is_array($task) ? field($task, 'name') : (string) $task;
                    }
                    return self::entry([
                        'title' => field($p, 'name'),
                        'date' => Dates::forEntry($p),
                        'facts' => $tech ? [['Technologies', implode(', ', $tech)]] : [],
                        'text' => field($p, 'description'),
                        'bullets' => array_values(array_filter($tasks, 'strlen')),
                        'url' => field($p, 'url'),
                        'url_label' => 'Project link',
                    ]);
                })];
        }
        return [];
    }

    /** Profile as published (email obfuscated, no private fields). */
    public static function publicProfile(): array
    {
        $profile = Content::get('profile');
        if (isset($profile['email'])) {
            $profile['email'] = obfuscate_email((string) $profile['email']);
        }
        unset($profile['phone']);
        return $profile;
    }

    /** Data as published under /api/<name>.json. */
    public static function publicData(string $name): array
    {
        return $name === 'profile' ? self::publicProfile() : Content::get($name);
    }

    /** Required fields per data file, for the validator. Keys with a dot address nested lists. */
    public const REQUIRED = [
        'profile' => ['name', 'email'],
        'education' => ['degree', 'institution'],
        'experience' => ['title', 'organization', 'start'],
        'projects' => ['name', 'description'],
        'publications' => ['title', 'authors', 'venue', 'year'],
        'presentations' => ['title', 'event'],
        'teaching' => ['title', 'institution'],
        'service' => ['title', 'role'],
        'skills.skills' => ['name', 'level'],
        'skills.certifications' => ['name', 'issuer'],
        'gallery' => ['url'],
    ];

    /** @return string[] human-readable problems in the data files */
    public static function validate(): array
    {
        $problems = [];
        foreach (Content::FILES as $name) {
            Content::get($name);
        }
        foreach (Content::errors() as $name => $error) {
            $problems[] = "data/$name.json: $error";
        }
        foreach (self::REQUIRED as $key => $fields) {
            $parts = explode('.', $key);
            $data = Content::get($parts[0]);
            if (isset($parts[1])) {
                $data = $data[$parts[1]] ?? [];
                $label = "data/{$parts[0]}.json → {$parts[1]}";
            } else {
                $label = "data/{$parts[0]}.json";
            }
            $items = in_array($key, ['profile'], true) ? [$data] : $data;
            if (!is_array($items) || ($items !== [] && array_keys($items) !== range(0, count($items) - 1))) {
                $problems[] = "$label: expected a list of entries";
                continue;
            }
            foreach ($items as $i => $item) {
                $where = $key === 'profile' ? $label : "$label, entry " . ($i + 1);
                if (!is_array($item)) {
                    $problems[] = "$where: expected an object";
                    continue;
                }
                foreach ($fields as $f) {
                    if (!isset($item[$f]) || $item[$f] === '' || $item[$f] === []) {
                        $problems[] = "$where: missing \"$f\"";
                    }
                }
                foreach (['date', 'start', 'end'] as $d) {
                    $v = field($item, $d);
                    if ($v !== '' && Dates::parse($v) === null && !($d === 'end' && Dates::isPresent($v))) {
                        $problems[] = "$where: \"$d\" should be YYYY, YYYY-MM or YYYY-MM-DD" . ($d === 'end' ? ' (or "present")' : '') . ", got \"$v\"";
                    }
                }
                if (isset($item['url']) && $item['url'] !== '' && !preg_match('#^(https?://|/)#', (string) $item['url'])) {
                    $problems[] = "$where: \"url\" should start with https:// or /";
                }
            }
        }
        return $problems;
    }

    private static function group(?string $heading, $items, callable $map): array
    {
        $entries = [];
        foreach (is_array($items) ? $items : [] as $item) {
            if (is_array($item)) {
                $entries[] = $map($item);
            }
        }
        return ['heading' => $heading, 'entries' => $entries];
    }

    private static function entry(array $values): array
    {
        return $values + [
            'title' => '', 'subtitle' => '', 'meta' => [], 'date' => '', 'text' => '',
            'facts' => [], 'bullets' => [], 'url' => '', 'url_label' => 'Link', 'rating' => null,
        ];
    }

    private static function join(array $parts, string $sep = ', '): string
    {
        return implode($sep, array_filter($parts, 'strlen'));
    }
}
