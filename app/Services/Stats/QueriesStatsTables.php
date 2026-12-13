<?php

namespace App\Services\Stats;

use Illuminate\Database\Query\Builder;

/**
 * Query helpers shared by the stats readers: date filtering and driver-independent
 * normalisation of aggregates.
 */
trait QueriesStatsTables
{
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
