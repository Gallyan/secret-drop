<?php

namespace Tests\Feature\Middleware;

use App\Http\Middleware\EnsureAdminSession;
use App\Models\MagicLink;
use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class EnsureAdminSessionTest extends TestCase
{
    /** Routes of the admin and superadmin areas reachable without a session: login, magic link, logout. */
    private const PUBLIC_ROUTES = [
        'admin.index',
        'admin.requestAccess',
        'admin.accessSent',
        'admin.verify',
        'admin.logout',
        'superadmin.index',
        'superadmin.requestAccess',
        'superadmin.accessSent',
        'superadmin.verify',
        'superadmin.logout',
    ];

    private const SECRET_ID = '0196c7a2-3f1e-7d4b-9a8c-5e6f7a8b9c0d';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('secrets.admin_session_ttl', 15);
        Config::set('secrets.super_admin_session_ttl', 15);
    }

    /** Vérifie que chaque route admin.* / superadmin.* hors pages publiques exige la session de son propre espace. */
    public function testEveryNonPublicAreaRouteRequiresTheSessionOfItsArea(): void
    {
        // Resolving the HTTP kernel registers the middleware aliases on the router, as a request would
        $this->app->make(Kernel::class);
        $router = $this->app->make(Router::class);
        $protectedRoutes = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            $area = $this->areaOf($route);

            if ($area === null || in_array($route->getName(), self::PUBLIC_ROUTES, true)) {
                continue;
            }

            $protectedRoutes[] = $route->getName();
            $areaGuards = array_filter(
                $router->gatherRouteMiddleware($route),
                fn (mixed $middleware): bool => is_string($middleware)
                    && str_starts_with($middleware, EnsureAdminSession::class.":{$area},"),
            );

            $this->assertCount(1, $areaGuards, "La route {$route->getName()} n'exige pas la session {$area}.");
        }

        $this->assertEqualsCanonicalizing([
            'admin.dashboard',
            'admin.poll',
            'admin.revoke',
            'admin.extend',
            'superadmin.dashboard',
            'superadmin.poll',
        ], $protectedRoutes);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: Closure(): array<string, mixed>, 3: Closure(TestResponse<Response>): void}>
     */
    public static function protectedRoutesWithExpiredSession(): array
    {
        $expiredAdmin = fn (): array => [
            'admin_email_hash' => MagicLink::hashEmail('owner@example.com'),
            'admin_expires_at' => now()->subSecond()->timestamp,
        ];
        $expiredSuperAdmin = fn (): array => [
            'super_admin_verified' => true,
            'super_admin_expires_at' => now()->subSecond()->timestamp,
        ];
        $redirectsTo = fn (string $uri): Closure => function (TestResponse $response) use ($uri): void {
            $response->assertRedirect($uri);
        };
        $unauthorized = function (TestResponse $response): void {
            $response->assertUnauthorized();
            $response->assertExactJson(['error' => 'unauthenticated']);
        };

        return [
            'dashboard admin' => ['GET', '/fr/admin/dashboard', $expiredAdmin, $redirectsTo('/fr/admin')],
            'poll admin' => ['GET', '/fr/admin/dashboard/poll', $expiredAdmin, $unauthorized],
            'révocation' => ['POST', '/fr/admin/secrets/'.self::SECRET_ID.'/revoke', $expiredAdmin, $unauthorized],
            'prolongation' => ['POST', '/fr/admin/secrets/'.self::SECRET_ID.'/extend', $expiredAdmin, $unauthorized],
            'dashboard superadmin' => ['GET', '/fr/superadmin/dashboard', $expiredSuperAdmin, $redirectsTo('/fr/superadmin')],
            'poll superadmin' => ['GET', '/fr/superadmin/dashboard/poll', $expiredSuperAdmin, $unauthorized],
        ];
    }

    /**
     * Vérifie qu'une session expirée est refusée sur chaque route protégée (redirection pour les pages,
     * 401 JSON pour les appels du JS) et que ses deux clés sont oubliées.
     *
     * @param  Closure(): array<string, mixed>  $session
     * @param  Closure(TestResponse<Response>): void  $assertRefused
     */
    #[DataProvider('protectedRoutesWithExpiredSession')]
    public function testExpiredSessionIsRefusedAndForgotten(string $method, string $uri, Closure $session, Closure $assertRefused): void
    {
        $this->freezeTime();
        $sessionData = $session();

        $response = $this->withSession($sessionData)->call($method, $uri, ['hours' => 24]);

        $assertRefused($response);
        foreach (array_keys($sessionData) as $key) {
            $response->assertSessionMissing($key);
        }
    }

    /** Vérifie qu'une prolongation sans session valide renvoie 401 avant toute validation de la durée. */
    public function testExtendWithoutSessionReturns401EvenWithInvalidHours(): void
    {
        $response = $this->postJson('/fr/admin/secrets/'.self::SECRET_ID.'/extend', ['hours' => 'abc']);

        $response->assertUnauthorized();
        $response->assertExactJson(['error' => 'unauthenticated']);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, string|true>, 2: string}>
     */
    public static function pollRoutes(): array
    {
        return [
            'admin' => ['/fr/admin/dashboard/poll', ['admin_email_hash' => 'owner-email-hash'], 'admin_expires_at'],
            'superadmin' => ['/fr/superadmin/dashboard/poll', ['super_admin_verified' => true], 'super_admin_expires_at'],
        ];
    }

    /**
     * Vérifie que le poll, lancé en tâche de fond, ne prolonge pas la session : seul un affichage du dashboard le fait.
     *
     * @param  array<string, string|true>  $identity
     */
    #[DataProvider('pollRoutes')]
    public function testPollDoesNotSlideSessionExpiry(string $uri, array $identity, string $expiresKey): void
    {
        Storage::fake('secrets');
        $this->freezeTime();
        $expiresAt = now()->addMinutes(2)->timestamp;

        $response = $this->withSession([...$identity, $expiresKey => $expiresAt])->getJson($uri);

        $response->assertOk();
        $response->assertSessionHas($expiresKey, $expiresAt);
    }

    private function areaOf(Route $route): ?string
    {
        $name = (string) $route->getName();

        foreach (['admin', 'superadmin'] as $area) {
            if (str_starts_with($name, "{$area}.")) {
                return $area;
            }
        }

        return null;
    }
}
