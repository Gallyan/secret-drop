<?php

namespace Tests\Unit;

use App\Services\Stats\SecretActivityStats;
use App\Services\StatsCollectorService;
use App\Support\StatsMetrics;
use Tests\TestCase;

class StatsCollectorServiceTest extends TestCase
{
    private const TODAY = '2026-09-15';

    private StatsCollectorService $statsCollector;

    private SecretActivityStats $secretActivity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->statsCollector = new StatsCollectorService();
        $this->secretActivity = new SecretActivityStats();
    }

    /** Vérifie que increment crée un nouvel enregistrement du jour. */
    public function testIncrementCreatesNewRecord(): void
    {
        $this->travelTo(self::TODAY.' 12:00:00');

        $this->statsCollector->increment('test_metric');

        $this->assertDatabaseHas('stats_daily', ['date' => self::TODAY, 'metric' => 'test_metric', 'count' => 1]);
    }

    /** Vérifie que increment insère le montant demandé puis l'ajoute à la ligne existante. */
    public function testIncrementAddsAmountToExistingRecord(): void
    {
        $this->travelTo(self::TODAY.' 12:00:00');

        $this->statsCollector->increment('test_amount', 100);
        $this->statsCollector->increment('test_amount', 25);

        $this->assertDatabaseCount('stats_daily', 1);
        $this->assertDatabaseHas('stats_daily', ['date' => self::TODAY, 'metric' => 'test_amount', 'count' => 125]);
    }

    /** Vérifie que trackFirstReadDelay cumule durée et nombre, et que la moyenne en découle. */
    public function testFirstReadDelayAverageComesFromTrackedTotals(): void
    {
        $this->travelTo(self::TODAY.' 12:00:00');
        $this->assertNull($this->secretActivity->getAverageFirstReadDelay());

        $this->statsCollector->trackFirstReadDelay(120);
        $this->statsCollector->trackFirstReadDelay(60);

        $this->assertDatabaseHas('stats_daily', ['metric' => StatsMetrics::FIRST_READ_DELAY_TOTAL, 'count' => 180]);
        $this->assertDatabaseHas('stats_daily', ['metric' => StatsMetrics::FIRST_READ_DELAY_COUNT, 'count' => 2]);
        $this->assertSame(90.0, $this->secretActivity->getAverageFirstReadDelay(self::TODAY));
    }
}
