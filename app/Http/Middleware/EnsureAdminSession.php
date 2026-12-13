<?php

namespace App\Http\Middleware;

use App\Enums\AdminArea;
use App\Services\AdminSessionService;
use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only with a usable admin or superadmin session, then exposes the session
 * value to the controller (AdminSessionService::IDENTITY_ATTRIBUTE).
 *
 * Usage: `admin.session:{area},{mode}`. The mode is explicit rather than guessed from the headers:
 * - page: a refused request is redirected to the area's login page, a granted one slides the expiry;
 * - json: a refused request gets a 401 JSON, a granted one leaves the expiry alone, so background
 *   polling cannot keep a forgotten session alive.
 */
class EnsureAdminSession
{
    public const PAGE = 'page';

    public const JSON = 'json';

    public function __construct(private AdminSessionService $session)
    {
    }

    public function handle(Request $request, Closure $next, string $area, string $mode): Response
    {
        $adminArea = AdminArea::from($area);

        if (! in_array($mode, [self::PAGE, self::JSON], true)) {
            throw new InvalidArgumentException("Unknown admin.session mode [{$mode}].");
        }

        $identity = $this->session->current($request, $adminArea);

        if (! $identity) {
            return $mode === self::JSON
                ? response()->json(['error' => 'unauthenticated'], 401)
                : redirect()->route($adminArea->routeName('index'));
        }

        if ($mode === self::PAGE) {
            $this->session->renew($request, $adminArea);
        }

        $request->attributes->set(AdminSessionService::IDENTITY_ATTRIBUTE, $identity);

        return $next($request);
    }
}
