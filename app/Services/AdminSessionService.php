<?php

namespace App\Services;

use App\Enums\AdminArea;
use App\Models\MagicLink;
use Illuminate\Http\Request;
use LogicException;

/**
 * Session opened by a magic link in the admin or superadmin area: a value under the area's key
 * plus an expiry timestamp, both forgotten as soon as the session is found unusable.
 */
class AdminSessionService
{
    /** Request attribute holding the session value once EnsureAdminSession has let the request through. */
    public const IDENTITY_ATTRIBUTE = 'admin_session_identity';

    /**
     * The session value, or null if missing, expired or without expiry. Never renews the session.
     */
    public function current(Request $request, AdminArea $area): mixed
    {
        $value = $request->session()->get($area->sessionKey());

        if (! $value) {
            return null;
        }

        $expiresAt = $request->session()->get($area->sessionExpiresKey());

        if (! is_int($expiresAt) || $expiresAt < now()->timestamp) {
            $request->session()->forget([$area->sessionKey(), $area->sessionExpiresKey()]);

            return null;
        }

        return $value;
    }

    /** Starts a fresh session (new id, against fixation) for the holder of a just-consumed magic link. */
    public function open(Request $request, AdminArea $area, MagicLink $magicLink): void
    {
        $request->session()->regenerate();
        $request->session()->put($area->sessionKey(), $area->sessionValue($magicLink));
        $this->renew($request, $area);
    }

    public function renew(Request $request, AdminArea $area): void
    {
        $request->session()->put($area->sessionExpiresKey(), now()->addMinutes($area->sessionTtl())->timestamp);
    }

    public function end(Request $request): void
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    /** Email hash of the secrets owner, as exposed by EnsureAdminSession on admin routes. */
    public function ownerEmailHash(Request $request): string
    {
        $emailHash = $request->attributes->get(self::IDENTITY_ATTRIBUTE);

        if (! is_string($emailHash) || $emailHash === '') {
            throw new LogicException('Admin route reached without the admin.session middleware.');
        }

        return $emailHash;
    }
}
