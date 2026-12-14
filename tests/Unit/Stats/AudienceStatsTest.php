<?php

namespace Tests\Unit\Stats;

use App\Services\Stats\AudienceStats;
use Tests\Concerns\SeedsStatsCounters;
use Tests\TestCase;

class AudienceStatsTest extends TestCase
{
    use SeedsStatsCounters;

    private const TODAY = '2026-09-15';

    private AudienceStats $audience;

    protected function setUp(): void
    {
        parent::setUp();
        $this->audience = new AudienceStats();
    }

    /** Vérifie les agrégations des vues de page : totaux, pages, pays, langues, heures et jours, sur la période. */
    public function testGetPageviewsAggregatesRowsWithinPeriod(): void
    {
        $this->seedPageview('2026-09-01', 'home', false, 8, 'FR', 'fr', 100);
        $this->seedPageview('2026-09-14', 'home', false, 9, 'FR', 'fr', 3);
        $this->seedPageview(self::TODAY, 'home', false, 10, 'DE', 'de', 2);
        $this->seedPageview(self::TODAY, 'faq', false, 10, 'FR', '', 4);
        $this->seedPageview(self::TODAY, 'home', true, 10, 'US', 'en', 5);
        $this->seedCounters('stats_local_hours', ['date' => '2026-09-01', 'local_hour' => 12, 'count' => 50]);
        $this->seedCounters('stats_local_hours', ['date' => self::TODAY, 'local_hour' => 12, 'count' => 6]);

        $pageviews = $this->audience->getPageviews('2026-09-10');

        $this->assertSame(9, $pageviews['total_human']);
        $this->assertSame(5, $pageviews['total_bot']);
        $this->assertSame(
            ['home' => ['human' => 5, 'bot' => 5], 'faq' => ['human' => 4, 'bot' => 0]],
            $pageviews['by_page']
        );
        $this->assertSame(['FR' => 7, 'DE' => 2], $pageviews['by_country']);
        $this->assertSame(['fr' => 3, 'de' => 2], $pageviews['by_language']);
        $this->assertSame(array_replace(array_fill(0, 24, 0), [9 => 3, 10 => 6]), $pageviews['by_hour']);
        $this->assertSame(array_replace(array_fill(0, 24, 0), [12 => 6]), $pageviews['by_local_hour']);
        $daily = $pageviews['daily'];
        ksort($daily);
        $this->assertSame(
            ['2026-09-14' => ['human' => 3, 'bot' => 0], self::TODAY => ['human' => 6, 'bot' => 5]],
            $daily
        );
    }

    /** Vérifie la ventilation des référents humains et bots, triée par visites humaines. */
    public function testGetReferrersSplitsHumansAndBots(): void
    {
        $this->seedCounters('stats_referrers', ['date' => '2026-09-01', 'referrer_domain' => 'old.example', 'is_bot' => false, 'count' => 99]);
        $this->seedCounters('stats_referrers', ['date' => self::TODAY, 'referrer_domain' => 'google.com', 'is_bot' => false, 'count' => 3]);
        $this->seedCounters('stats_referrers', ['date' => self::TODAY, 'referrer_domain' => 'google.com', 'is_bot' => true, 'count' => 1]);
        $this->seedCounters('stats_referrers', ['date' => self::TODAY, 'referrer_domain' => '(direct)', 'is_bot' => false, 'count' => 5]);

        $referrers = $this->audience->getReferrers('2026-09-10');

        $this->assertSame([
            '(direct)' => ['human' => 5, 'bot' => 0],
            'google.com' => ['human' => 3, 'bot' => 1],
        ], $referrers);
    }

    /** Vérifie le cumul par bot sur la période, trié par volume puis par nom. */
    public function testGetBotStatsSumsByBotName(): void
    {
        $this->seedCounters('stats_bots', ['date' => '2026-09-01', 'bot_name' => 'Bingbot', 'count' => 99]);
        $this->seedCounters('stats_bots', ['date' => '2026-09-14', 'bot_name' => 'Googlebot', 'count' => 4]);
        $this->seedCounters('stats_bots', ['date' => self::TODAY, 'bot_name' => 'Googlebot', 'count' => 2]);
        $this->seedCounters('stats_bots', ['date' => self::TODAY, 'bot_name' => 'Bingbot', 'count' => 5]);
        $this->seedCounters('stats_bots', ['date' => self::TODAY, 'bot_name' => 'Ahrefs', 'count' => 5]);

        $this->assertSame(
            ['Googlebot' => 6, 'Ahrefs' => 5, 'Bingbot' => 5],
            $this->audience->getBotStats('2026-09-10')
        );
    }

    /** Vérifie le cumul par type d'appareil sur la période, trié par volume. */
    public function testGetDeviceStatsSumsByDeviceType(): void
    {
        $this->seedCounters('stats_devices', ['date' => '2026-09-01', 'device_type' => 'tablet', 'count' => 99]);
        $this->seedCounters('stats_devices', ['date' => self::TODAY, 'device_type' => 'mobile', 'count' => 3]);
        $this->seedCounters('stats_devices', ['date' => self::TODAY, 'device_type' => 'desktop', 'count' => 7]);

        $this->assertSame(['desktop' => 7, 'mobile' => 3], $this->audience->getDeviceStats('2026-09-10'));
    }
}
