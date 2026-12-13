<?php

namespace App\Services\Stats;

use Illuminate\Support\Facades\DB;

/**
 * Audience read from the pageview tables: pageviews, local hours, referrers, bots and devices.
 */
class AudienceStats
{
    use QueriesStatsTables;

    /** Number of referrer domains shown on the dashboard. */
    public const TOP_REFERRERS_LIMIT = 20;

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
}
