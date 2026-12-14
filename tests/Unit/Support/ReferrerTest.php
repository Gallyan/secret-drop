<?php

namespace Tests\Unit\Support;

use App\Support\Referrer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

class ReferrerTest extends TestCase
{
    private const APP_URL = 'https://secret.example';

    /** @return array<string, array{string, string}> */
    public static function referrers(): array
    {
        return [
            'accès direct' => ['', ''],
            'domaine externe' => ['https://news.ycombinator.com/item?id=1', 'news.ycombinator.com'],
            'préfixe www retiré et casse normalisée' => ['https://WWW.Google.com/search?q=secret', 'google.com'],
            'point final ignoré' => ['https://google.com./search', 'google.com'],
            'URL sans hôte' => ['/relative/path', ''],
            'URL mal formée rejetée par parse_url' => ['http:///broken', ''],
            'hôte tronqué à 100 caractères' => ['https://'.str_repeat('a', 120).'.example/', str_repeat('a', 100)],
            'hôte de 253 caractères, la longueur maximale' => ['https://'.str_repeat('abcdefghi.', 24).'abcdefghijklm/', str_repeat('abcdefghi.', 10)],
            'domaine du site, avec www' => ['https://www.secret.example/fr/faq', ''],
        ];
    }

    /** Vérifie le domaine compté pour un referer, vide pour un accès direct ou interne. */
    #[DataProvider('referrers')]
    public function testExtractsTheCountedDomain(string $referrer, string $expectedDomain): void
    {
        $this->assertSame($expectedDomain, Referrer::domain($referrer, self::APP_URL));
    }

    /** @return array<string, array{string}> */
    public static function invalidHosts(): array
    {
        return [
            'caractères interdits encodés' => ['https://evil%3Cscript%3E.example/'],
            'soulignés' => ['https://bad_host.example/'],
            'IPv6 externe' => ['https://[2001:db8::1]/'],
            'hôte de plus de 253 caractères' => ['https://'.str_repeat('abcdefghi.', 26).'example/'],
            'label vide' => ['https://foo..example/'],
        ];
    }

    /** Vérifie qu'un hôte qui n'est pas un nom d'hôte valide n'est pas compté. */
    #[DataProvider('invalidHosts')]
    public function testInvalidHostIsNotCounted(string $referrer): void
    {
        $this->assertNull(Referrer::domain($referrer, self::APP_URL));
    }

    /** Vérifie qu'un nom de domaine internationalisé est compté sous sa forme punycode. */
    #[RequiresPhpExtension('intl')]
    public function testInternationalizedDomainIsCountedAsPunycode(): void
    {
        $this->assertSame('xn--bcher-kva.example', Referrer::domain('https://www.Bücher.example/page', self::APP_URL));
    }

    /** Vérifie qu'en local un referer 127.0.0.1 compte comme interne quand l'app tourne sur localhost. */
    public function testLoopbackReferrerIsInternalForALocalApp(): void
    {
        $this->assertSame('', Referrer::domain('http://127.0.0.1:8000/fr', 'http://localhost'));
    }
}
