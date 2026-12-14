<?php

namespace Tests\Unit\Stats;

use App\Models\Secret;
use App\Services\Stats\SecretActivityStats;
use App\Support\StatsMetrics;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SeedsStatsCounters;
use Tests\TestCase;

class SecretActivityStatsTest extends TestCase
{
    use SeedsStatsCounters;

    private const TODAY = '2026-09-15';

    private SecretActivityStats $secretActivity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->secretActivity = new SecretActivityStats();
    }

    /** @return array<string, array{string, ?int, string}> */
    public static function periods(): array
    {
        return [
            'aujourd\'hui' => ['today', 0, '2026-09-15'],
            '7 jours' => ['7d', 7, '2026-09-08'],
            '30 jours' => ['30d', 30, '2026-08-16'],
            '90 jours' => ['90d', 90, '2026-06-17'],
            '1 an' => ['1y', 365, '2025-09-15'],
            'période inconnue ramenée à 30 jours' => ['bogus', 30, '2026-08-16'],
        ];
    }

    /** Vérifie le nombre de jours et les bornes de dates de chaque période. */
    #[DataProvider('periods')]
    public function testGetStatsResolvesPeriodBounds(string $period, ?int $expectedDays, string $expectedStartDate): void
    {
        $this->travelTo(self::TODAY.' 12:00:00');

        $stats = $this->secretActivity->getStats($period);

        $this->assertSame($period, $stats['period']);
        $this->assertSame($expectedDays, $stats['days']);
        $this->assertSame($expectedStartDate, $stats['start_date']);
        $this->assertSame(self::TODAY, $stats['end_date']);
    }

    /** Vérifie que la période du jour ne retient que les compteurs du jour. */
    public function testGetStatsTodayKeepsOnlyTodayCounters(): void
    {
        $this->travelTo(self::TODAY.' 12:00:00');
        $this->seedDaily('2026-09-14', 'test_metric', 5);
        $this->seedDaily(self::TODAY, 'test_metric', 2);

        $stats = $this->secretActivity->getStats('today');

        $this->assertSame(['test_metric' => [self::TODAY => 2]], $stats['metrics']);
        $this->assertSame(['test_metric' => 2], $stats['totals']);
    }

    /** Vérifie que la période « all » part du premier jour enregistré et cumule tout l'historique. */
    public function testGetStatsAllStartsAtFirstRecordedDate(): void
    {
        $this->travelTo(self::TODAY.' 12:00:00');
        $this->seedDaily('2025-01-10', 'test_metric', 3);
        $this->seedDaily(self::TODAY, 'test_metric', 2);

        $stats = $this->secretActivity->getStats('all');

        $this->assertNull($stats['days']);
        $this->assertSame('2025-01-10', $stats['start_date']);
        $this->assertSame(['test_metric' => ['2025-01-10' => 3, self::TODAY => 2]], $stats['metrics']);
        $this->assertSame(['test_metric' => 5], $stats['totals']);
    }

    /** Vérifie que la période « all » sans aucune donnée commence aujourd'hui. */
    public function testGetStatsAllWithoutDataStartsToday(): void
    {
        $this->travelTo(self::TODAY.' 12:00:00');

        $stats = $this->secretActivity->getStats('all');

        $this->assertSame(self::TODAY, $stats['start_date']);
        $this->assertSame([], $stats['metrics']);
    }

    /** Vérifie que getTotals inclut la date de début et exclut les lignes antérieures. */
    public function testGetTotalsExcludesRowsBeforeStartDate(): void
    {
        $this->seedDaily('2026-09-07', 'test_totals', 50);
        $this->seedDaily('2026-09-08', 'test_totals', 5);
        $this->seedDaily(self::TODAY, 'test_totals', 10);

        $totals = $this->secretActivity->getTotals('2026-09-08');

        $this->assertSame(['test_totals' => 15], $totals);
    }

    /** Vérifie que les totaux all-time cumulent toutes les dates. */
    public function testGetAllTimeTotalsIncludesEveryDate(): void
    {
        $this->seedDaily('2025-06-07', 'test_alltime', 50);
        $this->seedDaily(self::TODAY, 'test_alltime', 25);

        $this->assertSame(['test_alltime' => 75], $this->secretActivity->getAllTimeTotals());
    }

    /** Vérifie que le taux de lecture vient des compteurs texte et fichier, et vaut null sans création. */
    public function testGetReadRateUsesStatsCounters(): void
    {
        $this->assertNull($this->secretActivity->getReadRate());

        $this->seedDaily(self::TODAY, StatsMetrics::SECRETS_CREATED_TEXT, 4);
        $this->seedDaily(self::TODAY, StatsMetrics::SECRETS_CREATED_FILE, 1);
        $this->seedDaily(self::TODAY, StatsMetrics::SECRETS_READ, 4);

        $this->assertSame(80.0, $this->secretActivity->getReadRate());
    }

    /** Vérifie le nombre de créateurs et le coefficient de Gini de leurs volumes de secrets. */
    public function testGetCreatorConcentrationComputesGini(): void
    {
        Secret::factory()->withCreatorEmail('alice@example.com')->create();
        Secret::factory()->withCreatorEmail('bob@example.com')->create();
        Secret::factory()->withCreatorEmail('carol@example.com')->count(4)->create();
        Secret::factory()->create();

        $concentration = $this->secretActivity->getCreatorConcentration();

        // Volumes 1, 1, 4 : somme des écarts absolus 12 / (2 × 3² × moyenne 2) = 1/3
        $this->assertSame(['unique_creators' => 3, 'gini' => 0.33], $concentration);
    }

    /** Vérifie qu'un volume égal entre créateurs donne un Gini nul. */
    public function testGetCreatorConcentrationIsZeroForEqualCreators(): void
    {
        Secret::factory()->withCreatorEmail('alice@example.com')->count(2)->create();
        Secret::factory()->withCreatorEmail('bob@example.com')->count(2)->create();

        $this->assertSame(['unique_creators' => 2, 'gini' => 0.0], $this->secretActivity->getCreatorConcentration());
    }

    /** Vérifie qu'un seul créateur donne un Gini nul sans calcul. */
    public function testGetCreatorConcentrationIsZeroForSingleCreator(): void
    {
        Secret::factory()->withCreatorEmail('alice@example.com')->count(3)->create();

        $this->assertSame(['unique_creators' => 1, 'gini' => 0.0], $this->secretActivity->getCreatorConcentration());
    }

    /** Vérifie les tailles moyennes texte et fichier issues des compteurs, null sans création. */
    public function testGetAverageSecretSizeFromCounters(): void
    {
        $this->assertSame(['text' => null, 'file' => null], $this->secretActivity->getAverageSecretSize());

        $this->seedDaily(self::TODAY, StatsMetrics::SECRETS_CREATED_TEXT, 2);
        $this->seedDaily(self::TODAY, StatsMetrics::TOTAL_TEXT_SIZE_BYTES, 300);
        $this->seedDaily(self::TODAY, StatsMetrics::SECRETS_CREATED_FILE, 4);
        $this->seedDaily(self::TODAY, StatsMetrics::TOTAL_FILE_SIZE_BYTES, 3000);

        $this->assertSame(['text' => 150.0, 'file' => 750.0], $this->secretActivity->getAverageSecretSize());
    }
}
