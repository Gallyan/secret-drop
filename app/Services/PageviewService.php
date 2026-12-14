<?php

namespace App\Services;

use App\Support\CounterExpression;
use App\Support\Referrer;
use App\Support\UserAgentClassifier;
use App\Support\VisitorLocale;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Records anonymous pageview statistics: page, bot or device, local hour and referrer, as daily counters. */
class PageviewService
{
    public function __construct(private UserAgentClassifier $userAgents)
    {
    }

    public function track(string $page, string $userAgent, string $acceptLanguage, int $tzOffset = 0, string $locale = '', string $referrer = ''): void
    {
        $now = now();
        $isBot = $this->userAgents->isBot($userAgent);

        $this->increment('stats_pageviews', $now, [
            'page' => $page,
            'is_bot' => $isBot,
            'hour' => $now->hour,
            'country' => VisitorLocale::country($acceptLanguage),
            'locale' => $locale,
        ]);

        if ($isBot) {
            $this->increment('stats_bots', $now, ['bot_name' => $this->userAgents->identifyBot($userAgent)]);
        }

        if (! $isBot) {
            $this->increment('stats_devices', $now, ['device_type' => $this->userAgents->detectDevice($userAgent)]);
            $this->increment('stats_local_hours', $now, ['local_hour' => VisitorLocale::localHour($now, $tzOffset)]);
        }

        $domain = $this->userAgents->detectAiApp($userAgent) ?? Referrer::domain($referrer, config_string('app.url'));

        if ($domain === null) {
            return;
        }

        $this->increment('stats_referrers', $now, [
            'referrer_domain' => $domain === '' ? '(direct)' : $domain,
            'is_bot' => $isBot,
        ]);
    }

    /**
     * Adds one to today's row of a counter table, the row being identified by the date and the given keys.
     *
     * @param  array<non-empty-string, bool|int|string>  $keys
     */
    private function increment(string $table, Carbon $now, array $keys): void
    {
        $uniqueBy = ['date', ...array_keys($keys)];

        DB::table($table)->upsert(
            ['date' => $now->toDateString(), ...$keys, 'count' => 1, 'created_at' => $now, 'updated_at' => $now],
            $uniqueBy,
            ['count' => CounterExpression::addTo($table, 1), 'updated_at' => $now]
        );
    }
}
