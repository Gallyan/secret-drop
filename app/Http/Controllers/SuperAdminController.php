<?php

namespace App\Http\Controllers;

use App\Http\Requests\RequestSuperAdminAccessRequest;
use App\Mail\SuperAdminMagicLinkMail;
use App\Models\MagicLink;
use App\Services\StatsService;
use App\Services\TokenService;
use App\Support\StatsPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

use function Illuminate\Support\defer;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class SuperAdminController extends Controller
{
    use Concerns\HasSessionAuth;

    protected const SESSION_KEY = 'super_admin_verified';
    protected const SESSION_EXPIRES_KEY = 'super_admin_expires_at';
    private const VALID_PERIODS = ['today', 'yesterday', '7d', '30d', '90d', '1y', 'all'];

    private function sessionTtl(): int
    {
        return Config::integer('secrets.super_admin_session_ttl');
    }

    public function __construct(
        private TokenService $tokenService,
        private StatsService $stats,
    ) {
    }

    public function index(Request $request): View|RedirectResponse
    {
        if ($this->getSessionAuth($request)) {
            return redirect()->route('superadmin.dashboard');
        }

        return view('superadmin.index');
    }

    public function requestAccess(RequestSuperAdminAccessRequest $request): RedirectResponse
    {
        if ($request->filled('website')) {
            defer(fn () => $this->stats->increment(StatsService::HONEYPOT_HITS));

            return redirect()->route('superadmin.accessSent');
        }

        $email = strtolower(trim($request->email()));
        $locale = app()->getLocale();

        defer(fn () => $this->sendMagicLinkIfSuperAdmin($email, $locale));

        return redirect()->route('superadmin.accessSent');
    }

    /**
     * Runs after the response is sent, so matching, non-matching and
     * rate-limited emails all get the same response in the same time.
     */
    private function sendMagicLinkIfSuperAdmin(string $email, string $locale): void
    {
        $superAdminEmail = strtolower(trim(config_string('app.super_admin_email')));

        if ($superAdminEmail === '') {
            return;
        }

        if (! hash_equals($superAdminEmail, $email)) {
            return;
        }

        // The resend cooldown bounds the mails; an hourly counter would let anyone knowing the
        // address exhaust it and keep the super-admin out
        if (MagicLink::wasIssuedRecently(MagicLink::SUPER_ADMIN_EMAIL_HASH)) {
            return;
        }

        $tokenData = $this->tokenService->generateMagicLinkToken();
        $url = route('superadmin.verify', ['locale' => $locale, 'token' => $tokenData['token']]);

        $issued = MagicLink::issueExclusively(
            MagicLink::SUPER_ADMIN_EMAIL_HASH,
            $tokenData['hash'],
            function () use ($email, $locale, $url): void {
                Mail::to($email)->locale($locale)->send(new SuperAdminMagicLinkMail($url));
            },
        );

        if (! $issued) {
            return;
        }

        $this->stats->incrementDailyAndHourly(StatsService::MAGIC_LINKS_REQUESTED);
    }

    public function verify(Request $request, string $locale, #[\SensitiveParameter] string $token): View|RedirectResponse
    {
        $magicLink = MagicLink::findByToken($token);

        if (! $magicLink || ! $magicLink->isSuperAdmin()) {
            return view('superadmin.invalid-link');
        }

        if (! $magicLink->isValid()) {
            return view('superadmin.invalid-link');
        }

        if ($request->isMethod('GET')) {
            return view('superadmin.verify-confirm', [
                'token' => $token,
            ]);
        }

        if (! $magicLink->markAsUsed()) {
            return view('superadmin.invalid-link');
        }

        defer(fn () => $this->stats->incrementDailyAndHourly(StatsService::MAGIC_LINKS_USED));

        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, true);
        $request->session()->put(self::SESSION_EXPIRES_KEY, now()->addMinutes($this->sessionTtl())->timestamp);

        return redirect()->route('superadmin.dashboard');
    }

    public function dashboard(Request $request): View|RedirectResponse
    {
        if (! $this->getSessionAuth($request)) {
            return redirect()->route('superadmin.index');
        }

        $this->renewSessionExpiry($request);

        $data = $this->collectStats($request);
        $data['pageLabels'] = StatsPages::labels();

        return view('superadmin.dashboard', $data);
    }

    public function poll(Request $request): JsonResponse
    {
        if (! $this->getSessionAuth($request)) {
            return response()->json(['error' => 'unauthenticated'], 401);
        }

        return response()->json($this->collectStats($request));
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('superadmin.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function collectStats(Request $request): array
    {
        $period = $request->input('period', '30d');

        if (! in_array($period, self::VALID_PERIODS, true)) {
            $period = '30d';
        }

        $stats = $this->stats->getStats($period);
        $startDate = $period === 'all' ? null : $stats['start_date'];
        $isSingleDay = in_array($period, ['today', 'yesterday'], true);
        $endDate = $isSingleDay ? $stats['end_date'] : null;

        return [
            'stats' => $stats,
            'period' => $period,
            'hourly' => $isSingleDay ? $this->hourlyStats($stats['end_date']) : null,
            'heatmapCreated' => $this->stats->getHeatmap(StatsService::HEATMAP_SECRETS_CREATED, $startDate, $endDate),
            'heatmapRead' => $this->stats->getHeatmap(StatsService::HEATMAP_SECRETS_READ, $startDate, $endDate),
            'avgFirstReadDelay' => $this->stats->getAverageFirstReadDelay($startDate, $endDate),
            'currentDiskUsage' => $this->stats->getCurrentDiskUsage(),
            'pageviews' => $this->stats->getPageviews($startDate, $endDate),
            'readRate' => $this->stats->getReadRate($startDate, $endDate),
            'creatorConcentration' => $this->stats->getCreatorConcentration(),
            'systemHealth' => $this->stats->getSystemHealth(),
            'referrers' => $this->stats->getReferrers($startDate, $endDate),
            'botStats' => $this->stats->getBotStats($startDate, $endDate),
            'deviceStats' => $this->stats->getDeviceStats($startDate, $endDate),
            'errorStats' => [
                'total_4xx' => $stats['totals'][StatsService::HTTP_ERRORS_4XX] ?? 0,
                'total_5xx' => $stats['totals'][StatsService::HTTP_ERRORS_5XX] ?? 0,
                'total_honeypot' => $stats['totals'][StatsService::HONEYPOT_HITS] ?? 0,
                'by_code' => $this->stats->getErrorCodeBreakdown($startDate, $endDate),
                'by_route' => $this->stats->getErrorRoutes($startDate, $endDate),
                'not_found_paths' => $this->stats->getNotFoundPaths($startDate, $endDate),
            ],
            'responseTime' => $this->stats->getResponseTimeP95($startDate, $endDate),
            'avgSecretSize' => $this->stats->getAverageSecretSize($startDate, $endDate),
        ];
    }

    /**
     * @return array<string, array<int, int>>
     */
    private function hourlyStats(string $date): array
    {
        $pageviews = $this->stats->getHourlyPageviews($date);

        return [
            'created' => $this->stats->getHourlyBreakdown(StatsService::HEATMAP_SECRETS_CREATED, $date),
            'read' => $this->stats->getHourlyBreakdown(StatsService::HEATMAP_SECRETS_READ, $date),
            'magic_links_requested' => $this->stats->getHourlyBreakdown(StatsService::MAGIC_LINKS_REQUESTED, $date),
            'magic_links_used' => $this->stats->getHourlyBreakdown(StatsService::MAGIC_LINKS_USED, $date),
            'secrets_extended' => $this->stats->getHourlyBreakdown(StatsService::SECRETS_EXTENDED, $date),
            'errors_4xx' => $this->stats->getHourlyBreakdown(StatsService::HTTP_ERRORS_4XX, $date),
            'errors_5xx' => $this->stats->getHourlyBreakdown(StatsService::HTTP_ERRORS_5XX, $date),
            'pageviews_human' => $pageviews['human'],
            'pageviews_bot' => $pageviews['bot'],
        ];
    }
}
