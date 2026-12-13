<?php

namespace App\Services\Stats;

use App\Support\StatsMetrics;

/**
 * Assembles everything the superadmin dashboard and its poll endpoint display for a period.
 *
 * @phpstan-type HourlyStats array{
 *     created: array<int, int>,
 *     read: array<int, int>,
 *     magic_links_requested: array<int, int>,
 *     magic_links_used: array<int, int>,
 *     secrets_extended: array<int, int>,
 *     errors_4xx: array<int, int>,
 *     errors_5xx: array<int, int>,
 *     pageviews_human: array<int, int>,
 *     pageviews_bot: array<int, int>
 * }
 */
class SuperAdminDashboardStats
{
    public function __construct(
        private SecretActivityStats $secretActivity,
        private AudienceStats $audience,
        private ErrorStats $errors,
        private SystemHealthStats $systemHealth,
    ) {
    }

    /**
     * Dashboard data for a period already validated by the caller.
     *
     * @return array{
     *     stats: array{
     *         period: string,
     *         days: int|null,
     *         start_date: string,
     *         end_date: string,
     *         metrics: array<string, array<string, int>>,
     *         totals: array<string, int>
     *     },
     *     period: string,
     *     hourly: HourlyStats|null,
     *     heatmapCreated: array<int, array<int, int>>,
     *     heatmapRead: array<int, array<int, int>>,
     *     avgFirstReadDelay: float|null,
     *     currentDiskUsage: int,
     *     pageviews: array{
     *         total_human: int,
     *         total_bot: int,
     *         by_page: array<string, array{human: int, bot: int}>,
     *         by_country: array<string, int>,
     *         by_language: array<string, int>,
     *         by_hour: array<int, int>,
     *         by_local_hour: array<int, int>,
     *         daily: array<string, array{human: int, bot: int}>
     *     },
     *     readRate: float|null,
     *     creatorConcentration: array{unique_creators: int, gini: float},
     *     systemHealth: array{active_secrets: int, total_files: int, pending_cleanup: int},
     *     referrers: array<string, array{human: int, bot: int}>,
     *     botStats: array<string, int>,
     *     deviceStats: array<string, int>,
     *     errorStats: array{
     *         total_4xx: int,
     *         total_5xx: int,
     *         total_honeypot: int,
     *         by_code: array<int, int>,
     *         by_route: array<string, array<int, int>>,
     *         not_found_paths: array<string, int>
     *     },
     *     responseTime: array{p95: float|null, by_group: array<string, float|null>},
     *     avgSecretSize: array{text: float|null, file: float|null}
     * }
     */
    public function forPeriod(string $period): array
    {
        $stats = $this->secretActivity->getStats($period);
        $startDate = $period === 'all' ? null : $stats['start_date'];
        $isSingleDay = in_array($period, ['today', 'yesterday'], true);
        $endDate = $isSingleDay ? $stats['end_date'] : null;

        return [
            'stats' => $stats,
            'period' => $period,
            'hourly' => $isSingleDay ? $this->hourly($stats['end_date']) : null,
            'heatmapCreated' => $this->secretActivity->getHeatmap(StatsMetrics::HEATMAP_SECRETS_CREATED, $startDate, $endDate),
            'heatmapRead' => $this->secretActivity->getHeatmap(StatsMetrics::HEATMAP_SECRETS_READ, $startDate, $endDate),
            'avgFirstReadDelay' => $this->secretActivity->getAverageFirstReadDelay($startDate, $endDate),
            'currentDiskUsage' => $this->systemHealth->getCurrentDiskUsage(),
            'pageviews' => $this->audience->getPageviews($startDate, $endDate),
            'readRate' => $this->secretActivity->getReadRate($startDate, $endDate),
            'creatorConcentration' => $this->secretActivity->getCreatorConcentration(),
            'systemHealth' => $this->systemHealth->getSystemHealth(),
            'referrers' => $this->audience->getReferrers($startDate, $endDate),
            'botStats' => $this->audience->getBotStats($startDate, $endDate),
            'deviceStats' => $this->audience->getDeviceStats($startDate, $endDate),
            'errorStats' => [
                'total_4xx' => $stats['totals'][StatsMetrics::HTTP_ERRORS_4XX] ?? 0,
                'total_5xx' => $stats['totals'][StatsMetrics::HTTP_ERRORS_5XX] ?? 0,
                'total_honeypot' => $stats['totals'][StatsMetrics::HONEYPOT_HITS] ?? 0,
                'by_code' => $this->errors->getErrorCodeBreakdown($startDate, $endDate),
                'by_route' => $this->errors->getErrorRoutes($startDate, $endDate),
                'not_found_paths' => $this->errors->getNotFoundPaths($startDate, $endDate),
            ],
            'responseTime' => $this->errors->getResponseTimeP95($startDate, $endDate),
            'avgSecretSize' => $this->secretActivity->getAverageSecretSize($startDate, $endDate),
        ];
    }

    /**
     * Hourly series of a single day, in UTC.
     *
     * @return HourlyStats
     */
    public function hourly(string $date): array
    {
        $pageviews = $this->audience->getHourlyPageviews($date);

        return [
            'created' => $this->secretActivity->getHourlyBreakdown(StatsMetrics::HEATMAP_SECRETS_CREATED, $date),
            'read' => $this->secretActivity->getHourlyBreakdown(StatsMetrics::HEATMAP_SECRETS_READ, $date),
            'magic_links_requested' => $this->secretActivity->getHourlyBreakdown(StatsMetrics::MAGIC_LINKS_REQUESTED, $date),
            'magic_links_used' => $this->secretActivity->getHourlyBreakdown(StatsMetrics::MAGIC_LINKS_USED, $date),
            'secrets_extended' => $this->secretActivity->getHourlyBreakdown(StatsMetrics::SECRETS_EXTENDED, $date),
            'errors_4xx' => $this->secretActivity->getHourlyBreakdown(StatsMetrics::HTTP_ERRORS_4XX, $date),
            'errors_5xx' => $this->secretActivity->getHourlyBreakdown(StatsMetrics::HTTP_ERRORS_5XX, $date),
            'pageviews_human' => $pageviews['human'],
            'pageviews_bot' => $pageviews['bot'],
        ];
    }
}
