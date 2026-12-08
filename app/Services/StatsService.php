<?php

namespace App\Services;

use App\Models\Secret;
use App\Support\CounterExpression;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Aggregates and queries analytics data for the superadmin dashboard.
 *
 * All counters are stored in stats_daily (date × metric → count).
 * Heatmaps, pageviews, response times and error routes have dedicated tables.
 */
class StatsService
{
    public const SECRETS_CREATED_TEXT = 'secrets_created_text';

    public const SECRETS_CREATED_FILE = 'secrets_created_file';

    public const SECRETS_WITH_PASSPHRASE = 'secrets_with_passphrase';

    public const SECRETS_WITH_MAX_VIEWS = 'secrets_with_max_views';

    public const SECRETS_SPLIT_MODE = 'secrets_split_mode';

    /** Secret created with an email that had no live secret: nothing is kept about it beyond this counter. */
    public const CREATORS_NEW = 'creators_new';

    /** Secret created with an email that still had a live secret. */
    public const CREATORS_RETURNING = 'creators_returning';

    public const TOTAL_FILE_SIZE_BYTES = 'total_file_size_bytes';

    public const TOTAL_TEXT_SIZE_BYTES = 'total_text_size_bytes';

    public const SECRETS_READ = 'secrets_read';

    public const SECRETS_EXPIRED_UNREAD = 'secrets_expired_unread';

    public const SECRETS_REVOKED = 'secrets_revoked';

    public const SECRETS_MAX_VIEWS_REACHED = 'secrets_max_views_reached';

    public const MAGIC_LINKS_REQUESTED = 'magic_links_requested';

    public const MAGIC_LINKS_USED = 'magic_links_used';

    public const SECRETS_EXTENDED = 'secrets_extended';

    public const FIRST_READ_DELAY_TOTAL = 'first_read_delay_total';

    public const FIRST_READ_DELAY_COUNT = 'first_read_delay_count';

    public const HEATMAP_SECRETS_CREATED = 'secrets_created';

    public const HEATMAP_SECRETS_READ = 'secrets_read';

    public const HONEYPOT_HITS = 'honeypot_hits';

    public const HTTP_ERRORS_4XX = 'http_errors_4xx';

    public const HTTP_ERRORS_5XX = 'http_errors_5xx';

    public const HTTP_ERRORS_404 = 'http_errors_404';

    public const HTTP_ERRORS_422 = 'http_errors_422';

    public const HTTP_ERRORS_429 = 'http_errors_429';

    public const HTTP_ERRORS_500 = 'http_errors_500';

    /** Number of referrer domains shown on the dashboard. */
    public const TOP_REFERRERS_LIMIT = 20;

    public const TOP_NOT_FOUND_PATHS_LIMIT = 50;

    /** Distinct 404 paths kept per day; the paths are attacker-chosen, so beyond this they share one row. */
    public const NOT_FOUND_PATHS_PER_DAY = 1000;

    /** Row that counts the 404s whose path is not kept on its own. */
    public const NOT_FOUND_OVERFLOW_PATH = '(other)';

    /** Upsert a daily counter (insert or add to existing). */
    public function increment(string $metric, int $amount = 1): void
    {
        $date = now()->toDateString();

        DB::table('stats_daily')->upsert(
            [
                'date' => $date,
                'metric' => $metric,
                'count' => $amount,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            ['date', 'metric'],
            ['count' => CounterExpression::addTo('stats_daily', $amount), 'updated_at' => now()]
        );
    }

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

    /** Records a metric at both the daily and the hourly granularity, under the same name. */
    public function incrementDailyAndHourly(string $metric, int $amount = 1): void
    {
        $this->increment($metric, $amount);
        $this->incrementHeatmap($metric);
    }

    public function incrementHeatmap(string $metric): void
    {
        $now = now();
        $date = $now->toDateString();
        $dayOfWeek = (int) $now->dayOfWeek;
        $hour = (int) $now->hour;

        DB::table('stats_heatmap')->upsert(
            [
                'date' => $date,
                'day_of_week' => $dayOfWeek,
                'hour' => $hour,
                'metric' => $metric,
                'count' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['date', 'day_of_week', 'hour', 'metric'],
            ['count' => CounterExpression::addTo('stats_heatmap', 1), 'updated_at' => $now]
        );
    }

    /**
     * Hourly breakdown of pageviews for a single day, humans and bots apart, in UTC.
     *
     * @return array{
     *     human: array<int, int>,
     *     bot: array<int, int>
     * }
     */
    public function getHourlyPageviews(string $date): array
    {
        $breakdown = [
            'human' => array_fill(0, 24, 0),
            'bot' => array_fill(0, 24, 0),
        ];

        $rows = DB::table('stats_pageviews')
            ->select('hour', 'is_bot', DB::raw('SUM(count) as total'))
            ->where('date', $date)
            ->groupBy('hour', 'is_bot')
            ->get();

        foreach ($rows as $row) {
            $breakdown[$row->is_bot ? 'bot' : 'human'][(int) $row->hour] = self::asInt($row->total);
        }

        return $breakdown;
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

    /**
     * @return array<int, int>
     */
    public function getErrorCodeBreakdown(?string $startDate = null, ?string $endDate = null): array
    {
        $query = DB::table('stats_daily')
            ->select('metric', DB::raw('SUM(count) as total'))
            ->where('metric', 'like', 'http_errors_%')
            ->whereNotIn('metric', [self::HTTP_ERRORS_4XX, self::HTTP_ERRORS_5XX])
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

    public function trackFirstReadDelay(int $delaySeconds): void
    {
        $this->increment(self::FIRST_READ_DELAY_TOTAL, $delaySeconds);
        $this->increment(self::FIRST_READ_DELAY_COUNT);
    }

    public function getAverageFirstReadDelay(?string $startDate = null, ?string $endDate = null): ?float
    {
        $totals = $this->getTotals($startDate, $endDate);
        $total = $totals[self::FIRST_READ_DELAY_TOTAL] ?? 0;
        $count = $totals[self::FIRST_READ_DELAY_COUNT] ?? 0;

        if ($count === 0) {
            return null;
        }

        return $total / $count;
    }

    public function getReadRate(?string $startDate = null, ?string $endDate = null): ?float
    {
        $totals = $this->getTotals($startDate, $endDate);

        $created = ($totals[self::SECRETS_CREATED_TEXT] ?? 0)
            + ($totals[self::SECRETS_CREATED_FILE] ?? 0);

        if ($created === 0) {
            return null;
        }

        $read = $totals[self::SECRETS_READ] ?? 0;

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
     * @return array{active_secrets: int, total_files: int, pending_cleanup: int}
     * Active secrets, file count on disk, and secrets awaiting cleanup.
     */
    public function getSystemHealth(): array
    {
        $now = now();

        $result = DB::table('secrets')
            ->selectRaw('
                SUM(CASE WHEN revoked_at IS NULL
                    AND (expire_at IS NULL OR expire_at > ?)
                    AND (max_views IS NULL OR read_count < max_views)
                    THEN 1 ELSE 0 END) as active_secrets,
                SUM(CASE WHEN (revoked_at IS NOT NULL
                    OR (expire_at IS NOT NULL AND expire_at <= ?)
                    OR (max_views IS NOT NULL AND read_count >= max_views))
                    AND (ciphertext IS NOT NULL OR file_path IS NOT NULL)
                    THEN 1 ELSE 0 END) as pending_cleanup
            ', [$now, $now])
            ->first();

        $path = Storage::disk('secrets')->path('');
        $totalFiles = is_dir($path)
            ? count(Storage::disk('secrets')->allFiles())
            : 0;

        return [
            'active_secrets' => (int) ($result->active_secrets ?? 0),
            'total_files' => $totalFiles,
            'pending_cleanup' => (int) ($result->pending_cleanup ?? 0),
        ];
    }

    public function getCurrentDiskUsage(): int
    {
        return Cache::remember(SecretStorageService::DISK_USAGE_CACHE_KEY, 3600, function () {
            $path = Storage::disk('secrets')->path('');

            if (! is_dir($path)) {
                return 0;
            }

            $output = @exec('du -sb '.escapeshellarg(rtrim($path, '/')).' 2>/dev/null');

            if ($output && preg_match('/^(\d+)/', $output, $matches)) {
                return (int) $matches[1];
            }

            return 0;
        });
    }

    /**
     * @return array{
     *     total_human: int,
     *     total_bot: int,
     *     by_page: array<string, array{human: int, bot: int}>,
     *     by_country: array<string, int>,
     *     by_language: array<string, int>,
     *     by_hour: array<int, int>,
     *     by_local_hour: array<int, int>,
     *     daily: array<string, array{human: int, bot: int}>
     * }
     */
    public function getPageviews(?string $startDate = null, ?string $endDate = null): array
    {
        $query = DB::table('stats_pageviews');

        $this->applyDateFilter($query, $startDate, $endDate);

        $rows = $query->get();

        $totalHuman = 0;
        $totalBot = 0;
        $byPage = [];
        $byCountry = [];
        $byLanguage = [];
        $byHour = array_fill(0, 24, 0);
        $daily = [];

        foreach ($rows as $row) {
            if ($row->is_bot) {
                $totalBot += $row->count;
            } else {
                $totalHuman += $row->count;
            }

            $byPage[$row->page] ??= ['human' => 0, 'bot' => 0];
            $byPage[$row->page][$row->is_bot ? 'bot' : 'human'] += $row->count;

            if (! $row->is_bot) {
                $byCountry[$row->country] = ($byCountry[$row->country] ?? 0) + $row->count;
                $byHour[$row->hour] += $row->count;

                if ($row->locale !== '') {
                    $byLanguage[$row->locale] = ($byLanguage[$row->locale] ?? 0) + $row->count;
                }
            }

            $daily[$row->date] ??= ['human' => 0, 'bot' => 0];
            $daily[$row->date][$row->is_bot ? 'bot' : 'human'] += $row->count;
        }

        arsort($byCountry);
        arsort($byLanguage);
        uasort($byPage, fn ($a, $b) => $b['human'] <=> $a['human']);

        return [
            'total_human' => $totalHuman,
            'total_bot' => $totalBot,
            'by_page' => $byPage,
            'by_country' => $byCountry,
            'by_language' => $byLanguage,
            'by_hour' => $byHour,
            'by_local_hour' => $this->getLocalHours($startDate, $endDate),
            'daily' => $daily,
        ];
    }

    /**
     * Top referrer domains of the period, ordered by human visits.
     *
     * @return array<string, array{human: int, bot: int}>
     */
    public function getReferrers(?string $startDate = null, ?string $endDate = null): array
    {
        $query = DB::table('stats_referrers')
            ->select(
                'referrer_domain',
                DB::raw('SUM(CASE WHEN is_bot THEN 0 ELSE count END) as human'),
                DB::raw('SUM(CASE WHEN is_bot THEN count ELSE 0 END) as bot')
            )
            ->groupBy('referrer_domain')
            ->orderByDesc('human')
            ->orderBy('referrer_domain')
            ->limit(self::TOP_REFERRERS_LIMIT);

        $this->applyDateFilter($query, $startDate, $endDate);

        $byDomain = [];

        foreach ($query->get() as $row) {
            $byDomain[self::asKey($row->referrer_domain)] = [
                'human' => self::asInt($row->human),
                'bot' => self::asInt($row->bot),
            ];
        }

        return $byDomain;
    }

    /**
     * @return array<string, int>
     */
    public function getBotStats(?string $startDate = null, ?string $endDate = null): array
    {
        $query = DB::table('stats_bots')
            ->select('bot_name', DB::raw('SUM(count) as total'))
            ->groupBy('bot_name')
            ->orderByDesc('total')
            ->orderBy('bot_name');

        $this->applyDateFilter($query, $startDate, $endDate);

        return $this->sumByColumn($query, 'bot_name');
    }

    /**
     * @return array<string, int>
     */
    public function getDeviceStats(?string $startDate = null, ?string $endDate = null): array
    {
        $query = DB::table('stats_devices')
            ->select('device_type', DB::raw('SUM(count) as total'))
            ->groupBy('device_type')
            ->orderByDesc('total');

        $this->applyDateFilter($query, $startDate, $endDate);

        return $this->sumByColumn($query, 'device_type');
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

    /** Upsert a 5xx error occurrence for the given route. */
    public function trackErrorRoute(int $status, string $route): void
    {
        $now = now();

        DB::table('stats_error_routes')->upsert(
            [
                'date' => $now->toDateString(),
                'status' => $status,
                'route' => $route,
                'count' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['date', 'status', 'route'],
            ['count' => CounterExpression::addTo('stats_error_routes', 1), 'updated_at' => $now]
        );
    }

    /**
     * Chemins en 404 de la période, du plus fréquent au moins fréquent.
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

    /** Upsert a 404 occurrence for the given sanitized path. */
    public function trackNotFoundPath(string $path): void
    {
        $now = now();

        if ($this->notFoundPathsFullFor($now->toDateString(), $path)) {
            $path = self::NOT_FOUND_OVERFLOW_PATH;
        }

        DB::table('stats_not_found_paths')->upsert(
            [
                'date' => $now->toDateString(),
                'path' => $path,
                'count' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['date', 'path'],
            ['count' => CounterExpression::addTo('stats_not_found_paths', 1), 'updated_at' => $now]
        );
    }

    /** A path already recorded today keeps counting on its own row; a new one needs room under the daily cap. */
    private function notFoundPathsFullFor(string $date, string $path): bool
    {
        $paths = DB::table('stats_not_found_paths')->where('date', $date);

        if ((clone $paths)->where('path', $path)->exists()) {
            return false;
        }

        return $paths->count() >= self::NOT_FOUND_PATHS_PER_DAY;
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

    /**
     * @return array{text: float|null, file: float|null}
     * Both averages from aggregated byte counters, so they survive secret purges.
     */
    public function getAverageSecretSize(?string $startDate = null, ?string $endDate = null): array
    {
        $totals = $this->getTotals($startDate, $endDate);

        $textCount = $totals[self::SECRETS_CREATED_TEXT] ?? 0;
        $textBytes = $totals[self::TOTAL_TEXT_SIZE_BYTES] ?? 0;
        $textAvg = $textCount > 0 ? (float) ($textBytes / $textCount) : null;

        $fileCount = $totals[self::SECRETS_CREATED_FILE] ?? 0;
        $fileBytes = $totals[self::TOTAL_FILE_SIZE_BYTES] ?? 0;
        $fileAvg = $fileCount > 0 ? (float) ($fileBytes / $fileCount) : null;

        return [
            'text' => $textAvg,
            'file' => $fileAvg,
        ];
    }

    /**
     * @return array<int, int>
     */
    private function getLocalHours(?string $startDate = null, ?string $endDate = null): array
    {
        $query = DB::table('stats_local_hours')
            ->select('local_hour', DB::raw('SUM(count) as total'))
            ->groupBy('local_hour');

        $this->applyDateFilter($query, $startDate, $endDate);

        $data = $query->pluck('total', 'local_hour');
        $hours = array_fill(0, 24, 0);

        foreach ($data as $hour => $total) {
            $hours[$hour] = self::asInt($total);
        }

        return $hours;
    }

    /**
     * Sums a column into a keyed map of integers.
     *
     * Database drivers return aggregates as strings or integers depending on the
     * connection, so the values are normalised here rather than at each caller.
     *
     * @return array<string, int>
     */
    private function sumByColumn(Builder $query, string $keyColumn): array
    {
        $counts = [];

        foreach ($query->pluck('total', $keyColumn) as $key => $total) {
            $counts[self::asKey($key)] = self::asInt($total);
        }

        return $counts;
    }

    private static function asInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function asKey(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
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

    private function applyDateFilter(Builder $query, ?string $startDate, ?string $endDate = null): void
    {
        if ($startDate) {
            $query->where('date', '>=', $startDate);
        }

        if ($endDate) {
            $query->where('date', '<=', $endDate);
        }
    }
}
