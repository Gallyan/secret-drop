<?php

namespace Tests\Unit\Stats;

use Illuminate\Support\Facades\DB;

/**
 * Inserts raw rows into the stats tables, so the readers can be tested on known data.
 */
trait InsertsStatsRows
{
    protected function insertDaily(string $date, string $metric, int $count): void
    {
        $this->insertCounter('stats_daily', $date, ['metric' => $metric], $count);
    }

    protected function insertPageview(string $date, string $page, bool $isBot, int $hour, string $country, string $locale, int $count): void
    {
        $this->insertCounter('stats_pageviews', $date, [
            'page' => $page,
            'is_bot' => $isBot,
            'hour' => $hour,
            'country' => $country,
            'locale' => $locale,
        ], $count);
    }

    /** @param array<string, mixed> $dimensions */
    protected function insertCounter(string $table, string $date, array $dimensions, int $count): void
    {
        DB::table($table)->insert(['date' => $date] + $dimensions + [
            'count' => $count,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
