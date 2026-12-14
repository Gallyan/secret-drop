<?php

namespace Tests\Unit;

use App\Services\PageviewService;
use Tests\TestCase;

class PageviewServiceTest extends TestCase
{
    private const HUMAN_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120';

    private PageviewService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = $this->app->make(PageviewService::class);
    }

    /** Vérifie que deux vues identiques incrémentent la même ligne de pageview. */
    public function testTrackIncrementsExistingPageview(): void
    {
        $this->travelTo('2026-09-15 10:45:00');

        $this->service->track('home', self::HUMAN_UA, 'fr-FR', -60, 'fr');
        $this->service->track('home', self::HUMAN_UA, 'fr-FR', -60, 'fr');

        $this->assertDatabaseCount('stats_pageviews', 1);
        $this->assertDatabaseHas('stats_pageviews', [
            'date' => '2026-09-15',
            'page' => 'home',
            'is_bot' => false,
            'hour' => 10,
            'country' => 'FR',
            'locale' => 'fr',
            'count' => 2,
        ]);
        $this->assertDatabaseHas('stats_devices', ['device_type' => 'desktop', 'count' => 2]);
    }

    /** Vérifie qu'un bot incrémente stats_bots par nom et ne crée ni device ni heure locale. */
    public function testTrackBotUpsertsBotStatsWithoutDeviceOrLocalHour(): void
    {
        $this->travelTo('2026-09-15 10:45:00');

        $this->service->track('home', 'Googlebot/2.1', 'en-US', 0);
        $this->service->track('home', 'Googlebot/2.1', 'en-US', 0);

        $this->assertDatabaseCount('stats_bots', 1);
        $this->assertDatabaseHas('stats_bots', ['date' => '2026-09-15', 'bot_name' => 'Googlebot', 'count' => 2]);
        $this->assertDatabaseHas('stats_pageviews', ['page' => 'home', 'is_bot' => true, 'count' => 2]);
        $this->assertDatabaseCount('stats_devices', 0);
        $this->assertDatabaseCount('stats_local_hours', 0);
    }

    /** Vérifie que les apps IA sont taguées comme pseudo-referrer, même avec un referer réel. */
    public function testTrackTagsAiAppAsReferrer(): void
    {
        $this->service->track(
            'home',
            'ChatGPT/1.2025.287 (iOS 18.6.2; iPhone17,1; build 18608390057)',
            'en-US',
            0,
            '',
            'https://news.example.org/article'
        );

        $this->assertDatabaseCount('stats_referrers', 1);
        $this->assertDatabaseHas('stats_referrers', [
            'referrer_domain' => '(chatgpt-app)',
            'is_bot' => false,
        ]);
    }

    /** Vérifie que les apps IA restent comptées comme humains côté device. */
    public function testTrackAiAppIsNotBot(): void
    {
        $ua = 'ChatGPT/1.2025.287 (iOS 18.6.2; iPhone17,1; build 18608390057)';

        $this->service->track('home', $ua, 'en-US', 0);

        $this->assertDatabaseHas('stats_pageviews', [
            'page' => 'home',
            'is_bot' => false,
        ]);
        $this->assertDatabaseHas('stats_devices', [
            'device_type' => 'mobile',
        ]);
    }

    /** Vérifie qu'un accès direct est compté sous le pseudo-domaine (direct). */
    public function testTrackRecordsDirectVisitAsDirect(): void
    {
        $this->service->track('home', self::HUMAN_UA, 'en-US', 0, 'en');

        $this->assertDatabaseHas('stats_referrers', ['referrer_domain' => '(direct)', 'is_bot' => false]);
    }

    /** Vérifie qu'un referer dont l'hôte est invalide ne crée pas de ligne, sans empêcher la page vue. */
    public function testTrackSkipsAnInvalidReferrerButCountsThePageview(): void
    {
        $this->service->track('home', self::HUMAN_UA, 'en-US', 0, 'en', 'https://bad_host.example/');

        $this->assertDatabaseCount('stats_referrers', 0);
        $this->assertDatabaseCount('stats_pageviews', 1);
    }

    /** Vérifie qu'une application IA reste comptée même sans referer valide. */
    public function testTrackCountsAiAppWhateverTheReferrer(): void
    {
        $this->service->track('home', 'ChatGPT/1.2025 (iOS)', 'en-US', 0, 'en', 'https://bad_host.example/');

        $this->assertDatabaseHas('stats_referrers', ['referrer_domain' => '(chatgpt-app)']);
    }

    /** Vérifie qu'un referer issu du domaine de l'application compte comme accès direct. */
    public function testTrackTreatsOwnDomainReferrerAsDirect(): void
    {
        config(['app.url' => 'https://secret.example']);

        $this->service->track('home', self::HUMAN_UA, 'en-US', 0, 'en', 'https://www.secret.example/fr/faq');

        $this->assertDatabaseHas('stats_referrers', ['referrer_domain' => '(direct)']);
    }

    /** Vérifie que le pays et l'heure locale du visiteur sont enregistrés avec la page vue. */
    public function testTrackRecordsCountryAndLocalHour(): void
    {
        $this->travelTo('2026-09-15 10:45:00');

        $this->service->track('home', self::HUMAN_UA, 'de-DE,de;q=0.9', -120);

        $this->assertDatabaseHas('stats_pageviews', ['country' => 'DE']);
        $this->assertDatabaseHas('stats_local_hours', ['local_hour' => 12, 'count' => 1]);
    }
}
