<?php

namespace App\Services\Stats;

use App\Support\StatsMetrics;
use Illuminate\Support\Facades\DB;

/**
 * HTTP errors and response times: error codes, error routes, 404 paths and P95 latency.
 */
class ErrorStats
{
    use QueriesStatsTables;

    public const TOP_NOT_FOUND_PATHS_LIMIT = 50;

    /**
     * @return array<int, int>
     */
    public function getErrorCodeBreakdown(?string $startDate = null, ?string $endDate = null): array
    {
        $query = DB::table('stats_daily')
            ->select('metric', DB::raw('SUM(count) as total'))
            ->where('metric', 'like', 'http_errors_%')
            ->whereNotIn('metric', [StatsMetrics::HTTP_ERRORS_4XX, StatsMetrics::HTTP_ERRORS_5XX])
            ->groupBy('metric')
            ->orderByDesc('total');

        $this->applyDateFilter($query, $startDate, $endDate);

        $result = [];

        foreach ($query->get() as $row) {
            $code = (int) str_replace('http_errors_', '', $row->metric);
            $result[$code] = (int) $row->total;
        }

        return $result;
    }

    /**
     * @return array<string, array<int, int>>
     */
    public function getErrorRoutes(?string $startDate = null, ?string $endDate = null): array
    {
        $query = DB::table('stats_error_routes')
            ->select('route', 'status', DB::raw('SUM(count) as total'))
            ->groupBy('route', 'status')
            ->orderByDesc('total');

        $this->applyDateFilter($query, $startDate, $endDate);

        $result = [];

        foreach ($query->get() as $row) {
            $result[$row->route] ??= [];
            $result[$row->route][$row->status] = (int) $row->total;
        }

        return $result;
    }

    /**
     * 404 paths of the period, from most to least frequent.
     *
     * @return array<string, int>
     */
    public function getNotFoundPaths(?string $startDate = null, ?string $endDate = null): array
    {
        $query = DB::table('stats_not_found_paths')
            ->select('path', DB::raw('SUM(count) as total'))
            ->groupBy('path')
            ->orderByDesc('total')
            ->orderBy('path')
            ->limit(self::TOP_NOT_FOUND_PATHS_LIMIT);

        $this->applyDateFilter($query, $startDate, $endDate);

        $paths = [];

        foreach ($query->get() as $row) {
            $paths[self::asKey($row->path)] = self::asInt($row->total);
        }

        return $paths;
    }

    /**
     * P95 response time (ms) computed from histogram buckets.
     *
     * @return array{p95: float|null, by_group: array<string, float|null>}
     */
    public function getResponseTimeP95(?string $startDate = null, ?string $endDate = null): array
    {
        $query = DB::table('stats_response_times')
            ->select('route_group', 'bucket', DB::raw('SUM(count) as total'))
            ->groupBy('route_group', 'bucket');

        $this->applyDateFilter($query, $startDate, $endDate);

        $grouped = [];
        $global = [];

        foreach ($query->get() as $row) {
            $grouped[$row->route_group][$row->bucket] = (int) $row->total;
            $global[$row->bucket] = ($global[$row->bucket] ?? 0) + (int) $row->total;
        }

        $byGroup = [];

        foreach ($grouped as $group => $buckets) {
            $byGroup[$group] = $this->percentileFromBuckets($buckets, 95);
        }

        return [
            'p95' => $this->percentileFromBuckets($global, 95),
            'by_group' => $byGroup,
        ];
    }

    /** @param array<int, int> $buckets */
    private function percentileFromBuckets(array $buckets, int $percentile): ?float
    {
        if (empty($buckets)) {
            return null;
        }

        ksort($buckets);
        $total = array_sum($buckets);
        $threshold = $total * $percentile / 100;
        $cumulative = 0;

        foreach ($buckets as $bucket => $count) {
            $cumulative += $count;

            if ($cumulative >= $threshold) {
                return (float) $bucket;
            }
        }

        return (float) array_key_last($buckets);
    }
}
