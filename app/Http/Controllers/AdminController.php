<?php

namespace App\Http\Controllers;

use App\Enums\AdminArea;
use App\Http\Requests\ExtendSecretRequest;
use App\Http\Requests\RequestAdminAccessRequest;
use App\Mail\MagicLinkMail;
use App\Models\MagicLink;
use App\Models\Secret;
use App\Services\AdminSessionService;
use App\Services\MagicLinkAccessService;
use App\Services\SecretStorageService;
use App\Services\StatsCollectorService;
use App\Services\TokenService;
use App\Support\StatsMetrics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

use function Illuminate\Support\defer;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function __construct(
        private TokenService $tokenService,
        private SecretStorageService $storage,
        private StatsCollectorService $stats,
        private AdminSessionService $session,
        private MagicLinkAccessService $access,
    ) {
    }

    public function index(Request $request): View|RedirectResponse
    {
        if ($this->session->current($request, AdminArea::Admin)) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.index');
    }

    public function requestAccess(RequestAdminAccessRequest $request): RedirectResponse
    {
        if ($this->access->caughtInHoneypot($request)) {
            return redirect()->route('admin.accessSent');
        }

        $email = $request->email();
        $locale = app()->getLocale();

        defer(fn () => $this->sendMagicLinkIfOwner($email, $locale));

        return redirect()->route('admin.accessSent');
    }

    /**
     * Runs after the response is sent, so known, unknown and rate-limited
     * emails all get the same response in the same time.
     */
    private function sendMagicLinkIfOwner(string $email, string $locale): void
    {
        $emailHash = MagicLink::hashEmail($email);

        if (! Secret::ownedBy($emailHash)->exists()) {
            return;
        }

        // A link has just reached the owner's inbox: a third party cannot trigger more mail
        if (MagicLink::wasIssuedRecently($emailHash)) {
            return;
        }

        if ($this->aliasLimitReached($email)) {
            return;
        }

        $tokenData = $this->tokenService->generateMagicLinkToken();
        $verifyUrl = route('admin.verify', ['locale' => $locale, 'token' => $tokenData['token']]);

        $issued = MagicLink::issueExclusively(
            $emailHash,
            $tokenData['hash'],
            function () use ($email, $locale, $verifyUrl): void {
                Mail::to($email)->locale($locale)->send(new MagicLinkMail($verifyUrl));
            },
        );

        if (! $issued) {
            return;
        }

        $this->stats->incrementDailyAndHourly(StatsMetrics::MAGIC_LINKS_REQUESTED);
    }

    /**
     * Each +tag alias of a mailbox is a distinct owner with its own pending link, so aliases share an hourly
     * cap on their mailbox. The base address is exempt: aliases registered by someone else cannot exhaust it.
     */
    private function aliasLimitReached(string $email): bool
    {
        $mailbox = MagicLink::canonicalMailbox($email);
        $maxPerHour = Config::integer('secrets.magic_link_max_per_recipient_per_hour');

        if ($mailbox === strtolower(trim($email))) {
            return false;
        }

        if ($maxPerHour <= 0) {
            return false;
        }

        $key = 'magic-link-recipient:'.MagicLink::hashEmail($mailbox);

        if (RateLimiter::tooManyAttempts($key, $maxPerHour)) {
            return true;
        }

        RateLimiter::hit($key, 3600);

        return false;
    }

    public function verify(Request $request, string $locale, #[\SensitiveParameter] string $token): View|RedirectResponse
    {
        return $this->access->verify($request, AdminArea::Admin, $token);
    }

    public function dashboard(Request $request): View
    {
        $secrets = Secret::ownedBy($this->session->ownerEmailHash($request))
            ->orderByDesc('created_at')
            ->paginate(5);

        return view('admin.dashboard', ['secrets' => $secrets]);
    }

    public function poll(Request $request): JsonResponse
    {
        $page = $request->integer('page', 1);
        $knownIds = array_filter(explode(',', $request->string('known')->toString()));

        $secrets = Secret::ownedBy($this->session->ownerEmailHash($request))
            ->orderByDesc('created_at')
            ->paginate(5, ['*'], 'page', $page);

        $newCardsHtml = [];
        foreach ($secrets as $secret) {
            if (! empty($knownIds) && ! in_array($secret->id, $knownIds, true)) {
                $newCardsHtml[$secret->id] = view('admin.secret-card', ['secret' => $secret])->render();
            }
        }

        return response()->json([
            'total' => $secrets->total(),
            'secrets' => $secrets->map(fn (Secret $secret) => [
                'id' => $secret->id,
                'read_count' => $secret->read_count,
                'fetch_count' => $secret->fetch_count,
                'max_views' => $secret->max_views,
                'first_read_at' => $secret->first_read_at?->toIso8601String(),
                'expire_at' => $secret->expire_at?->toIso8601String(),
                'is_revoked' => $secret->isRevoked(),
                'is_expired' => $secret->isExpired(),
                'has_reached_max_views' => $secret->hasReachedMaxViews(),
                'is_accessible' => $secret->isAccessible(),
            ]),
            'new_cards_html' => $newCardsHtml,
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        return $this->access->logout($request, AdminArea::Admin);
    }

    public function revoke(Request $request, string $locale, string $id): JsonResponse
    {
        $secret = $this->findOwnedSecret($request, $id);

        if (! $secret) {
            return response()->json(['error' => 'not_found'], 404);
        }

        if ($secret->isRevoked()) {
            return response()->json(['error' => 'already_revoked'], 409);
        }

        if ($secret->hasReachedMaxViews()) {
            return response()->json(['error' => 'already_consumed'], 409);
        }

        if ($secret->type->isFile() && $secret->file_path) {
            $this->storage->delete($secret->file_path);
        }

        $secret->revoked_at = now();
        $secret->destroyContent();

        defer(fn () => $this->stats->increment(StatsMetrics::SECRETS_REVOKED));

        return response()->json(['success' => true]);
    }

    public function extend(ExtendSecretRequest $request, string $locale, string $id): JsonResponse
    {
        $secret = $this->findOwnedSecret($request, $id);

        if (! $secret) {
            return response()->json(['error' => 'not_found'], 404);
        }

        if ($secret->isRevoked()) {
            return response()->json(['error' => 'revoked'], 409);
        }

        if ($secret->isExpired()) {
            return response()->json(['error' => 'expired'], 409);
        }

        if ($secret->hasReachedMaxViews()) {
            return response()->json(['error' => 'already_consumed'], 409);
        }

        $baseDate = $secret->expire_at ?? now();
        $latestExpireAt = $secret->created_at->copy()->addHours($this->longestExpirationHours());
        $newExpireAt = $baseDate->copy()->addHours($request->hours())->min($latestExpireAt);

        if ($newExpireAt->lessThanOrEqualTo($baseDate)) {
            return response()->json(['error' => 'max_expiry_reached'], 409);
        }

        $secret->expire_at = $newExpireAt;
        $secret->save();

        defer(fn () => $this->stats->incrementDailyAndHourly(StatsMetrics::SECRETS_EXTENDED));

        return response()->json([
            'success' => true,
            'expire_at' => $secret->expire_at->toIso8601String(),
        ]);
    }

    /** Another owner's secret is reported as missing, so its existence is not revealed. */
    private function findOwnedSecret(Request $request, string $id): ?Secret
    {
        return Secret::ownedBy($this->session->ownerEmailHash($request))
            ->where('id', $id)
            ->first();
    }

    private function longestExpirationHours(): int
    {
        $expirations = array_filter(Config::array('secrets.expirations'), is_int(...));

        if ($expirations === []) {
            return 0;
        }

        return max($expirations);
    }
}
