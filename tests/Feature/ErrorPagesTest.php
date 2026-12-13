<?php

namespace Tests\Feature;

use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\CacheBasedMaintenanceMode;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    /** Vérifie que la page HTML 503 levée avant la résolution de la locale s'affiche avec ses liens vers l'accueil et l'admin de la locale par défaut. */
    public function testMaintenancePageRaisedBeforeLocaleResolutionRendersLocalizedLinks(): void
    {
        $maintenance = new CacheBasedMaintenanceMode(app('cache'), 'array', 'test:down');
        $maintenance->activate([]);
        $this->app->instance(MaintenanceMode::class, $maintenance);

        $response = $this->get('/s/'.str_repeat('b', 32));

        $response->assertServiceUnavailable();
        $response->assertSee('href="http://localhost/fr"', false);
        $response->assertSee('href="http://localhost/fr/admin"', false);
    }

    /** Vérifie qu'une erreur de base de données sur l'API, appelée sans en-tête Accept, répond en JSON et reste signalée. */
    public function testDatabaseErrorOnApiRendersJson(): void
    {
        Exceptions::fake([QueryException::class]);
        Schema::drop('secrets');

        $response = $this->get('/api/secrets/'.str_repeat('b', 32).'/meta');

        $response->assertInternalServerError();
        $response->assertExactJson(['error' => 'server_error']);
        Exceptions::assertReported(QueryException::class);
    }

    /** Vérifie qu'une erreur de base de données sur une requête qui attend du JSON hors API répond en JSON. */
    public function testDatabaseErrorOnJsonRequestRendersJson(): void
    {
        Schema::drop('secrets');

        $response = $this->withSession([
            'admin_email_hash' => 'hash',
            'admin_expires_at' => now()->addMinutes(15)->timestamp,
        ])->getJson('/fr/admin/dashboard/poll');

        $response->assertInternalServerError();
        $response->assertExactJson(['error' => 'server_error']);
    }

    /** Vérifie qu'une erreur de base de données sur une page affiche la page d'erreur HTML minimale. */
    public function testDatabaseErrorOnPageRendersHtml(): void
    {
        Schema::drop('secrets');

        $response = $this->withSession([
            'admin_email_hash' => 'hash',
            'admin_expires_at' => now()->addMinutes(15)->timestamp,
        ])->get('/fr/admin/dashboard');

        $response->assertInternalServerError();
        $this->assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
    }
}
