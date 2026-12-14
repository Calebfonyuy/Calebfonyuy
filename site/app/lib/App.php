<?php
declare(strict_types=1);

/** Front controller: routes every non-asset request, sends the response, then logs it. */
final class App
{
    /** JSON files exposed under /api/<name>.json (also /api/<name> for the old API's URLs). */
    private const API = [
        'profile' => 'profile', 'education' => 'education', 'experience' => 'experience',
        'projects' => 'projects', 'publications' => 'publications', 'presentations' => 'presentations',
        'teaching' => 'teaching', 'service' => 'service', 'skills' => 'skills', 'gallery' => 'gallery',
    ];

    public function run(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path = self::path();

        try {
            $response = $this->dispatch($method, $path);
        } catch (Throwable $e) {
            error_log('Unhandled: ' . $e);
            $response = Response::html(View::render('error', ['code' => 500,
                'message' => 'Something went wrong on our side. Please try again later.']), 500)->noStore();
        }

        $response->send($method);
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request(); // reply to the visitor first, then write the log
        }
        if ($response->log) {
            AccessLog::write($method, $path, $response);
        }
    }

    /** Request path, decoded and normalised. */
    public static function path(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
        if ($path === '' || $path[0] !== '/' || contains($path, "\0")) {
            return '/';
        }
        return (string) preg_replace('#/{2,}#', '/', $path);
    }

    public function dispatch(string $method, string $path): Response
    {
        if ($method === 'OPTIONS') {
            $r = new Response(204, '', ['Allow' => 'GET, HEAD, POST, OPTIONS', 'Access-Control-Allow-Origin' => '*',
                'Access-Control-Allow-Methods' => 'GET, HEAD, OPTIONS'], 'options');
            $r->cacheable = false;
            return $r;
        }
        if ($method === 'POST') {
            return $path === '/contact' ? $this->contactPost() : $this->methodNotAllowed('GET, HEAD');
        }
        if ($method !== 'GET' && $method !== 'HEAD') {
            return $this->methodNotAllowed('GET, HEAD, POST');
        }

        // Canonical URLs have no trailing slash (and no /index.html).
        if ($path !== '/' && ends_with($path, '/')) {
            return Response::redirect(rtrim($path, '/') . self::query());
        }
        if ($path === '/index.html' || $path === '/index.php') {
            return Response::redirect('/' . self::query());
        }

        switch ($path) {
            case '/robots.txt':
                return Response::text(Schema::robots());
            case '/sitemap.xml':
                return Response::xml(Schema::sitemap());
            case '/llms.txt':
                return Response::text(Markdown::llmsTxt());
            case '/llms-full.txt':
                return Response::text(Markdown::full());
            case '/index.md':
                return Response::markdown(Markdown::home());
            case '/cv.json':
                return Response::json(Schema::jsonResume());
            case '/api':
            case '/api/index.json':
                return Response::json($this->apiIndex());
            case '/contact/thanks':
                return Response::html(View::page('contact', View::render('thanks'), ['title' => 'Message sent', 'noindex' => true]));
            case '/stats':
                return $this->stats();
        }

        if (preg_match('#^/api/([a-z]+)(\.json)?$#', $path, $m) && isset(self::API[$m[1]])) {
            return Response::json(Sections::publicData(self::API[$m[1]]));
        }
        if (preg_match('#^/([a-z-]+)\.md$#', $path, $m)) {
            $slug = $m[1] === 'index' ? 'home' : $m[1];
            if (isset(Sections::pages()[$slug])) {
                return Response::markdown(Markdown::page($slug));
            }
        }

        $slug = Sections::byPath($path);
        if ($slug !== null) {
            if (self::prefersMarkdown()) {
                return Response::markdown(Markdown::page($slug));
            }
            return $this->page($slug);
        }

        return $this->notFound();
    }

    private function page(string $slug, array $contactState = []): Response
    {
        $pages = Sections::pages();
        $path = $pages[$slug]['path'];
        $opts = [
            'path' => $path,
            'markdown' => $slug === 'home' ? '/index.md' : "$path.md",
            'json' => '/api/' . $pages[$slug]['data'] . '.json',
        ];
        switch ($slug) {
            case 'home':
                $body = View::render('home', ['profile' => Sections::publicProfile(), 'pages' => $pages]);
                break;
            case 'contact':
                $body = View::render('contact', $contactState + [
                    'profile' => Sections::publicProfile(), 'old' => [], 'errors' => [], 'notice' => null, 'token' => Contact::token(),
                ]);
                break;
            case 'photography':
                $body = View::render('photography', ['photos' => Content::get('gallery')]);
                $opts['jsonld'] = [Schema::gallery()];
                break;
            default:
                $body = View::render('section', ['title' => $pages[$slug]['title'], 'groups' => Sections::groups($slug)]);
                if ($slug === 'publications') {
                    $opts['jsonld'] = Schema::publications();
                }
        }
        $response = Response::html(View::page($slug, $body, $opts));
        if ($contactState) {
            $response->noStore();
        }
        return $response;
    }

    private function contactPost(): Response
    {
        $in = Contact::input();
        $result = Contact::handle($in);
        $wantsJson = stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
            || stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false;

        if ($wantsJson) {
            $response = Response::json(['ok' => $result['ok'], 'message' => $result['message'], 'errors' => (object) $result['errors']], $result['status']);
        } elseif ($result['ok']) {
            $response = Response::redirect('/contact/thanks', 303);
        } else {
            $response = $this->page('contact', [
                'old' => ['name' => $in['name'], 'email' => $in['email'], 'message' => $in['message']],
                'errors' => $result['errors'],
                'notice' => $result['message'],
            ]);
            $response->status = $result['status'];
        }
        $response->noStore();
        $response->event = 'contact:' . $result['event'];
        return $response;
    }

    private function stats(): Response
    {
        if (!Stats::enabled()) {
            return $this->notFound();
        }
        if (!Stats::authorized()) {
            $r = new Response(401, "Authentication required.\n", [
                'WWW-Authenticate' => 'Basic realm="Site statistics", charset="UTF-8"',
                'Content-Type' => 'text/plain; charset=utf-8',
            ], 'error');
            $r->cacheable = false;
            $r->log = false;
            return $r;
        }
        $months = Stats::months();
        $month = (string) ($_GET['month'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = gmdate('Y-m');
        }
        $data = Stats::compute($month);
        $data['data_status'] = Content::status();
        $data['data_problems'] = Sections::validate();

        if (($_GET['format'] ?? '') === 'json') {
            $r = Response::json($data);
        } else {
            $r = Response::html(View::page('stats', View::render('stats', ['s' => $data, 'months' => $months]), [
                'title' => 'Statistics', 'noindex' => true,
            ]));
            $r->headers['X-Robots-Tag'] = 'noindex, nofollow';
        }
        $r->noStore();
        $r->log = false; // don't count yourself
        return $r;
    }

    private function notFound(): Response
    {
        return Response::html(View::page('404', View::render('error', [
            'code' => 404, 'message' => 'Sorry, the page you are looking for does not exist.',
        ]), ['title' => 'Page not found', 'noindex' => true]), 404);
    }

    private function methodNotAllowed(string $allow): Response
    {
        $r = new Response(405, "Method not allowed.\n", ['Allow' => $allow, 'Content-Type' => 'text/plain; charset=utf-8'], 'error');
        $r->cacheable = false;
        return $r;
    }

    private function apiIndex(): array
    {
        $endpoints = [];
        foreach (array_keys(self::API) as $name) {
            $endpoints[$name] = site_url("/api/$name.json");
        }
        $pages = [];
        foreach (Sections::pages() as $slug => $page) {
            $pages[$slug] = [
                'title' => $page['title'],
                'html' => site_url($page['path']),
                'markdown' => site_url($slug === 'home' ? '/index.md' : $page['path'] . '.md'),
            ];
        }
        return [
            'description' => 'Read-only JSON data behind ' . site_url('/') . '. CORS is open; no authentication.',
            'endpoints' => $endpoints,
            'cv' => site_url('/cv.json'),
            'llms_txt' => site_url('/llms.txt'),
            'pages' => $pages,
            'last_modified' => gmdate('c', Content::lastModified()),
        ];
    }

    /** True when the client asks for Markdown in preference to HTML (e.g. Accept: text/markdown). */
    private static function prefersMarkdown(): bool
    {
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        if (!contains($accept, 'text/markdown')) {
            return false;
        }
        $q = static function (string $type) use ($accept): float {
            if (!preg_match('#(?:^|,)\s*' . preg_quote($type, '#') . '\s*(;[^,]*)?#', $accept, $m)) {
                return 0.0;
            }
            return isset($m[1]) && preg_match('/q=([0-9.]+)/', $m[1], $qm) ? (float) $qm[1] : 1.0;
        };
        return $q('text/markdown') > $q('text/html');
    }

    private static function query(): string
    {
        $q = (string) ($_SERVER['QUERY_STRING'] ?? '');
        return $q === '' ? '' : "?$q";
    }
}
