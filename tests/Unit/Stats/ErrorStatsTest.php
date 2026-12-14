<?php

namespace Tests\Unit\Stats;

use App\Services\Stats\ErrorStats;
use App\Support\StatsMetrics;
use Tests\Concerns\SeedsStatsCounters;
use Tests\TestCase;

class ErrorStatsTest extends TestCase
{
    use SeedsStatsCounters;

    private const TODAY = '2026-09-15';

    private ErrorStats $errors;

    protected function setUp(): void
    {
        parent::setUp();
        $this->errors = new ErrorStats();
    }

    /** Vérifie la ventilation par code HTTP, sans les agrégats 4xx/5xx, triée par volume et filtrée par date. */
    public function testGetErrorCodeBreakdownListsCodesByVolume(): void
    {
        $this->seedDaily('2026-08-01', StatsMetrics::HTTP_ERRORS_404, 100);
        $this->seedDaily(self::TODAY, StatsMetrics::HTTP_ERRORS_4XX, 9);
        $this->seedDaily(self::TODAY, StatsMetrics::HTTP_ERRORS_5XX, 3);
        $this->seedDaily(self::TODAY, StatsMetrics::HTTP_ERRORS_404, 7);
        $this->seedDaily(self::TODAY, StatsMetrics::HTTP_ERRORS_429, 2);
        $this->seedDaily(self::TODAY, StatsMetrics::HTTP_ERRORS_500, 3);

        $breakdown = $this->errors->getErrorCodeBreakdown('2026-09-01');

        $this->assertSame([404 => 7, 500 => 3, 429 => 2], $breakdown);
    }

    /** Vérifie le P95 global et par groupe tiré des seaux d'histogramme, borne incluse et période filtrée. */
    public function testGetResponseTimeP95FromBuckets(): void
    {
        $this->seedCounters('stats_response_times', ['date' => '2026-09-01', 'route_group' => 'create', 'bucket' => 10000, 'count' => 1000]);
        $this->seedCounters('stats_response_times', ['date' => self::TODAY, 'route_group' => 'create', 'bucket' => 50, 'count' => 90]);
        $this->seedCounters('stats_response_times', ['date' => self::TODAY, 'route_group' => 'create', 'bucket' => 500, 'count' => 10]);
        $this->seedCounters('stats_response_times', ['date' => self::TODAY, 'route_group' => 'read', 'bucket' => 100, 'count' => 95]);
        $this->seedCounters('stats_response_times', ['date' => self::TODAY, 'route_group' => 'read', 'bucket' => 1000, 'count' => 5]);

        $responseTime = $this->errors->getResponseTimeP95('2026-09-10');

        // Global : 90 + 95 = 185 sous la 190e réponse sur 200, atteinte dans le seau de 500 ms
        $this->assertSame(500.0, $responseTime['p95']);
        $byGroup = $responseTime['by_group'];
        ksort($byGroup);
        $this->assertSame(['create' => 500.0, 'read' => 100.0], $byGroup);
    }

    /** Vérifie que le P95 est null sans aucune mesure. */
    public function testGetResponseTimeP95IsNullWithoutMeasures(): void
    {
        $this->assertSame(['p95' => null, 'by_group' => []], $this->errors->getResponseTimeP95());
    }
}
