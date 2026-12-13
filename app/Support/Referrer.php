<?php

namespace App\Support;

/** Referrer domain as the stats count it: normalized, own site as a direct visit. */
class Referrer
{
    /**
     * Referrer host, '' for a direct visit or an own-site referrer,
     * null when the host is not a valid hostname (not tracked).
     */
    public static function domain(string $referrer, string $appUrl): ?string
    {
        if ($referrer === '') {
            return '';
        }

        $host = parse_url($referrer, PHP_URL_HOST);

        if (! $host) {
            return '';
        }

        $host = self::normalizeHost($host);

        $appHost = parse_url($appUrl, PHP_URL_HOST);

        if ($appHost) {
            $appHost = self::normalizeHost($appHost);

            $local = ['localhost', '127.0.0.1', '[::1]'];

            if ($host === $appHost || (in_array($host, $local, true) && in_array($appHost, $local, true))) {
                return '';
            }
        }

        if (! self::isValidHostname($host)) {
            return null;
        }

        return substr($host, 0, 100);
    }

    private static function normalizeHost(string $host): string
    {
        if (self::hasNonAsciiCharacters($host) && function_exists('idn_to_ascii')) {
            $host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $host;
        }

        $host = rtrim(strtolower($host), '.');

        if (str_starts_with($host, 'www.')) {
            return substr($host, 4);
        }

        return $host;
    }

    private static function isValidHostname(string $host): bool
    {
        if (strlen($host) > 253) {
            return false;
        }

        return preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)*$/', $host) === 1;
    }

    private static function hasNonAsciiCharacters(string $value): bool
    {
        return preg_match('/[^\x00-\x7F]/', $value) === 1;
    }
}
