<?php

namespace App\Services;

use App\Enums\AdminArea;
use App\Models\MagicLink;
use App\Support\StatsMetrics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

use function Illuminate\Support\defer;

use Illuminate\View\View;

/**
 * Magic link flow shared by the admin and superadmin areas, from the access form to the logout.
 * Sending the link stays with each controller: who may receive one differs between the areas.
 */
class MagicLinkAccessService
{
    public function __construct(
        private StatsCollectorService $stats,
        private AdminSessionService $session,
    ) {
    }

    /**
     * True when a bot filled the hidden `website` field; the hit is counted after the response,
     * and the caller answers as for any request so the bot learns nothing.
     */
    public function caughtInHoneypot(Request $request): bool
    {
        if (! $request->filled('website')) {
            return false;
        }

        defer(fn () => $this->stats->increment(StatsMetrics::HONEYPOT_HITS));

        return true;
    }

    /**
     * GET only shows a confirmation page, so mail scanners following the link do not consume it;
     * the POST from that page consumes the link and opens the session.
     */
    public function verify(Request $request, AdminArea $area, #[\SensitiveParameter] string $token): View|RedirectResponse
    {
        $magicLink = MagicLink::findByToken($token);

        if (! $magicLink || ! $area->accepts($magicLink)) {
            return view($area->invalidLinkView());
        }

        if (! $magicLink->isValid()) {
            return view($area->invalidLinkView());
        }

        if ($request->isMethod('GET')) {
            return view($area->verifyConfirmView(), [
                'token' => $token,
            ]);
        }

        if (! $magicLink->markAsUsed()) {
            return view($area->invalidLinkView());
        }

        defer(fn () => $this->stats->incrementDailyAndHourly(StatsMetrics::MAGIC_LINKS_USED));

        $this->session->open($request, $area, $magicLink);

        return redirect()->route($area->routeName('dashboard'));
    }

    public function logout(Request $request, AdminArea $area): RedirectResponse
    {
        $this->session->end($request);

        return redirect()->route($area->routeName('index'));
    }
}
