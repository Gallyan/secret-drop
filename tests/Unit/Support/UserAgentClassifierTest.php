<?php

namespace Tests\Unit\Support;

use App\Support\UserAgentClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UserAgentClassifierTest extends TestCase
{
    private const HUMAN_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120';

    private UserAgentClassifier $classifier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->classifier = new UserAgentClassifier();
    }

    /** Vérifie la détection des user-agents de bots. */
    public function testDetectsBotUserAgents(): void
    {
        $this->assertTrue($this->classifier->isBot('Googlebot/2.1'));
        $this->assertTrue($this->classifier->isBot('Mozilla/5.0 (compatible; bingbot/2.0)'));
        $this->assertTrue($this->classifier->isBot('python-requests/2.28'));
        $this->assertTrue($this->classifier->isBot('curl/7.88'));
        $this->assertTrue($this->classifier->isBot(''));
    }

    /** Vérifie la détection des bots qui ne contiennent pas "bot"/"crawl"/"spider". */
    public function testDetectsStealthBotUserAgents(): void
    {
        $this->assertTrue($this->classifier->isBot(
            'Mozilla/5.0 (compatible; GoogleDocs; apps-spreadsheets; +http://docs.google.com)'
        ));
        $this->assertTrue($this->classifier->isBot('Chrome Privacy Preserving Prefetch Proxy'));
        $this->assertTrue($this->classifier->isBot(
            'Mozilla/5.0 (l9scan/2.0; +https://leakix.net)'
        ));
        $this->assertTrue($this->classifier->isBot(
            'Hello from Palo Alto Networks, find out more about our scans in https://docs-cortex.paloaltonetworks.com/'
        ));
        $this->assertTrue($this->classifier->isBot(
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko; Google Web Preview) Chrome/141.0'
        ));
    }

    /** Vérifie l'identification des bots spécifiques. */
    public function testIdentifiesSpecificBots(): void
    {
        $this->assertSame('Google Docs', $this->classifier->identifyBot(
            'Mozilla/5.0 (compatible; GoogleDocs; apps-spreadsheets; +http://docs.google.com)'
        ));
        $this->assertSame('Google Images', $this->classifier->identifyBot('Googlebot-Image/1.0'));
        $this->assertSame('Google Other', $this->classifier->identifyBot(
            'Mozilla/5.0 AppleWebKit/537.36 (compatible; GoogleOther) Chrome/141'
        ));
        $this->assertSame('UptimeRobot', $this->classifier->identifyBot(
            'Mozilla/5.0+(compatible; UptimeRobot/2.0; http://www.uptimerobot.com/)'
        ));
        $this->assertSame('Linkup', $this->classifier->identifyBot(
            'LinkupBot/1.0 (LinkupBot for web indexing; https://linkup.so/bot; bot@linkup.so)'
        ));
        $this->assertSame('LeakIX', $this->classifier->identifyBot(
            'Mozilla/5.0 (l9scan/2.0; +https://leakix.net)'
        ));
        $this->assertSame('Chrome Prefetch', $this->classifier->identifyBot(
            'Chrome Privacy Preserving Prefetch Proxy'
        ));
    }

    /** Vérifie qu'un bot absent du catalogue est regroupé sous « Other ». */
    public function testIdentifiesUnknownBotAsOther(): void
    {
        $this->assertSame('Other', $this->classifier->identifyBot('AcmeCrawler/3.1 (+https://acme.test/crawler)'));
    }

    /** Vérifie la détection des user-agents humains. */
    public function testDetectsHumanUserAgents(): void
    {
        $this->assertFalse($this->classifier->isBot(self::HUMAN_UA));
        $this->assertFalse($this->classifier->isBot('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) Safari/605'));
        $this->assertFalse($this->classifier->isBot('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Firefox/120'));
    }

    /** @return array<string, array{string, string}> */
    public static function deviceUserAgents(): array
    {
        return [
            'iPad' => ['Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) Safari/604', 'tablet'],
            'tablette Android' => ['Mozilla/5.0 (Linux; Android 14; SM-X710 Tablet) Chrome/120', 'tablet'],
            'iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) Safari/605', 'mobile'],
            'téléphone Android' => ['Mozilla/5.0 (Linux; Android 14; Pixel 8) Chrome/120 Mobile', 'mobile'],
            'Android sans le mot Mobile' => ['Mozilla/5.0 (Linux; Android 14; Pixel 8) Chrome/120', 'mobile'],
            'poste Windows' => [self::HUMAN_UA, 'desktop'],
            'poste macOS' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Firefox/120', 'desktop'],
        ];
    }

    /** Vérifie la classification tablette, mobile ou ordinateur selon le user-agent. */
    #[DataProvider('deviceUserAgents')]
    public function testClassifiesDeviceFromUserAgent(string $userAgent, string $expectedDevice): void
    {
        $this->assertSame($expectedDevice, $this->classifier->detectDevice($userAgent));
    }

    /** Vérifie la détection des apps IA. */
    public function testDetectsAiApps(): void
    {
        $this->assertSame('(chatgpt-app)', $this->classifier->detectAiApp(
            'ChatGPT/1.2025.287 (iOS 18.6.2; iPhone17,1; build 18608390057)'
        ));
        $this->assertSame('(chatgpt-app)', $this->classifier->detectAiApp(
            'ChatGPT/1.2025.258 (Windows_NT 10.0.26200; x86_64) Electron/37.4.0'
        ));
        $this->assertSame('(perplexity-app)', $this->classifier->detectAiApp('Perplexity/1.0 (iOS 18)'));
        $this->assertSame('(claude-app)', $this->classifier->detectAiApp('Claude/1.0 (iOS)'));
        $this->assertNull($this->classifier->detectAiApp(self::HUMAN_UA));
    }
}
