<?php

namespace App\Services;

use App\Support\CounterExpression;
use App\Support\Referrer;
use App\Support\UserAgentClassifier;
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
            'country' => $this->detectCountry($acceptLanguage),
            'locale' => $locale,
        ]);

        if ($isBot) {
            $this->increment('stats_bots', $now, ['bot_name' => $this->userAgents->identifyBot($userAgent)]);
        }

        if (! $isBot) {
            $this->increment('stats_devices', $now, ['device_type' => $this->userAgents->detectDevice($userAgent)]);
            $this->increment('stats_local_hours', $now, ['local_hour' => $this->getLocalHour($now, $tzOffset)]);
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

    private const MIN_TZ_OFFSET_MINUTES = -840;

    private const MAX_TZ_OFFSET_MINUTES = 720;

    /** @var array<string, string> */
    private const LANG_TO_COUNTRY = [
        'en' => 'US',
        'fr' => 'FR',
        'de' => 'DE',
        'es' => 'ES',
        'it' => 'IT',
        'pt' => 'PT',
        'nl' => 'NL',
        'pl' => 'PL',
        'ja' => 'JP',
        'ko' => 'KR',
        'ar' => 'SA',
        'zh' => 'CN',
        'ru' => 'RU',
        'sv' => 'SE',
        'da' => 'DK',
        'fi' => 'FI',
        'nb' => 'NO',
        'uk' => 'UA',
        'cs' => 'CZ',
        'el' => 'GR',
        'he' => 'IL',
        'hi' => 'IN',
        'th' => 'TH',
        'vi' => 'VN',
        'tr' => 'TR',
        'id' => 'ID',
        'ms' => 'MY',
        'ro' => 'RO',
        'hu' => 'HU',
    ];

    /**
     * Pays de la langue préférée, en code de deux lettres comme la colonne l'exige.
     *
     * Seul un sous-tag de région de deux lettres est un pays : script (zh-Hant), région
     * ONU M.49 (es-419) et variantes sont ignorés, avec repli sur la langue principale.
     */
    private function detectCountry(string $acceptLanguage): string
    {
        $firstRange = explode(',', $acceptLanguage)[0];
        $subtags = explode('-', trim(explode(';', $firstRange)[0]));
        $language = strtolower(array_shift($subtags));

        foreach ($subtags as $subtag) {
            if (strlen($subtag) === 1) {
                break;
            }

            if (preg_match('/^[A-Za-z]{2}$/', $subtag) === 1) {
                return strtoupper($subtag);
            }
        }

        return self::LANG_TO_COUNTRY[$language] ?? 'XX';
    }

    /**
     * Heure locale d'après Date.getTimezoneOffset() du navigateur (minutes, positives à l'ouest d'UTC).
     *
     * Un décalage hors de la plage réelle (UTC-12 à UTC+14) vient d'un cookie falsifié : il est ignoré.
     */
    private function getLocalHour(Carbon $now, int $tzOffset): int
    {
        if ($tzOffset < self::MIN_TZ_OFFSET_MINUTES || $tzOffset > self::MAX_TZ_OFFSET_MINUTES) {
            $tzOffset = 0;
        }

        $minutesSinceMidnight = $now->hour * 60 + $now->minute - $tzOffset;

        return intdiv(($minutesSinceMidnight % 1440 + 1440) % 1440, 60);
    }
}
