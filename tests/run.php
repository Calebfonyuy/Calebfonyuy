<?php
/**
 * Test suite: `php tests/run.php`
 *
 * Unit tests run in-process; HTTP tests start PHP's built-in server on a
 * copy of data/ and an empty private/ folder in a temp directory, so the real
 * site folders are never touched.
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$site = "$root/site";
$tmp = sys_get_temp_dir() . '/portfolio-tests-' . bin2hex(random_bytes(4));
mkdir("$tmp/data", 0777, true);
mkdir("$tmp/private", 0777, true);
foreach (glob("$site/data/*.json") as $f) {
    copy($f, "$tmp/data/" . basename($f));
}
putenv("PORTFOLIO_DATA_DIR=$tmp/data");
putenv("PORTFOLIO_PRIVATE_DIR=$tmp/private");
putenv('APP_SECRET=test-secret-0123456789abcdef');
putenv('SITE_URL=https://example.test');
putenv('STATS_USER=admin');
putenv('STATS_PASSWORD_HASH=' . password_hash('pw', PASSWORD_DEFAULT));

require "$site/app/bootstrap.php";

// The real address is read from the data file rather than written here.
$plainEmail = (string) (Content::get('profile')['email'] ?? '');

$passed = 0;
$failed = [];
function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "  ✓ $name\n";
    } catch (Throwable $e) {
        $failed[] = $name;
        echo "  ✗ $name\n      " . $e->getMessage() . "\n";
    }
}
function check($cond, string $msg = 'assertion failed'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}
function eq($expected, $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($msg ? "$msg: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

// ---------------------------------------------------------------- unit
echo "Unit\n";

test('dates format', function () {
    eq('2021', Dates::format('2021'));
    eq('August 2020', Dates::format('2020-08'));
    eq('9 October 2024', Dates::format('2024-10-09'));
    eq('Present', Dates::format('present'));
    eq('sometime', Dates::format('sometime'));
    eq('February 2024 – Present', Dates::forEntry(['start' => '2024-02', 'end' => 'present']));
    eq('December 2021', Dates::forEntry(['date' => '2021-12']));
    eq('Spring term', Dates::forEntry(['date' => '2021-12', 'date_text' => 'Spring term']));
    eq(null, Dates::parse('2021-13'));
    eq(null, Dates::parse('2021-02-30'));
    eq('2020-08', Dates::iso('2020-8'));
});

test('client classifier', function () {
    $cases = [
        'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)' => 'ai-crawler',
        'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0)' => 'ai-crawler',
        'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot' => 'ai-agent',
        'Mozilla/5.0 (compatible; Claude-User/1.0)' => 'ai-agent',
        'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)' => 'ai-crawler',
        'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' => 'search-bot',
        'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)' => 'search-bot',
        'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)' => 'social',
        'LinkedInBot/1.0 (compatible; Mozilla/5.0; Apache-HttpClient +http://www.linkedin.com)' => 'social',
        'Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)' => 'seo-bot',
        'curl/8.5.0' => 'tool',
        'python-requests/2.32.3' => 'tool',
        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/120.0 Safari/537.36' => 'tool',
        'Mozilla/5.0 (compatible; UptimeRobot/2.0; http://www.uptimerobot.com/)' => 'monitor',
        'Mozilla/5.0 (compatible; SomeNewBot/1.0)' => 'other-bot',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36' => 'human',
        'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1' => 'human',
        '' => 'unknown',
        'SomethingElse' => 'unknown',
    ];
    foreach ($cases as $ua => $class) {
        eq($class, ClientClassifier::classify($ua)[0], "UA \"$ua\"");
    }
});

test('contact validation', function () {
    $ok = ['name' => 'Ada', 'email' => 'ada@example.com', 'message' => 'Hello there, nice site!'];
    eq([], Contact::validate($ok));
    check(isset(Contact::validate(['email' => 'bad'] + $ok)['email']));
    check(isset(Contact::validate(['name' => ''] + $ok)['name']));
    check(isset(Contact::validate(['name' => "Ada\r\nBcc: x@example.com"] + $ok)['name']), 'header injection in name');
    check(isset(Contact::validate(['message' => 'short'] + $ok)['message']));
    check(isset(Contact::validate(['message' => str_repeat('x', 5001)] + $ok)['message']));
});

test('email obfuscation', function () {
    eq('jane (dot) doe (at) example (dot) com', obfuscate_email('jane.doe@example.com'));
});

test('utf-8 safe truncation', function () {
    $s = str_repeat('a', 9) . 'é';
    check(preg_match('//u', mb_substr_safe($s, 10)) === 1, 'result is valid UTF-8');
});

test('data files validate', function () {
    Content::reset();
    eq([], Sections::validate());
});

test('every section produces entries', function () {
    foreach (['teaching', 'publications', 'education', 'professional-experience', 'technical-skills', 'service', 'projects'] as $slug) {
        $n = 0;
        foreach (Sections::groups($slug) as $g) {
            $n += count($g['entries']);
        }
        check($n > 0, "$slug has no entries");
    }
});

test('JSON Resume has the main sections', function () use ($plainEmail) {
    $cv = Schema::jsonResume();
    foreach (['basics', 'work', 'education', 'skills', 'publications', 'projects'] as $k) {
        check(!empty($cv[$k]), "cv.$k empty");
    }
    check(!isset($cv['work'][0]['endDate']), 'ongoing job has no endDate');
    check(!contains((string) json_encode($cv), $plainEmail), 'plain email leaked into cv.json');
});

// ---------------------------------------------------------------- http
echo "HTTP\n";

$port = 18000 + random_int(0, 999);
$cmd = sprintf('exec %s -S 127.0.0.1:%d -t %s %s', escapeshellarg(PHP_BINARY), $port, escapeshellarg($site), escapeshellarg("$site/index.php"));
$server = proc_open($cmd, [1 => ['file', "$tmp/server.log", 'a'], 2 => ['file', "$tmp/server.log", 'a']], $pipes);
register_shutdown_function(static function () use ($server, $tmp) {
    proc_terminate($server);
    exec('rm -rf ' . escapeshellarg($tmp));
});
$base = "http://127.0.0.1:$port";
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100000);
}

/** @return array{status:int,headers:array<string,string>,body:string} */
function http(string $method, string $url, array $headers = [], ?string $body = null): array
{
    $ctx = stream_context_create(['http' => [
        'method' => $method, 'ignore_errors' => true, 'follow_location' => 0,
        'header' => implode("\r\n", array_merge(['User-Agent: curl/8.0 (portfolio tests)'], $headers)),
        'content' => $body ?? '', 'timeout' => 10,
    ]]);
    $resp = @file_get_contents($url, false, $ctx);
    $status = 0;
    $h = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m)) {
            $status = (int) $m[1];
        } elseif (contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $h[strtolower(trim($k))] = trim($v);
        }
    }
    return ['status' => $status, 'headers' => $h, 'body' => (string) $resp];
}

test('pages render full HTML without JavaScript', function () use ($base) {
    foreach (Sections::pages() as $slug => $page) {
        $r = http('GET', $base . $page['path']);
        eq(200, $r['status'], $page['path']);
        check(contains($r['body'], '<h1'), $page['path'] . ' has no h1');
        check(contains($r['body'], 'application/ld+json'), $page['path'] . ' has no JSON-LD');
    }
    $r = http('GET', "$base/professional-experience");
    check(contains($r['body'], 'Doctoral Researcher'), 'experience content missing from HTML');
});

test('no phone number and no plain email anywhere', function () use ($base, $plainEmail) {
    foreach (['/', '/contact', '/contact.md', '/llms-full.txt', '/cv.json', '/api/profile.json'] as $p) {
        $body = http('GET', $base . $p)['body'];
        check(!contains($body, '64 24 74 75'), "phone number on $p");
        check(!contains($body, $plainEmail), "plain email on $p");
    }
    check(contains(http('GET', "$base/contact")['body'], e(obfuscate_email($plainEmail))), 'obfuscated email shown');
});

test('machine formats', function () use ($base) {
    $r = http('GET', "$base/teaching.md");
    check(starts_with($r['headers']['content-type'], 'text/markdown'));
    check(starts_with($r['body'], '# Teaching'));
    $r = http('GET', "$base/teaching", ['Accept: text/markdown']);
    check(starts_with($r['headers']['content-type'], 'text/markdown'), 'Accept: text/markdown negotiates');
    $r = http('GET', "$base/teaching", ['Accept: text/html,application/xhtml+xml,*/*;q=0.8']);
    check(starts_with($r['headers']['content-type'], 'text/html'), 'browsers still get HTML');
    foreach (['/cv.json', '/api/index.json', '/api/experience.json', '/api/experience'] as $p) {
        $r = http('GET', $base . $p);
        eq(200, $r['status'], $p);
        check(is_array(json_decode($r['body'], true)), "$p is not JSON");
        eq('*', $r['headers']['access-control-allow-origin'] ?? null, "$p CORS");
    }
    check(contains(http('GET', "$base/llms.txt")['body'], 'https://example.test/cv.json'), 'llms.txt uses SITE_URL');
    check(contains(http('GET', "$base/sitemap.xml")['body'], '<loc>https://example.test/teaching</loc>'));
    check(contains(http('GET', "$base/robots.txt")['body'], 'Sitemap: https://example.test/sitemap.xml'));
});

test('routing edge cases', function () use ($base) {
    eq(404, http('GET', "$base/does-not-exist")['status']);
    eq(404, http('GET', "$base/api/secrets.json")['status']);
    eq(404, http('GET', "$base/..%2fprivate%2f.env")['status']);
    $r = http('GET', "$base/teaching/");
    eq(301, $r['status']);
    eq('/teaching', $r['headers']['location']);
    eq(405, http('POST', "$base/teaching")['status']);
    eq(405, http('DELETE', "$base/teaching")['status']);
    $r = http('HEAD', "$base/teaching");
    eq(200, $r['status']);
    eq('', $r['body']);
});

test('ETag / 304', function () use ($base) {
    $r = http('GET', "$base/teaching");
    $etag = $r['headers']['etag'] ?? '';
    check($etag !== '', 'no ETag');
    eq(304, http('GET', "$base/teaching", ["If-None-Match: $etag"])['status']);
});

test('broken JSON falls back to the last good copy', function () use ($base, $tmp, $site) {
    http('GET', "$base/teaching"); // make sure a good copy is cached
    file_put_contents("$tmp/data/teaching.json", '[{"title": "oops",, }');
    $r = http('GET', "$base/teaching");
    eq(200, $r['status']);
    check(contains($r['body'], 'Introduction to Live migration'), 'old content still served');
    $status = json_decode((string) file_get_contents("$tmp/private/cache/data-status.json"), true);
    check(!empty($status['teaching']['error']), 'error recorded');
    copy("$site/data/teaching.json", "$tmp/data/teaching.json");
    http('GET', "$base/teaching");
    $status = json_decode((string) file_get_contents("$tmp/private/cache/data-status.json"), true);
    eq(null, $status['teaching']['error'], 'error cleared after fix');
});

test('edits to JSON show up immediately', function () use ($base, $tmp) {
    $data = json_decode((string) file_get_contents("$tmp/data/presentations.json"), true);
    $data[] = ['title' => 'A brand new talk', 'event' => 'Test Conf', 'date' => '2026-11-01'];
    file_put_contents("$tmp/data/presentations.json", json_encode($data));
    check(contains(http('GET', "$base/presentations")['body'], 'A brand new talk'));
    check(contains(http('GET', "$base/presentations.md")['body'], 'A brand new talk'));
});

test('contact form', function () use ($base) {
    $form = static function (array $fields, array $headers = []) use ($base) {
        return http('POST', "$base/contact", array_merge(['Content-Type: application/x-www-form-urlencoded'], $headers), http_build_query($fields));
    };
    $sign = static function (int $t): string {
        return $t . '.' . substr(hash_hmac('sha256', "contact|$t", 'test-secret-0123456789abcdef'), 0, 32);
    };
    $valid = ['name' => 'Ada', 'email' => 'ada@example.com', 'message' => 'Hello there, nice site!', 'token' => $sign(time() - 10), 'website' => ''];

    eq(400, $form(['token' => ''] + $valid, ['Accept: application/json'])['status'], 'missing token');
    eq(400, $form(['token' => $sign(time())] + $valid, ['Accept: application/json'])['status'], 'too fast');
    eq(400, $form(['token' => $sign(time() - 90000)] + $valid, ['Accept: application/json'])['status'], 'expired');

    $r = $form(['email' => 'nope'] + $valid, ['Accept: application/json']);
    eq(422, $r['status'], 'invalid email');
    check(isset(json_decode($r['body'], true)['errors']['email']));

    $r = $form(['email' => 'nope'] + $valid); // no-JS path re-renders the page
    eq(422, $r['status']);
    check(contains($r['body'], 'aria-invalid="true"') && contains($r['body'], 'value="Ada"'), 'errors + old input shown');

    eq(200, $form(['website' => 'http://spam.example'] + $valid, ['Accept: application/json'])['status'], 'honeypot gets fake success');

    // No mail settings in tests → sending fails with a safe message.
    $r = $form($valid, ['Accept: application/json']);
    eq(500, $r['status']);
    check(!contains($r['body'], 'MAIL_'), 'internal error details leaked');

    for ($i = 0; $i < 5; $i++) {
        $r = $form($valid, ['Accept: application/json']);
    }
    eq(429, $r['status'], 'rate limited after 5 per hour');
});

test('stats page', function () use ($base) {
    eq(401, http('GET', "$base/stats")['status']);
    eq(401, http('GET', "$base/stats", ['Authorization: Basic ' . base64_encode('admin:wrong')])['status']);
    $r = http('GET', "$base/stats?format=json", ['Authorization: Basic ' . base64_encode('admin:pw')]);
    eq(200, $r['status']);
    $s = json_decode($r['body'], true);
    check($s['total'] > 10, 'requests were logged');
    check(isset($s['by_class']['tool']), 'classified as tool');
    check(!empty($s['contact']), 'contact events counted');
    check(contains(http('GET', "$base/stats", ['Authorization: Basic ' . base64_encode('admin:pw')])['body'], 'By client type'));
});

test('access log has no raw IP', function () use ($tmp) {
    $log = (string) file_get_contents("$tmp/private/logs/access-" . gmdate('Y-m') . '.jsonl');
    check($log !== '', 'log is empty');
    check(!contains($log, '127.0.0.1'), 'raw IP written to log');
    $first = json_decode((string) strtok($log, "\n"), true);
    check(($first['ip'] ?? null) === '127.0.0.0', 'truncated IP missing: ' . json_encode($first['ip'] ?? null));
    foreach (['ts', 'method', 'path', 'status', 'class', 'visitor'] as $k) {
        check(array_key_exists($k, $first), "log line missing $k");
    }
});

echo "\n$passed passed, " . count($failed) . " failed\n";
exit($failed ? 1 : 0);
