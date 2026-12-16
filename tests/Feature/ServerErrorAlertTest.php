<?php

namespace Tests\Feature;

use App\Mail\ServerErrorAlertMail;
use App\Services\ServerErrorAlert;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\CacheBasedMaintenanceMode;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ServerErrorAlertTest extends TestCase
{
    private const OPERATOR_EMAIL = 'operator@example.test';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Exceptions::fake([RuntimeException::class]);
        Config::set('app.super_admin_email', self::OPERATOR_EMAIL);
        Config::set('secrets.operator_alerts_enabled', true);

        Route::middleware('web')->get('/test-5xx/{token}', function (): void {
            throw new RuntimeException('boom');
        });
    }

    /** Vérifie qu'une 5xx envoie tout de suite une alerte à l'opérateur, avec le statut et le gabarit de route, jamais l'URL. */
    public function testServerErrorMailsTheOperatorRightAway(): void
    {
        $this->travelTo('2026-12-16 09:15:42');

        $this->get('/test-5xx/super-secret-token-value')->assertInternalServerError();

        Mail::assertSent(ServerErrorAlertMail::class, function (ServerErrorAlertMail $mail): bool {
            $html = $mail->render();

            return $mail->hasTo(self::OPERATOR_EMAIL)
                && $mail->status === 500
                && $mail->route === 'test-5xx/{token}'
                && $mail->occurredAt === '2026-12-16 09:15:42'
                && ! str_contains($html, 'super-secret-token-value');
        });
    }

    /** Vérifie qu'une seule alerte part par heure, puis qu'une nouvelle 5xx alerte à nouveau. */
    public function testAtMostOneAlertPerHour(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $this->get('/test-5xx/a')->assertInternalServerError();

        $this->travelTo('2026-12-16 09:59:00');
        $this->get('/test-5xx/b')->assertInternalServerError();

        Mail::assertSentCount(1);

        $this->travelTo('2026-12-16 10:00:01');
        $this->get('/test-5xx/c')->assertInternalServerError();

        Mail::assertSentCount(2);
        $this->assertSame(3, (int) DB::table('stats_error_routes')->sum('count'));
    }

    /** Vérifie que la page de maintenance d'un déploiement n'alerte pas. */
    public function testDeploymentMaintenanceDoesNotAlert(): void
    {
        $maintenance = new CacheBasedMaintenanceMode(app('cache'), 'array', 'test:down');
        $maintenance->activate([]);
        $this->app->instance(MaintenanceMode::class, $maintenance);

        $this->getJson('/api/secrets/'.str_repeat('b', 32))->assertServiceUnavailable();

        Mail::assertNothingSent();
    }

    /** Vérifie que OPERATOR_ALERTS_ENABLED=false coupe l'alerte, sans empêcher de compter l'erreur. */
    public function testDisabledOperatorAlertsSendNothing(): void
    {
        Config::set('secrets.operator_alerts_enabled', false);

        $this->get('/test-5xx/a')->assertInternalServerError();

        Mail::assertNothingSent();
        $this->assertDatabaseCount('stats_error_routes', 1);
    }

    /** Vérifie que sans adresse d'opérateur aucune alerte n'est tentée ni réservée pour l'heure. */
    public function testNoOperatorEmailSendsNothing(): void
    {
        Config::set('app.super_admin_email', '');

        $this->get('/test-5xx/a')->assertInternalServerError();

        Mail::assertNothingSent();
        $this->assertFalse(cache()->has(ServerErrorAlert::CACHE_KEY));
    }

    /** Vérifie qu'une 4xx n'alerte pas. */
    public function testClientErrorDoesNotAlert(): void
    {
        $this->get('/page-qui-n-existe-pas')->assertNotFound();

        Mail::assertNothingSent();
    }

    /** Vérifie qu'un envoi en échec est signalé sans casser la réponse ni le comptage de l'erreur. */
    public function testMailFailureIsReportedWithoutBreakingTheRequest(): void
    {
        $failure = new RuntimeException('SMTP down');
        Mail::shouldReceive('to')->andThrow($failure);

        $this->get('/test-5xx/a')->assertInternalServerError();

        $this->assertDatabaseCount('stats_error_routes', 1);
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e === $failure);
    }
}
