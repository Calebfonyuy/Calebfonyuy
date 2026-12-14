<?php
declare(strict_types=1);

/**
 * Labels a request by its User-Agent. Rules are checked in order and the
 * first matching token wins, so more specific tokens come first.
 * Add new bots here as they show up in the logs.
 */
final class ClientClassifier
{
    public const RULES = [
        'ai-agent' => [
            // Fetches made live on behalf of a user's question.
            'ChatGPT-User', 'Claude-User', 'Perplexity-User', 'MistralAI-User', 'DuckAssistBot',
            'Meta-ExternalFetcher', 'Google-Agent',
        ],
        'ai-crawler' => [
            // Crawlers collecting training data or building AI search indexes.
            'GPTBot', 'OAI-SearchBot', 'ClaudeBot', 'Claude-SearchBot', 'Claude-Web', 'anthropic-ai',
            'PerplexityBot', 'Google-CloudVertexBot', 'GoogleOther', 'Applebot-Extended', 'Bytespider',
            'CCBot', 'Meta-ExternalAgent', 'FacebookBot', 'Amazonbot', 'cohere-ai',
            'cohere-training-data-crawler', 'YouBot', 'Diffbot', 'AI2Bot', 'Ai2Bot-Dolma', 'ImagesiftBot',
            'Timpibot', 'omgili', 'webzio', 'PanguBot', 'Kangaroo Bot', 'Novellum', 'TikTokSpider',
            'PetalBot', 'iaskspider',
        ],
        'search-bot' => [
            'Googlebot', 'Google-InspectionTool', 'Storebot-Google', 'bingbot', 'BingPreview', 'DuckDuckBot',
            'YandexBot', 'Baiduspider', 'Applebot', 'Slurp', 'SeznamBot', 'Qwantbot', 'MojeekBot',
            'Sogou', 'Exabot', 'ia_archiver', 'archive.org_bot',
        ],
        'social' => [
            'facebookexternalhit', 'Twitterbot', 'LinkedInBot', 'Slackbot', 'Slack-ImgProxy', 'Discordbot',
            'WhatsApp', 'TelegramBot', 'Pinterestbot', 'redditbot', 'Mastodon', 'SkypeUriPreview', 'Embedly',
        ],
        'seo-bot' => [
            'AhrefsBot', 'SemrushBot', 'MJ12bot', 'DotBot', 'BLEXBot', 'DataForSeoBot', 'serpstatbot',
            'Barkrowler', 'SeekportBot', 'Screaming Frog',
        ],
        'monitor' => [
            'UptimeRobot', 'Pingdom', 'StatusCake', 'Better Uptime', 'Site24x7', 'Checkly', 'Uptime-Kuma',
        ],
        'tool' => [
            'curl/', 'Wget', 'python-requests', 'python-httpx', 'aiohttp', 'Python-urllib', 'Go-http-client',
            'node-fetch', 'undici', 'axios', 'okhttp', 'Java/', 'libwww-perl', 'PostmanRuntime', 'HTTPie',
            'Scrapy', 'HeadlessChrome', 'PhantomJS', 'Puppeteer', 'Playwright', 'reqwest', 'Dart/', 'Ruby',
        ],
    ];

    /** @return array{0:string,1:?string} [class, matched bot token] */
    public static function classify(string $userAgent): array
    {
        $ua = trim($userAgent);
        if ($ua === '') {
            return ['unknown', null];
        }
        foreach (self::RULES as $class => $tokens) {
            foreach ($tokens as $token) {
                if (stripos($ua, $token) !== false) {
                    return [$class, $token];
                }
            }
        }
        if (preg_match('/bot\b|crawl|spider|slurp|fetcher|scanner/i', $ua)) {
            return ['other-bot', null];
        }
        if (stripos($ua, 'Mozilla/') === 0) {
            return ['human', null];
        }
        return ['unknown', null];
    }
}
