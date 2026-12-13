<?php

namespace App\Http\Controllers;

use App\Enums\AdminArea;
use App\Http\Requests\RequestSuperAdminAccessRequest;
use App\Mail\SuperAdminMagicLinkMail;
use App\Models\MagicLink;
use App\Services\AdminSessionService;
use App\Services\HoneypotService;
use App\Services\MagicLinkAccessService;
use App\Services\Stats\SuperAdminDashboardStats;
use App\Services\StatsCollectorService;
use App\Services\TokenService;
use App\Support\StatsMetrics;
use App\Support\StatsPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

use function Illuminate\Support\defer;

use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class SuperAdminController extends Controller
{
    private const VALID_PERIODS = ['today', 'yesterday', '7d', '30d', '90d', '1y', 'all'];

    public function __construct(
        private TokenService $tokenService,
        private SuperAdminDashboardStats $dashboardStats,
        private StatsCollectorService $statsCollector,
        private AdminSessionService $session,
        private MagicLinkAccessService $access,
        private HoneypotService $honeypot,
    ) {
    }

    public function index(Request $request): View|RedirectResponse
    {
        if ($this->session->current($request, AdminArea::SuperAdmin)) {
            return redirect()->route('superadmin.dashboard');
        }

        return view('superadmin.index');
    }

    public function requestAccess(RequestSuperAdminAccessRequest $request): RedirectResponse
    {
        if ($this->honeypot->caught($request)) {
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

        $this->statsCollector->incrementDailyAndHourly(StatsMetrics::MAGIC_LINKS_REQUESTED);
    }

    public function verify(Request $request, string $locale, #[\SensitiveParameter] string $token): View|RedirectResponse
    {
        return $this->access->verify($request, AdminArea::SuperAdmin, $token);
    }

    public function dashboard(Request $request): View
    {
        $data = $this->collectStats($request);
        $data['pageLabels'] = StatsPages::labels();

        return view('superadmin.dashboard', $data);
    }

    public function poll(Request $request): JsonResponse
    {
        return response()->json($this->collectStats($request));
    }

    public function logout(Request $request): RedirectResponse
    {
        return $this->access->logout($request, AdminArea::SuperAdmin);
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

        return $this->dashboardStats->forPeriod($period);
    }
}
