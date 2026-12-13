<?php

namespace Tests\Unit\Stats;

use App\Services\Stats\ErrorStats;
use App\Support\StatsMetrics;
use Tests\TestCase;

class ErrorStatsTest extends TestCase
{
    use InsertsStatsRows;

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
        $this->insertDaily('2026-08-01', StatsMetrics::HTTP_ERRORS_404, 100);
        $this->insertDaily(self::TODAY, StatsMetrics::HTTP_ERRORS_4XX, 9);
        $this->insertDaily(self::TODAY, StatsMetrics::HTTP_ERRORS_5XX, 3);
        $this->insertDaily(self::TODAY, StatsMetrics::HTTP_ERRORS_404, 7);
        $this->insertDaily(self::TODAY, StatsMetrics::HTTP_ERRORS_429, 2);
        $this->insertDaily(self::TODAY, StatsMetrics::HTTP_ERRORS_500, 3);

        $breakdown = $this->errors->getErrorCodeBreakdown('2026-09-01');

        $this->assertSame([404 => 7, 500 => 3, 429 => 2], $breakdown);
    }

    /** Vérifie le P95 global et par groupe tiré des seaux d'histogramme, borne incluse et période filtrée. */
    public function testGetResponseTimeP95FromBuckets(): void
    {
        $this->insertCounter('stats_response_times', '2026-09-01', ['route_group' => 'create', 'bucket' => 10000], 1000);
        $this->insertCounter('stats_response_times', self::TODAY, ['route_group' => 'create', 'bucket' => 50], 90);
        $this->insertCounter('stats_response_times', self::TODAY, ['route_group' => 'create', 'bucket' => 500], 10);
        $this->insertCounter('stats_response_times', self::TODAY, ['route_group' => 'read', 'bucket' => 100], 95);
        $this->insertCounter('stats_response_times', self::TODAY, ['route_group' => 'read', 'bucket' => 1000], 5);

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
