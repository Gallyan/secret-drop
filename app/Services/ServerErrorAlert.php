<?php

namespace App\Services;

use App\Mail\ServerErrorAlertMail;
use App\Support\StatsPages;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;

/**
 * Mails the operator as soon as an HTTP 5xx happens, so an outage is not discovered with the next
 * morning's digest. At most one mail per THROTTLE_SECONDS: the digest still counts every error.
 * OPERATOR_ALERTS_ENABLED=false silences it, like the other operator alerts.
 */
class ServerErrorAlert
{
    public const int THROTTLE_SECONDS = 3600;

    public const string CACHE_KEY = 'server-error-alert';

    public function notify(int $status, string $route): void
    {
        if (self::isDeploymentMaintenance($status, $route)) {
            return;
        }

        if (! Config::boolean('secrets.operator_alerts_enabled')) {
            return;
        }

        $recipient = trim(config_string('app.super_admin_email'));

        if ($recipient === '') {
            return;
        }

        if (! Cache::add(self::CACHE_KEY, now()->getTimestamp(), self::THROTTLE_SECONDS)) {
            return;
        }

        Mail::to($recipient)
            ->locale(config_string('app.fallback_locale', 'en'))
            ->send(new ServerErrorAlertMail(
                $status,
                $route,
                now()->utc()->format('Y-m-d H:i:s'),
                intdiv(self::THROTTLE_SECONDS, 60),
            ));
    }

    /** A 503 raised before routing is the maintenance page shown during a deployment, not an incident. */
    public static function isDeploymentMaintenance(int $status, string $route): bool
    {
        return $status === 503 && $route === StatsPages::UNKNOWN;
    }
}
