<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware to prevent sensitive data from leaking into logs.
 *
 * Zero-knowledge principle: URLs containing tokens or fragments
 * must never be logged in their complete form.
 *
 * Seuls la query string sensible et le referer du server bag sont réécrits. Le chemin
 * du REQUEST_URI reste intact : avec les routes en cache, le routeur relit le server bag,
 * et un chemin masqué en [TOKEN] ne vérifie plus la contrainte du paramètre {token}.
 * Les tokens du chemin sont masqués dans les logs par App\Logging\SanitizeProcessor.
 */
class SanitizeRequestLogging
{
    /**
     * Route patterns containing sensitive tokens.
     */
    private const SENSITIVE_ROUTE_PATTERNS = [
        '#^/s/[^/]+#',           // /s/{token} - secret view
        '#^/api/secrets/[^/]+#', // /api/secrets/{token} - API endpoints
        '#^(?:/[a-z]{2})?/admin/verify/[^/]+#', // /{locale?}/admin/verify/{token} - magic links
        '#^(?:/[a-z]{2})?/superadmin/verify/[^/]+#', // /{locale?}/superadmin/verify/{token}
    ];

    private const SENSITIVE_QUERY_PARAMS = ['token', 'key', 'secret', 'admin_token'];

    public function handle(Request $request, Closure $next): Response
    {
        $this->sanitizeServerVars($request);

        return $next($request);
    }

    private function sanitizeServerVars(Request $request): void
    {
        $queryString = $request->server->getString('QUERY_STRING');

        if ($queryString !== '' && $this->containsSensitiveParams($queryString)) {
            $path = explode('?', $request->getRequestUri(), 2)[0];

            $request->server->set('QUERY_STRING', '[REDACTED]');
            $request->server->set('REQUEST_URI', "{$path}?[REDACTED]");
            $request->server->set('ORIGINAL_REQUEST_URI', '[REDACTED]');
        }

        if ($request->server->has('HTTP_REFERER')) {
            $referer = $request->server->getString('HTTP_REFERER');
            $request->server->set('HTTP_REFERER', $this->sanitizeFullUrl($referer));
        }
    }

    private function sanitizeUri(string $uri): string
    {
        foreach (self::SENSITIVE_ROUTE_PATTERNS as $pattern) {
            if (preg_match($pattern, $uri)) {
                return preg_replace('#(/[^/]+)/[A-Za-z0-9_-]{20,}#', '$1/[TOKEN]', $uri) ?? $uri;
            }
        }

        return $uri;
    }

    /** Les motifs de route sont ancrés sur le chemin : ils s'appliquent au chemin de l'URL absolue. */
    private function sanitizeFullUrl(string $url): string
    {
        $url = preg_replace('/#.*$/s', '#[REDACTED]', $url) ?? $url;
        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            return $url;
        }

        $sanitizedPath = $this->sanitizeUri($path);
        $pathPosition = strpos($url, $path);

        if ($sanitizedPath === $path || $pathPosition === false) {
            return $url;
        }

        return substr_replace($url, $sanitizedPath, $pathPosition, strlen($path));
    }

    private function containsSensitiveParams(string $queryString): bool
    {
        foreach (self::SENSITIVE_QUERY_PARAMS as $param) {
            if (str_contains(strtolower($queryString), "{$param}=")) {
                return true;
            }
        }

        return false;
    }
}
