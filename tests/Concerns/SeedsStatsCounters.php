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
}
