<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Where and when a visitor is, as far as the anonymous stats need: a country and a local hour, nothing finer. */
final class VisitorLocale
{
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
    public static function country(string $acceptLanguage): string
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
    public static function localHour(CarbonInterface $now, int $tzOffset): int
    {
        if ($tzOffset < self::MIN_TZ_OFFSET_MINUTES || $tzOffset > self::MAX_TZ_OFFSET_MINUTES) {
            $tzOffset = 0;
        }

        $minutesSinceMidnight = $now->hour * 60 + $now->minute - $tzOffset;

        return intdiv(($minutesSinceMidnight % 1440 + 1440) % 1440, 60);
    }
}
