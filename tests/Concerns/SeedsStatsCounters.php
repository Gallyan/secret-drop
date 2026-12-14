<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Seeds the stats_* counter tables, which have no model and so no factory.
 * Each row gives its date, the columns of its unique key and its count; the timestamps are filled in.
 */
trait SeedsStatsCounters
{
    /** @param array<string, bool|int|string> ...$rows */
    protected function seedCounters(string $table, array ...$rows): void
    {
        $now = now();

        DB::table($table)->insert(array_map(
            fn (array $row): array => [...$row, 'created_at' => $now, 'updated_at' => $now],
            $rows,
        ));
    }

    protected function seedDaily(string $date, string $metric, int $count): void
    {
        $this->seedCounters('stats_daily', ['date' => $date, 'metric' => $metric, 'count' => $count]);
    }

    protected function seedPageview(string $date, string $page, bool $isBot, int $hour, string $country, string $locale, int $count): void
    {
        $this->seedCounters('stats_pageviews', [
            'date' => $date,
            'page' => $page,
            'is_bot' => $isBot,
            'hour' => $hour,
            'country' => $country,
            'locale' => $locale,
            'count' => $count,
        ]);
    }
}
