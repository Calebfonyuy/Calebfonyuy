<?php
declare(strict_types=1);

/** Structured data: schema.org JSON-LD, JSON Resume, sitemap, robots.txt. */
final class Schema
{
    public static function person(): array
    {
        $p = Sections::publicProfile();
        $person = [
            '@context' => 'https://schema.org',
            '@type' => 'Person',
            '@id' => site_url('/#person'),
            'name' => field($p, 'name'),
            'url' => site_url('/'),
            'jobTitle' => field($p, 'title'),
            'description' => field($p, 'summary'),
        ];
        if (field($p, 'photo') !== '') {
            $person['image'] = self::absolute(field($p, 'photo'));
        }
        if (field($p, 'affiliation') !== '') {
            $person['affiliation'] = ['@type' => 'Organization', 'name' => field($p, 'affiliation')];
        }
        if (field($p, 'location') !== '') {
            $person['homeLocation'] = ['@type' => 'Place', 'name' => field($p, 'location')];
        }
        $alumni = [];
        foreach (Content::get('education') as $ed) {
            $name = field($ed, 'institution');
            if ($name !== '' && !isset($alumni[$name])) {
                $alumni[$name] = ['@type' => 'EducationalOrganization', 'name' => $name];
            }
        }
        if ($alumni) {
            $person['alumniOf'] = array_values($alumni);
        }
        $sameAs = [];
        foreach (field_list($p, 'socials') as $s) {
            if (field($s, 'url') !== '') {
                $sameAs[] = field($s, 'url');
            }
        }
        if ($sameAs) {
            $person['sameAs'] = $sameAs;
        }
        $skills = array_filter(array_map(static function ($s) {
            return field($s, 'name');
        }, field_list(Content::get('skills'), 'skills')), 'strlen');
        if ($skills) {
            $person['knowsAbout'] = array_values($skills);
        }
        return array_filter($person, static function ($v) {
            return $v !== '' && $v !== [];
        });
    }

    /** @return array[] one ScholarlyArticle per publication */
    public static function publications(): array
    {
        $out = [];
        foreach (Content::get('publications') as $pub) {
            if (!is_array($pub)) {
                continue;
            }
            $article = [
                '@context' => 'https://schema.org',
                '@type' => 'ScholarlyArticle',
                'headline' => field($pub, 'title'),
                'name' => field($pub, 'title'),
                'author' => array_map(static function ($name) {
                    return ['@type' => 'Person', 'name' => (string) $name];
                }, field_list($pub, 'authors')),
                'datePublished' => field($pub, 'year'),
                'isPartOf' => field($pub, 'venue') !== '' ? ['@type' => 'PublicationEvent', 'name' => field($pub, 'venue')] : '',
                'url' => field($pub, 'url'),
            ];
            $out[] = array_filter($article, static function ($v) {
                return $v !== '' && $v !== [];
            });
        }
        return $out;
    }

    public static function gallery(): array
    {
        $images = [];
        foreach (Content::get('gallery') as $photo) {
            if (field($photo, 'url') !== '') {
                $images[] = ['@type' => 'ImageObject', 'contentUrl' => self::absolute(field($photo, 'url')),
                    'name' => field($photo, 'title'), 'creator' => ['@id' => site_url('/#person')]];
            }
        }
        return ['@context' => 'https://schema.org', '@type' => 'ImageGallery',
            'name' => 'Photography', 'url' => site_url('/photography'), 'image' => $images];
    }

    /** CV in JSON Resume v1 format (https://jsonresume.org/schema). */
    public static function jsonResume(): array
    {
        $p = Sections::publicProfile();
        $resume = [
            '$schema' => 'https://raw.githubusercontent.com/jsonresume/resume-schema/v1.0.0/schema.json',
            'basics' => [
                'name' => field($p, 'name'),
                'label' => field($p, 'title'),
                'image' => field($p, 'photo') !== '' ? self::absolute(field($p, 'photo')) : '',
                'url' => site_url('/'),
                'summary' => field($p, 'summary') ?: field($p, 'bio'),
                'location' => ['city' => field($p, 'location')],
                'profiles' => array_values(array_map(static function ($s) {
                    $url = field($s, 'url');
                    return ['network' => field($s, 'name'), 'url' => $url,
                        'username' => basename(rtrim((string) parse_url($url, PHP_URL_PATH), '/'))];
                }, array_filter(field_list($p, 'socials'), 'is_array'))),
            ],
            'work' => [],
            'volunteer' => [],
            'education' => [],
            'certificates' => [],
            'publications' => [],
            'skills' => [],
            'projects' => [],
            'meta' => [
                'canonical' => site_url('/cv.json'),
                'lastModified' => gmdate('c', Content::lastModified()),
                'contact' => site_url('/contact'),
            ],
        ];

        foreach (Content::get('experience') as $x) {
            if (!is_array($x)) {
                continue;
            }
            $highlights = [];
            foreach (field_list($x, 'details') as $d) {
                $highlights[] = field($d, 'label') . ': ' . field($d, 'value');
            }
            $resume['work'][] = self::clean([
                'name' => field($x, 'organization'),
                'location' => field($x, 'location'),
                'position' => field($x, 'title'),
                'startDate' => Dates::iso(field($x, 'start')),
                'endDate' => Dates::iso(field($x, 'end')),
                'summary' => field($x, 'description'),
                'highlights' => $highlights,
            ]);
        }
        foreach (Content::get('service') as $s) {
            if (!is_array($s)) {
                continue;
            }
            $resume['volunteer'][] = self::clean([
                'organization' => field($s, 'title'),
                'position' => field($s, 'role'),
                'url' => field($s, 'url'),
                'startDate' => Dates::iso(field($s, 'start') ?: field($s, 'date')),
                'endDate' => Dates::iso(field($s, 'end')),
                'summary' => field($s, 'location'),
            ]);
        }
        foreach (Content::get('education') as $ed) {
            if (!is_array($ed)) {
                continue;
            }
            $resume['education'][] = self::clean([
                'institution' => field($ed, 'institution'),
                'studyType' => field($ed, 'degree'),
                'area' => field($ed, 'area'),
                'startDate' => Dates::iso(field($ed, 'start')),
                'endDate' => Dates::iso(field($ed, 'end')),
            ]);
        }
        $skills = Content::get('skills');
        foreach (field_list($skills, 'certifications') as $c) {
            $resume['certificates'][] = self::clean([
                'name' => field($c, 'name'), 'issuer' => field($c, 'issuer'),
                'url' => field($c, 'url'), 'date' => Dates::iso(field($c, 'date')),
            ]);
        }
        $levels = [1 => 'Beginner', 2 => 'Elementary', 3 => 'Intermediate', 4 => 'Advanced', 5 => 'Expert'];
        foreach (field_list($skills, 'skills') as $s) {
            $resume['skills'][] = self::clean([
                'name' => field($s, 'name'), 'level' => $levels[(int) field($s, 'level')] ?? '',
            ]);
        }
        foreach (Content::get('publications') as $pub) {
            if (!is_array($pub)) {
                continue;
            }
            $resume['publications'][] = self::clean([
                'name' => field($pub, 'title'), 'publisher' => field($pub, 'venue'),
                'releaseDate' => Dates::iso(field($pub, 'year')), 'url' => field($pub, 'url'),
                'summary' => 'Authors: ' . implode(', ', array_map('strval', field_list($pub, 'authors'))),
            ]);
        }
        foreach (Content::get('projects') as $proj) {
            if (!is_array($proj)) {
                continue;
            }
            $resume['projects'][] = self::clean([
                'name' => field($proj, 'name'), 'description' => field($proj, 'description'),
                'startDate' => Dates::iso(field($proj, 'start')), 'endDate' => Dates::iso(field($proj, 'end')),
                'keywords' => array_map('strval', field_list($proj, 'technologies')),
                'url' => field($proj, 'url'),
            ]);
        }
        $resume['basics'] = self::clean($resume['basics']);
        return $resume;
    }

    public static function sitemap(): string
    {
        $lastmod = gmdate('Y-m-d', Content::lastModified());
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (Sections::pages() as $page) {
            $xml .= '  <url><loc>' . e(site_url($page['path'])) . "</loc><lastmod>$lastmod</lastmod></url>\n";
        }
        return $xml . "</urlset>\n";
    }

    public static function robots(): string
    {
        return "# Humans, search engines and AI agents are all welcome.\n"
            . "User-agent: *\n"
            . "Allow: /\n"
            . "Disallow: /stats\n\n"
            . 'Sitemap: ' . site_url('/sitemap.xml') . "\n";
    }

    private static function absolute(string $url): string
    {
        return starts_with($url, '/') ? site_url($url) : $url;
    }

    /** Drop empty values (JSON Resume validators reject nulls). */
    private static function clean(array $data): array
    {
        return array_filter($data, static function ($v) {
            return $v !== null && $v !== '' && $v !== [];
        });
    }
}
