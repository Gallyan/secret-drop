<?php

namespace App\Services\Stats;

use App\Models\Secret;
use App\Support\StatsMetrics;
use Illuminate\Support\Facades\DB;

/**
 * Secret activity read from stats_daily and stats_heatmap: period counters and totals,
 * hourly and weekly activity per metric, read rate, first read delay, creator
 * concentration and average secret size.
 */
class SecretActivityStats
{
    use QueriesStatsTables;

    /**
     * @return array{
     *     period: string,
     *     days: int|null,
     *     start_date: string,
     *     end_date: string,
     *     metrics: array<string, array<string, int>>,
     *     totals: array<string, int>,
     * }
     */
    public function getStats(string $period = '30d'): array
    {
        $days = match ($period) {
            'today', 'yesterday' => 0,
            '7d' => 7,
            '30d' => 30,
            '90d' => 90,
            '1y' => 365,
            'all' => null,
            default => 30,
        };

        $endDate = $period === 'yesterday' ? now()->subDay()->toDateString() : null;
        $startDate = $endDate ?? ($days !== null ? now()->subDays($days)->toDateString() : null);

        $query = DB::table('stats_daily')
            ->select('metric', 'date', 'count')
            ->orderBy('date');

        $this->applyDateFilter($query, $startDate, $endDate);

        $stats = [];
        foreach ($query->cursor() as $row) {
            $stats[self::asKey($row->metric)][self::asKey($row->date)] = self::asInt($row->count);
        }

        $firstDate = $startDate
            ?? self::asKey(DB::table('stats_daily')->min('date'))
            ?: now()->toDateString();

        return [
            'period' => $period,
            'days' => $days,
            'start_date' => $firstDate,
            'end_date' => $endDate ?? now()->toDateString(),
            'metrics' => $stats,
            'totals' => $this->getTotals($startDate, $endDate),
        ];
    }

    /**
     * @return array<string, int>
     */
    public function getTotals(?string $startDate = null, ?string $endDate = null): array
    {
        $query = DB::table('stats_daily')
            ->select('metric', DB::raw('SUM(count) as total'))
            ->groupBy('metric');

        $this->applyDateFilter($query, $startDate, $endDate);

        return $this->sumByColumn($query, 'metric');
    }

    /**
     * @return array<string, int>
     */
    public function getAllTimeTotals(): array
    {
        return $this->getTotals(null);
    }

    /**
     * Hourly breakdown of a heatmap metric for a single day, in UTC.
     *
     * @return array<int, int>
     */
    public function getHourlyBreakdown(string $metric, string $date): array
    {
        $counts = DB::table('stats_heatmap')
            ->select('hour', DB::raw('SUM(count) as total'))
            ->where('metric', $metric)
            ->where('date', $date)
            ->groupBy('hour')
            ->pluck('total', 'hour');

        $breakdown = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $breakdown[$hour] = self::asInt($counts[$hour] ?? 0);
        }

        return $breakdown;
    }

    /**
     * @return array<int, array<int, int>>
     */
    public function getHeatmap(string $metric, ?string $startDate = null, ?string $endDate = null): array
    {
        $query = DB::table('stats_heatmap')
            ->select('day_of_week', 'hour', DB::raw('SUM(count) as total'))
            ->where('metric', $metric)
            ->groupBy('day_of_week', 'hour');

        $this->applyDateFilter($query, $startDate, $endDate);

        $data = $query->get()
            ->keyBy(fn ($row) => "{$row->day_of_week}-{$row->hour}");

        $heatmap = [];
        for ($day = 0; $day < 7; $day++) {
            $heatmap[$day] = [];
            for ($hour = 0; $hour < 24; $hour++) {
                $key = "{$day}-{$hour}";
                $heatmap[$day][$hour] = isset($data[$key]) ? (int) $data[$key]->total : 0;
            }
        }

        return $heatmap;
    }

    public function getAverageFirstReadDelay(?string $startDate = null, ?string $endDate = null): ?float
    {
        $totals = $this->getTotals($startDate, $endDate);
        $total = $totals[StatsMetrics::FIRST_READ_DELAY_TOTAL] ?? 0;
        $count = $totals[StatsMetrics::FIRST_READ_DELAY_COUNT] ?? 0;

        if ($count === 0) {
            return null;
        }

        return $total / $count;
    }

    public function getReadRate(?string $startDate = null, ?string $endDate = null): ?float
    {
        $totals = $this->getTotals($startDate, $endDate);

        $created = ($totals[StatsMetrics::SECRETS_CREATED_TEXT] ?? 0)
            + ($totals[StatsMetrics::SECRETS_CREATED_FILE] ?? 0);

        if ($created === 0) {
            return null;
        }

        $read = $totals[StatsMetrics::SECRETS_READ] ?? 0;

        return ($read / $created) * 100;
    }

    /**
     * Unique creators count + Gini coefficient (0 = equal, 1 = one dominates).
     *
     * @return array{unique_creators: int, gini: float}
     */
    public function getCreatorConcentration(): array
    {
        $counts = Secret::query()
            ->whereNotNull('creator_email_hash')
            ->select('creator_email_hash', DB::raw('COUNT(*) as total'))
            ->groupBy('creator_email_hash')
            ->orderBy('total')
            ->pluck('total')
            ->map(fn (mixed $total): int => self::asInt($total))
            ->all();

        $uniqueCreators = count($counts);

        if ($uniqueCreators <= 1) {
            return ['unique_creators' => $uniqueCreators, 'gini' => 0.0];
        }

        $n = count($counts);
        $sum = array_sum($counts);
        $weightedSum = 0;

        foreach ($counts as $i => $value) {
            $weightedSum += ($i + 1) * $value;
        }

        $gini = (2 * $weightedSum) / ($n * $sum) - ($n + 1) / $n;

        return ['unique_creators' => $uniqueCreators, 'gini' => round($gini, 2)];
    }

    /**
     * @return array{text: float|null, file: float|null}
     * Both averages from aggregated byte counters, so they survive secret purges.
     */
    public function getAverageSecretSize(?string $startDate = null, ?string $endDate = null): array
    {
        $totals = $this->getTotals($startDate, $endDate);

        $textCount = $totals[StatsMetrics::SECRETS_CREATED_TEXT] ?? 0;
        $textBytes = $totals[StatsMetrics::TOTAL_TEXT_SIZE_BYTES] ?? 0;
        $textAvg = $textCount > 0 ? (float) ($textBytes / $textCount) : null;

        $fileCount = $totals[StatsMetrics::SECRETS_CREATED_FILE] ?? 0;
        $fileBytes = $totals[StatsMetrics::TOTAL_FILE_SIZE_BYTES] ?? 0;
        $fileAvg = $fileCount > 0 ? (float) ($fileBytes / $fileCount) : null;

        return [
            'text' => $textAvg,
            'file' => $fileAvg,
        ];
    }
}
