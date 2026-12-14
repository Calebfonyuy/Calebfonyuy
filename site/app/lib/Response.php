<?php
declare(strict_types=1);

final class Response
{
    /** @var int */
    public $status;
    /** @var string */
    public $body;
    /** @var array<string,string> */
    public $headers;
    /** @var string short label for the access log: html, md, json, txt, xml, redirect, error */
    public $kind;
    /** @var bool whether this response may be cached / answered with 304 */
    public $cacheable = true;
    /** @var bool whether to write an access-log line */
    public $log = true;
    /** @var string|null extra event name for the access log, e.g. "contact:sent" */
    public $event = null;
    /** @var int bytes actually sent (set by send()) */
    public $bytesSent = 0;

    public function __construct(int $status, string $body, array $headers, string $kind)
    {
        $this->status = $status;
        $this->body = $body;
        $this->headers = $headers;
        $this->kind = $kind;
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($status, $body, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' https: data:; style-src 'self'; "
                . "script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'",
            'Vary' => 'Accept',
        ], $status >= 400 ? 'error' : 'html');
    }

    public static function markdown(string $body, int $status = 200): self
    {
        return self::open(new self($status, $body, ['Content-Type' => 'text/markdown; charset=utf-8', 'Vary' => 'Accept'], 'md'));
    }

    public static function text(string $body, string $kind = 'txt'): self
    {
        return self::open(new self(200, $body, ['Content-Type' => 'text/plain; charset=utf-8'], $kind));
    }

    public static function xml(string $body): self
    {
        return self::open(new self(200, $body, ['Content-Type' => 'application/xml; charset=utf-8'], 'xml'));
    }

    public static function json($data, int $status = 200): self
    {
        return self::open(new self($status, json_out($data) . "\n", ['Content-Type' => 'application/json; charset=utf-8'], 'json'));
    }

    public static function redirect(string $location, int $status = 301): self
    {
        $r = new self($status, '', ['Location' => $location], 'redirect');
        $r->cacheable = false;
        return $r;
    }

    public function noStore(): self
    {
        $this->cacheable = false;
        return $this;
    }

    public function send(string $method): void
    {
        $headers = $this->headers + [
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'X-Frame-Options' => 'DENY',
        ];
        $status = $this->status;
        $body = $this->body;

        if ($this->cacheable && $status === 200) {
            $etag = '"' . md5($body) . '"';
            $headers['ETag'] = $etag;
            $headers['Cache-Control'] = 'public, max-age=300';
            $inm = $_SERVER['HTTP_IF_NONE_MATCH'] ?? '';
            if ($inm !== '' && in_array($etag, array_map('trim', explode(',', str_replace('W/', '', $inm))), true)) {
                $status = 304;
                $body = '';
            }
        } else {
            $headers['Cache-Control'] = 'no-store';
        }

        if (!headers_sent()) {
            http_response_code($status);
            foreach ($headers as $name => $value) {
                header("$name: $value");
            }
            if ($status !== 304) {
                header('Content-Length: ' . strlen($body));
            }
        }
        $this->status = $status;
        if ($method !== 'HEAD' && $body !== '') {
            echo $body;
            $this->bytesSent = strlen($body);
        }
    }

    /** Machine-readable formats may be fetched cross-origin (by browser-based agents and tools). */
    private static function open(self $r): self
    {
        $r->headers['Access-Control-Allow-Origin'] = '*';
        return $r;
    }
}
