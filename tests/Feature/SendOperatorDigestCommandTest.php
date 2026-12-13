<?php

namespace Tests\Feature;

use App\Mail\OperatorDigestMail;
use App\Services\ScheduledTaskFailures;
use App\Support\StatsPages;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendOperatorDigestCommandTest extends TestCase
{
    private const OPERATOR_EMAIL = 'operator@example.com';

    private const TODAY = '2026-12-13';

    private const YESTERDAY = '2026-12-12';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Mail::fake();
        Config::set('app.super_admin_email', self::OPERATOR_EMAIL);
        Config::set('secrets.operator_alerts_enabled', true);
        $this->travelTo(self::TODAY.' 07:00:00');
    }

    /** Vérifie qu'aucun email ne part quand la veille n'a connu ni erreur 5xx ni tâche en échec. */
    public function testSendsNothingWhenThePreviousDayHadNoIncident(): void
    {
        $this->artisan('operator:digest')
            ->expectsOutputToContain('No server error nor failed scheduled task on '.self::YESTERDAY)
            ->assertSuccessful();

        Mail::assertNothingSent();
    }

    /** Vérifie qu'un seul résumé part au super-admin, dans la locale de repli, avec les 5xx de la veille triées par nombre décroissant. */
    public function testSendsASingleDigestWithThePreviousDayServerErrors(): void
    {
        $this->insertErrorRoute(self::YESTERDAY, 503, 'secrets.show', 2);
        $this->insertErrorRoute(self::YESTERDAY, 500, 'secrets.store', 7);

        $this->artisan('operator:digest')
            ->expectsOutputToContain('Sent the digest of '.self::YESTERDAY.' to the operator: 9 server error(s), 0 failed scheduled task(s).')
            ->assertSuccessful();

        Mail::assertSentCount(1);
        Mail::assertSent(OperatorDigestMail::class, fn (OperatorDigestMail $mail): bool => $mail->hasTo(self::OPERATOR_EMAIL)
            && $mail->locale === config('app.fallback_locale')
            && $mail->date === self::YESTERDAY
            && $mail->failedTasks === []
            && $mail->serverErrors === [
                ['route' => 'secrets.store', 'status' => 500, 'count' => 7],
                ['route' => 'secrets.show', 'status' => 503, 'count' => 2],
            ]);
    }

    /** Vérifie que la page de maintenance d'un déploiement (503 avant le routage) ne déclenche pas de résumé, contrairement à une 503 de l'appli. */
    public function testIgnoresTheMaintenancePageOfADeployment(): void
    {
        $this->insertErrorRoute(self::YESTERDAY, 503, StatsPages::UNKNOWN, 2);

        $this->artisan('operator:digest')
            ->expectsOutputToContain('No server error nor failed scheduled task')
            ->assertSuccessful();

        Mail::assertNothingSent();

        $this->insertErrorRoute(self::YESTERDAY, 503, 'secrets.store', 1);

        $this->artisan('operator:digest')->assertSuccessful();

        Mail::assertSent(OperatorDigestMail::class, fn (OperatorDigestMail $mail): bool => $mail->serverErrors === [
            ['route' => 'secrets.store', 'status' => 503, 'count' => 1],
        ]);
    }

    /** Vérifie que les erreurs 4xx et les 5xx d'un autre jour que la veille sont ignorées. */
    public function testIgnoresClientErrorsAndServerErrorsOfAnotherDay(): void
    {
        $this->insertErrorRoute(self::YESTERDAY, 404, 'secrets.show', 30);
        $this->insertErrorRoute(self::TODAY, 500, 'secrets.store', 3);
        $this->insertErrorRoute('2026-12-11', 500, 'secrets.store', 5);

        $this->artisan('operator:digest')
            ->expectsOutputToContain('No server error nor failed scheduled task')
            ->assertSuccessful();

        Mail::assertNothingSent();
    }

    /** Vérifie qu'un échec de tâche planifiée enregistré par le hook onFailure apparaît dans le résumé du lendemain. */
    public function testScheduledTaskFailureRecordedByTheFailureHookIsListedTheNextDay(): void
    {
        $this->travelTo(self::YESTERDAY.' 03:00:00');
        $this->scheduledEvent('secrets:clean-blobs')->finish(app(), 1);
        $this->scheduledEvent('secrets:clean-blobs')->finish(app(), 1);
        $this->scheduledEvent('stats:prune')->finish(app(), 1);
        $this->scheduledEvent('secrets:clean')->finish(app(), 0);

        $this->travelTo(self::TODAY.' 07:00:00');
        $this->artisan('operator:digest')->assertSuccessful();

        Mail::assertSent(OperatorDigestMail::class, fn (OperatorDigestMail $mail): bool => $mail->serverErrors === []
            && $mail->failedTasks === ['secrets:clean-blobs' => 2, 'stats:prune' => 1]);
    }

    /** Vérifie que chaque tâche planifiée enregistre son échec sous son nom de commande, une seule fois par échec. */
    public function testEveryScheduledTaskRecordsItsFailures(): void
    {
        foreach (app(Schedule::class)->events() as $event) {
            $event->finish(app(), 1);
        }

        $this->assertSame(
            [
                'cache:prune-expired' => 1,
                'operator:digest' => 1,
                'secrets:clean' => 1,
                'secrets:clean-blobs' => 1,
                'stats:prune' => 1,
                'storage:check' => 1,
            ],
            collect(app(ScheduledTaskFailures::class)->forDate(self::TODAY))->sortKeys()->all(),
        );
    }

    /** Vérifie qu'un vidage du cache par défaut, comme celui d'un déploiement, ne perd pas les échecs enregistrés. */
    public function testFailuresSurviveAClearOfTheDefaultCacheStore(): void
    {
        $this->scheduledEvent('stats:prune')->finish(app(), 1);

        $this->artisan('cache:clear')->assertSuccessful();

        $this->assertSame(['stats:prune' => 1], app(ScheduledTaskFailures::class)->forDate(self::TODAY));
    }

    /** Vérifie que les échecs sont enregistrés même quand les alertes opérateur sont désactivées. */
    public function testFailuresAreRecordedEvenWhenOperatorAlertsAreDisabled(): void
    {
        Config::set('secrets.operator_alerts_enabled', false);

        $this->scheduledEvent('stats:prune')->finish(app(), 1);

        $this->assertSame(['stats:prune' => 1], app(ScheduledTaskFailures::class)->forDate(self::TODAY));
    }

    /** Vérifie que l'interrupteur OPERATOR_ALERTS_ENABLED coupe le résumé malgré des incidents. */
    public function testSendsNothingWhenOperatorAlertsAreDisabled(): void
    {
        Config::set('secrets.operator_alerts_enabled', false);
        $this->insertErrorRoute(self::YESTERDAY, 500, 'secrets.store', 7);

        $this->artisan('operator:digest')
            ->expectsOutputToContain('Operator alerts are disabled')
            ->assertSuccessful();

        Mail::assertNothingSent();
    }

    /** Vérifie qu'aucun email n'est envoyé, avec un avertissement, quand aucune adresse opérateur n'est configurée. */
    public function testSendsNothingWhenNoOperatorEmailIsConfigured(): void
    {
        Config::set('app.super_admin_email', '');
        $this->insertErrorRoute(self::YESTERDAY, 500, 'secrets.store', 7);

        $this->artisan('operator:digest')
            ->expectsOutputToContain('No operator email configured')
            ->assertSuccessful();

        Mail::assertNothingSent();
    }

    /** Vérifie que l'email annonce la date, les totaux, le détail par route et statut, et les tâches en échec. */
    public function testDigestMailStatesTotalsRoutesAndFailedTasks(): void
    {
        $mail = new OperatorDigestMail(
            self::YESTERDAY,
            [
                ['route' => 'secrets.store', 'status' => 500, 'count' => 7],
                ['route' => 'secrets.show', 'status' => 503, 'count' => 2],
            ],
            ['secrets:clean-blobs' => 2, 'stats:prune' => 1],
        );

        $rendered = $mail->render();

        $this->assertSame(
            '⚠️ '.__('messages.email_operator_digest_subject', ['date' => self::YESTERDAY, 'app' => config('app.name')]),
            (string) $mail->envelope()->subject,
        );
        $this->assertStringContainsString('<strong>9</strong>', $rendered);
        $this->assertStringContainsString('<strong>3</strong>', $rendered);
        $this->assertMatchesRegularExpression('/secrets\.store<\/code><\/td>\s*<td class="number">500<\/td>\s*<td class="number">7</', $rendered);
        $this->assertMatchesRegularExpression('/secrets\.show<\/code><\/td>\s*<td class="number">503<\/td>\s*<td class="number">2</', $rendered);
        $this->assertMatchesRegularExpression('/secrets:clean-blobs<\/code><\/td>\s*<td class="number">2</', $rendered);
        $this->assertStringContainsString('icon-192-amber.png', $rendered);
    }

    /** Vérifie que la version texte reprend les totaux, le détail par route et statut, et les tâches en échec. */
    public function testDigestTextVersionStatesTotalsRoutesAndFailedTasks(): void
    {
        $mail = new OperatorDigestMail(
            self::YESTERDAY,
            [['route' => 'secrets.store', 'status' => 500, 'count' => 7]],
            ['stats:prune' => 1],
        );

        $mail->assertSeeInText(__('messages.email_operator_digest_server_errors_label').': 7');
        $mail->assertSeeInText('- secrets.store (500): 7');
        $mail->assertSeeInText('- stats:prune: 1');
    }

    /** Vérifie que le détail est plafonné aux routes les plus fréquentes, les autres étant seulement comptées. */
    public function testDigestMailListsTheMostFrequentRoutesAndCountsTheOthers(): void
    {
        $errors = [];

        for ($i = 1; $i <= OperatorDigestMail::MAX_LISTED_ROUTES + 2; $i++) {
            $errors[] = ['route' => "route.{$i}", 'status' => 500, 'count' => 100 - $i];
        }

        $rendered = (new OperatorDigestMail(self::YESTERDAY, $errors, []))->render();

        $this->assertStringContainsString('route.10<', $rendered);
        $this->assertStringNotContainsString('route.11<', $rendered);
        $this->assertStringContainsString(e(__('messages.email_operator_digest_more_routes', ['count' => 2])), $rendered);
        $this->assertStringNotContainsString(e(__('messages.email_operator_digest_tasks_heading')), $rendered);
    }

    /** Vérifie que --preview envoie un résumé simulé, sans les incidents réels de la veille, même alertes désactivées. */
    public function testPreviewSendsASampleDigestWithoutTheRealIncidents(): void
    {
        Config::set('secrets.operator_alerts_enabled', false);
        $this->insertErrorRoute(self::YESTERDAY, 500, 'real.route', 7);
        $this->travelTo(self::YESTERDAY.' 03:00:00');
        $this->scheduledEvent('cache:prune-expired')->finish(app(), 1);
        $this->travelTo(self::TODAY.' 07:00:00');

        $this->artisan('operator:digest', ['--preview' => true])
            ->expectsOutputToContain('PREVIEW: sent a sample digest to '.self::OPERATOR_EMAIL)
            ->assertSuccessful();

        Mail::assertSentCount(1);
        Mail::assertSent(OperatorDigestMail::class, fn (OperatorDigestMail $mail): bool => $mail->hasTo(self::OPERATOR_EMAIL)
            && $mail->serverErrors !== []
            && $mail->failedTasks !== []
            && ! in_array('real.route', array_column($mail->serverErrors, 'route'), true)
            && ! array_key_exists('cache:prune-expired', $mail->failedTasks));
    }

    /** Vérifie qu'un aperçu échoue explicitement quand aucune adresse opérateur n'est configurée. */
    public function testPreviewFailsWhenNoOperatorEmailIsConfigured(): void
    {
        Config::set('app.super_admin_email', '');

        $this->artisan('operator:digest', ['--preview' => true])
            ->expectsOutputToContain('No operator email configured')
            ->assertFailed();

        Mail::assertNothingSent();
    }

    /** Vérifie que le résumé est planifié chaque jour à 07:00 sans chevauchement. */
    public function testCommandIsScheduledDailyAtSeven(): void
    {
        $event = $this->scheduledEvent('operator:digest');

        $this->assertSame('0 7 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    private function scheduledEvent(string $command): Event
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => ScheduledTaskFailures::nameOf($event) === $command);

        $this->assertInstanceOf(Event::class, $event);

        return $event;
    }

    private function insertErrorRoute(string $date, int $status, string $route, int $count): void
    {
        DB::table('stats_error_routes')->insert([
            'date' => $date,
            'status' => $status,
            'route' => $route,
            'count' => $count,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
