<?php

namespace App\Console\Commands;

use App\Models\MagicLink;
use App\Models\Secret;
use App\Services\SecretStorageService;
use App\Services\StatsCollectorService;
use App\Support\StatsMetrics;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Purges expired, revoked, or fully-read secrets along with their files and consumed magic links. */
class CleanExpiredSecretsCommand extends Command
{
    protected $signature = 'secrets:clean
                            {--dry-run : Show what would be deleted without actually deleting}';

    protected $description = 'Delete expired secrets, files, and magic links';

    public function handle(SecretStorageService $storage, StatsCollectorService $stats): int
    {
        $dryRun = $this->option('dry-run');

        $secrets = Secret::query()
            ->where(function ($query) {
                $query->where('expire_at', '<', now())
                    ->orWhereNotNull('revoked_at')
                    ->orWhere(function ($q) {
                        $q->whereNotNull('max_views')
                            ->whereColumn('read_count', '>=', 'max_views');
                    });
            })
            ->get();

        if ($secrets->isEmpty()) {
            $this->info('No expired secrets to clean.');
        } else {
            $this->info(($dryRun ? '[DRY RUN] ' : '')."Found {$secrets->count()} secrets to delete.");

            $deletedFiles = 0;
            $deletedSecrets = 0;
            $expiredUnread = 0;

            foreach ($secrets as $secret) {
                $this->line("Processing secret {$secret->id}...");

                if ($secret->isExpired() && $secret->read_count === 0 && ! $secret->isRevoked()) {
                    $expiredUnread++;
                }

                if ($secret->type->isFile() && $secret->file_path) {
                    if ($storage->exists($secret->file_path)) {
                        if (! $dryRun) {
                            $storage->delete($secret->file_path);
                        }
                        $deletedFiles++;
                        $this->line("  - Deleted file {$this->shorten(basename($secret->file_path))}");
                    }
                }

                if (! $dryRun) {
                    $secret->delete();
                }
                $deletedSecrets++;
            }

            if (! $dryRun && $expiredUnread > 0) {
                $stats->increment(StatsMetrics::SECRETS_EXPIRED_UNREAD, $expiredUnread);
            }

            $prefix = $dryRun ? '[DRY RUN] Would delete' : 'Deleted';
            $this->info("{$prefix} {$deletedSecrets} secrets and {$deletedFiles} files.");
        }

        $this->cleanMagicLinks($dryRun);

        return Command::SUCCESS;
    }

    private function shorten(string $value): string
    {
        return Str::substr($value, 0, 8).'…';
    }

    private function cleanMagicLinks(bool $dryRun): void
    {
        $magicLinks = MagicLink::query()
            ->where(function ($query) {
                $query->where('expire_at', '<', now())
                    ->orWhereNotNull('used_at');
            })
            ->get();

        if ($magicLinks->isEmpty()) {
            $this->info('No expired magic links to clean.');

            return;
        }

        $this->info(($dryRun ? '[DRY RUN] ' : '')."Found {$magicLinks->count()} magic links to delete.");

        if (! $dryRun) {
            MagicLink::query()
                ->where(function ($query) {
                    $query->where('expire_at', '<', now())
                        ->orWhereNotNull('used_at');
                })
                ->delete();
        }

        $prefix = $dryRun ? '[DRY RUN] Would delete' : 'Deleted';
        $this->info("{$prefix} {$magicLinks->count()} magic links.");
    }
}
