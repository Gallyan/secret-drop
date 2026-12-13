<?php

namespace App\Services;

use App\Support\StatsMetrics;
use Illuminate\Http\Request;

use function Illuminate\Support\defer;

/**
 * Hidden `website` field of the public forms: humans leave it empty, bots fill it in.
 * A caught bot gets the same answer as anyone, so it learns nothing and does not retry.
 */
class HoneypotService
{
    public function __construct(private StatsCollectorService $stats)
    {
    }

    /** True when the hidden field is filled; the hit is counted after the response. */
    public function caught(Request $request): bool
    {
        if (! $request->filled('website')) {
            return false;
        }

        defer(fn () => $this->stats->increment(StatsMetrics::HONEYPOT_HITS));

        return true;
    }
}
