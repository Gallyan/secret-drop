<?php

use App\Http\Middleware\EnsureAdminSession;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\NoCacheHeaders;
use App\Http\Middleware\PreventRequestForgery;
use App\Http\Middleware\SanitizeRequestLogging;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ThrottleWithPow;
use App\Http\Middleware\TrackHttpErrors;
use App\Http\Middleware\TrackPageView;
use App\Http\Middleware\TrackResponseTime;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustHosts(at: function (): array {
            $appHost = parse_url(Config::string('app.url'), PHP_URL_HOST);

            return is_string($appHost) ? ['^'.preg_quote($appHost).'$'] : [];
        }, subdomains: false);

        $middleware->prepend(SanitizeRequestLogging::class);
        $middleware->prepend(ForceHttps::class);
        $middleware->append(SetLocale::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->append(TrackHttpErrors::class);

        $middleware->web(replace: [
            \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class => PreventRequestForgery::class,
        ]);

        $middleware->appendToGroup('web', TrackPageView::class);
        $middleware->appendToGroup('web', TrackResponseTime::class);
        $middleware->appendToGroup('web', \Illuminate\Routing\Middleware\ThrottleRequests::class.':global');
        $middleware->appendToGroup('api', TrackResponseTime::class);
        $middleware->appendToGroup('api', \Illuminate\Routing\Middleware\ThrottleRequests::class.':global');

        // Framework order, except that throttling runs before cookies and session: a request refused with a
        // 429 must not leave a session file behind, or the per-IP limit would not bound session storage
        $middleware->priority([
            \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \Illuminate\Contracts\Session\Middleware\AuthenticatesSessions::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \Illuminate\Auth\Middleware\Authorize::class,
        ]);

        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: SetLocale::class,
        );

        // The owner's session must be checked before {ownedSecret} is resolved against it
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: EnsureAdminSession::class,
        );

        $middleware->encryptCookies(except: ['tz_offset']);

        $middleware->alias([
            'throttle.pow' => ThrottleWithPow::class,
            'no.cache' => NoCacheHeaders::class,
            'admin.session' => EnsureAdminSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (QueryException $e, Request $request) {
            // The API is also called without an Accept header (secret viewer), hence the path check
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['error' => 'server_error'], 500);
            }

            return response()->view('errors.minimal', [], 500);
        });
    })->create();
