<?php

namespace App\Services;

use App\Support\CounterExpression;
use App\Support\StatsMetrics;
use Illuminate\Support\Facades\DB;

/**
 * Records analytics counters: daily metrics, hourly heatmap, error routes and 404 paths.
 *
 * Pageviews are recorded by PageviewService and response times by the TrackResponseTime
 * middleware; the readers in App\Services\Stats read everything back.
 */
class StatsCollectorService
{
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

    public function trackFirstReadDelay(int $delaySeconds): void
    {
        $this->increment(StatsMetrics::FIRST_READ_DELAY_TOTAL, $delaySeconds);
        $this->increment(StatsMetrics::FIRST_READ_DELAY_COUNT);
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
}
