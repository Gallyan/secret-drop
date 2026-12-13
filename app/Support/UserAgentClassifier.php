<?php

namespace App\Support;

/** Tells bots, AI apps and device types apart from a User-Agent header, for the anonymous stats. */
class UserAgentClassifier
{
    /** @var array<int, string> */
    private const BOT_PATTERNS = [
        'bot', 'crawl', 'spider', 'slurp', 'mediapartners',
        'lighthouse', 'pagespeed', 'headlesschrome', 'phantomjs',
        'curl', 'wget', 'python-', 'go-http', 'java/', 'ruby',
        'perl', 'libwww', 'apache-http', 'node-fetch', 'axios',
        'postman', 'insomnia', 'httpclient', 'scrapy', 'semrush',
        'ahrefs', 'mj12bot', 'dotbot', 'yandex', 'baidu',
        // UAs sans mot-clé évident
        'googledocs', 'google web preview', 'prefetch proxy',
        'l9scan', 'paloaltonetworks', 'meta-web',
    ];

    /** @var array<string, string> */
    private const BOT_NAMES = [
        // Google (patterns spécifiques avant googlebot)
        'google-extended' => 'Google Gemini',
        'google-inspectiontool' => 'Google Inspection',
        'adsbot-google' => 'Google Ads',
        'mediapartners-google' => 'Google AdSense',
        'googlebot-image' => 'Google Images',
        'googlebot-video' => 'Google Video',
        'googlebot-news' => 'Google News',
        'googlebot' => 'Googlebot',
        'googleother' => 'Google Other',
        'googledocs' => 'Google Docs',
        'google web preview' => 'Google Preview',
        'prefetch proxy' => 'Chrome Prefetch',
        // Autres moteurs de recherche
        'bingbot' => 'Bingbot',
        'msnbot' => 'Bingbot',
        'slurp' => 'Yahoo',
        'duckduckbot' => 'DuckDuckGo',
        'qwantify' => 'Qwant',
        'mojeekbot' => 'Mojeek',
        'bravebot' => 'Brave',
        'kagibot' => 'Kagi',
        'youbot' => 'You.com',
        'baiduspider' => 'Baidu',
        'yandexbot' => 'Yandex',
        'yandex.com/bots' => 'Yandex',
        'seznambot' => 'Seznam',
        'yeti' => 'Naver',
        'sogou' => 'Sogou',
        // Apple (extended avant applebot)
        'applebot-extended' => 'Apple Intelligence',
        'applebot' => 'Apple',
        // IA / LLM
        'oai-searchbot' => 'OpenAI Search',
        'chatgpt-user' => 'OpenAI',
        'gptbot' => 'OpenAI',
        'anthropic-ai' => 'Anthropic Training',
        'claudebot' => 'Anthropic',
        'claude-web' => 'Anthropic',
        'perplexitybot' => 'Perplexity',
        'ccbot' => 'Common Crawl',
        'cohere-ai' => 'Cohere',
        'meta-externalagent' => 'Meta AI',
        'meta-webindexer' => 'Meta AI',
        'diffbot' => 'Diffbot',
        'mistralai-user' => 'Mistral',
        'amazonbot' => 'Amazon',
        'bytespider' => 'ByteDance',
        'tiktokspider' => 'TikTok',
        'petalbot' => 'Huawei',
        'linkupbot' => 'Linkup',
        'yisouspider' => 'Yisou',
        'coccocbot' => 'Cốc Cốc',
        // Réseaux sociaux
        'facebot' => 'Facebook',
        'facebookexternalhit' => 'Facebook',
        'twitterbot' => 'Twitter',
        'linkedinbot' => 'LinkedIn',
        'telegrambot' => 'Telegram',
        'whatsapp' => 'WhatsApp',
        'discordbot' => 'Discord',
        'slackbot' => 'Slack',
        'pinterestbot' => 'Pinterest',
        'redditbot' => 'Reddit',
        'blueskybot' => 'Bluesky',
        // SEO
        'semrushbot' => 'SEMrush',
        'ahrefsbot' => 'Ahrefs',
        'mj12bot' => 'Majestic',
        'dotbot' => 'Moz',
        'rogerbot' => 'Moz',
        'blexbot' => 'WebMeUp',
        'seranking' => 'SE Ranking',
        'serpstatbot' => 'Serpstat',
        'dataforseobot' => 'DataForSEO',
        'halobot' => 'Haloscan',
        'barkrowler' => 'Babbar',
        'iboubot' => 'Ibou',
        'awariobot' => 'Awario',
        'imagesiftbot' => 'ImageSift',
        // Monitoring
        'uptimerobot' => 'UptimeRobot',
        'feedly' => 'Feedly',
        // Sécurité
        'l9scan' => 'LeakIX',
        'leakix' => 'LeakIX',
        'bitsightbot' => 'BitSight',
        'paloaltonetworks' => 'Palo Alto',
        'aliyunsecbot' => 'Aliyun Security',
        // Divers
        '360spider' => 'Qihoo 360',
        'zoominfobot' => 'ZoomInfo',
        'semanticscholar' => 'Semantic Scholar',
        'bnf.fr_bot' => 'BnF',
        'snap url preview' => 'Snapchat',
        // Outils
        'lighthouse' => 'Lighthouse',
        'pagespeed' => 'PageSpeed',
        'headlesschrome' => 'HeadlessChrome',
        'curl' => 'curl',
        'wget' => 'wget',
        'python-requests' => 'Python',
        'python-urllib' => 'Python',
        'scrapy' => 'Scrapy',
        'go-http-client' => 'Go',
        'node-fetch' => 'Node.js',
        'axios' => 'Axios',
        'postman' => 'Postman',
    ];

    /** @var array<string, string> */
    private const AI_APP_PATTERNS = [
        'chatgpt/' => '(chatgpt-app)',
        'perplexity/' => '(perplexity-app)',
        'claude/' => '(claude-app)',
    ];

    public function isBot(string $userAgent): bool
    {
        $userAgent = strtolower($userAgent);

        if ($userAgent === '') {
            return true;
        }

        foreach (self::BOT_PATTERNS as $pattern) {
            if (str_contains($userAgent, $pattern)) {
                return true;
            }
        }

        return false;
    }

    public function detectAiApp(string $userAgent): ?string
    {
        $ua = strtolower($userAgent);

        foreach (self::AI_APP_PATTERNS as $pattern => $domain) {
            if (str_contains($ua, $pattern)) {
                return $domain;
            }
        }

        return null;
    }

    public function detectDevice(string $userAgent): string
    {
        $ua = strtolower($userAgent);

        if (str_contains($ua, 'tablet') || str_contains($ua, 'ipad')) {
            return 'tablet';
        }

        if (str_contains($ua, 'mobile') || str_contains($ua, 'android') || str_contains($ua, 'iphone')) {
            return 'mobile';
        }

        return 'desktop';
    }

    public function identifyBot(string $userAgent): string
    {
        $ua = strtolower($userAgent);

        foreach (self::BOT_NAMES as $pattern => $name) {
            if (str_contains($ua, $pattern)) {
                return $name;
            }
        }

        return 'Other';
    }
}
