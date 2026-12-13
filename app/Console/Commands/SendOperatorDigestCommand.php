<?php

namespace App\Console\Commands;

use App\Mail\OperatorDigestMail;
use App\Services\ScheduledTaskFailures;
use App\Support\StatsPages;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Mails the operator, once a day, the incidents of the previous day: HTTP 5xx errors per route
 * (from stats_error_routes) and the scheduled tasks that failed (from ScheduledTaskFailures).
 *
 * A quiet day sends nothing, and the secrets.operator_alerts_enabled switch silences the digest
 * altogether. The --preview option mails a sample digest built on simulated incidents, without
 * reading the statistics or the recorded failures.
 */
class SendOperatorDigestCommand extends Command
{
    /** @var list<array{route: string, status: int, count: int}> */
    private const array PREVIEW_SERVER_ERRORS = [
        ['route' => 'secrets.store', 'status' => 500, 'count' => 12],
        ['route' => 'secrets.show', 'status' => 503, 'count' => 4],
        ['route' => 'admin.dashboard', 'status' => 500, 'count' => 1],
    ];

    /** @var array<string, int> */
    private const array PREVIEW_FAILED_TASKS = [
        'secrets:clean-blobs' => 2,
        'stats:prune' => 1,
    ];

    protected $signature = 'operator:digest
        {--preview : Send a sample digest to the operator, with simulated incidents, without reading the statistics or the recorded failures}';

    protected $description = 'Email the operator the previous day\'s HTTP 5xx errors and failed scheduled tasks, only when there are some (--preview sends a sample digest instead)';

    public function handle(ScheduledTaskFailures $failures): int
    {
        if ($this->option('preview') === true) {
            return $this->sendPreview();
        }

        if (! Config::boolean('secrets.operator_alerts_enabled')) {
            $this->comment('Operator alerts are disabled (OPERATOR_ALERTS_ENABLED=false): no digest sent.');

            return Command::SUCCESS;
        }

        $date = now()->subDay()->toDateString();
        $serverErrors = $this->serverErrors($date);
        $failedTasks = $failures->forDate($date);

        if ($serverErrors === [] && $failedTasks === []) {
            $this->info("No server error nor failed scheduled task on {$date}: no digest sent.");

            return Command::SUCCESS;
        }

        $recipient = trim(config_string('app.super_admin_email'));

        if ($recipient === '') {
            $this->warn("No operator email configured (app.super_admin_email): digest of {$date} not sent.");

            return Command::SUCCESS;
        }

        $this->send($recipient, new OperatorDigestMail($date, $serverErrors, $failedTasks));

        $this->warn(sprintf(
            'Sent the digest of %s to the operator: %d server error(s), %d failed scheduled task(s).',
            $date,
            array_sum(array_column($serverErrors, 'count')),
            count($failedTasks),
        ));

        return Command::SUCCESS;
    }

    /** Sends a sample digest so the operator can review it, whatever happened the previous day. */
    private function sendPreview(): int
    {
        $recipient = trim(config_string('app.super_admin_email'));

        if ($recipient === '') {
            $this->error('No operator email configured (app.super_admin_email): preview digest not sent.');

            return Command::FAILURE;
        }

        $date = now()->subDay()->toDateString();

        $this->send($recipient, new OperatorDigestMail($date, self::PREVIEW_SERVER_ERRORS, self::PREVIEW_FAILED_TASKS));

        $this->warn("PREVIEW: sent a sample digest to {$recipient}.");
        $this->comment('Simulated incidents: the statistics and the recorded failures were not read.');

        return Command::SUCCESS;
    }

    private function send(string $recipient, OperatorDigestMail $mail): void
    {
        Mail::to($recipient)
            ->locale(config_string('app.fallback_locale', 'en'))
            ->send($mail);
    }

    /**
     * HTTP 5xx errors of the day per route and status, most frequent first.
     *
     * @return list<array{route: string, status: int, count: int}>
     */
    private function serverErrors(string $date): array
    {
        $rows = DB::table('stats_error_routes')
            ->select('route', 'status', 'count')
            ->where('date', $date)
            ->where('status', '>=', 500)
            // A 503 raised before routing is the maintenance page shown during a deployment
            ->whereNot(fn (Builder $query) => $query->where('status', 503)->where('route', StatsPages::UNKNOWN))
            ->orderByDesc('count')
            ->orderBy('route')
            ->orderBy('status')
            ->get()
            ->map(fn (object $row): array => [
                'route' => (string) $row->route,
                'status' => (int) $row->status,
                'count' => (int) $row->count,
            ])
            ->all();

        return array_values($rows);
    }
}
