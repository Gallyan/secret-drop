<?php

namespace App\Services;

use Illuminate\Console\Application;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Daily tally of the scheduled tasks that ended with a non-zero exit code, read back by the operator digest.
 *
 * Failures are counted per day and per command in one cache entry, kept a few days so the digest of the
 * next morning still finds the previous day even if it runs late. Recording does not depend on the
 * operator alerts switch: only the sending of the digest does.
 */
class ScheduledTaskFailures
{
    /**
     * The deployment runs `optimize:clear`, which empties the default cache store: failures are
     * kept in the database store so a deployment day still reaches the next morning's digest.
     */
    public const string STORE = 'database';

    public const string CACHE_KEY_PREFIX = 'scheduled-task-failures:';

    public const int TTL_SECONDS = 3 * 86400;

    private const LOCK_SECONDS = 10;

    private const LOCK_WAIT_SECONDS = 3;

    /** Records one failure of the scheduled task for today. */
    public function record(Event $event): void
    {
        $key = $this->cacheKey(now()->toDateString());
        $task = self::nameOf($event);

        $store = Cache::store(self::STORE)->getStore();

        if (! $store instanceof LockProvider) {
            $this->increment($key, $task);

            return;
        }

        try {
            $store->lock("{$key}:lock", self::LOCK_SECONDS)->block(
                self::LOCK_WAIT_SECONDS,
                fn () => $this->increment($key, $task),
            );
        } catch (LockTimeoutException) {
            // A count racing another one beats a failure that is never reported
            $this->increment($key, $task);
        }
    }

    /**
     * Failed tasks of the given day (Y-m-d) with their failure count, most frequent first.
     *
     * @return array<string, int>
     */
    public function forDate(string $date): array
    {
        $failures = $this->read($this->cacheKey($date));

        arsort($failures);

        return $failures;
    }

    /** Artisan command of the task ("secrets:clean"), or its summary for a task that is not an Artisan command. */
    public static function nameOf(Event $event): string
    {
        $artisanPrefix = Application::formatCommandString('');
        $command = $event->command ?? '';

        if (str_starts_with($command, $artisanPrefix)) {
            return trim(substr($command, strlen($artisanPrefix)));
        }

        return $event->getSummaryForDisplay();
    }

    private function increment(string $key, string $task): void
    {
        $failures = $this->read($key);
        $failures[$task] = ($failures[$task] ?? 0) + 1;

        Cache::store(self::STORE)->put($key, $failures, self::TTL_SECONDS);
    }

    /** @return array<string, int> */
    private function read(string $key): array
    {
        $stored = Cache::store(self::STORE)->get($key);

        if (! is_array($stored)) {
            return [];
        }

        $failures = [];

        foreach ($stored as $task => $count) {
            if (is_int($count)) {
                $failures[(string) $task] = $count;
            }
        }

        return $failures;
    }

    private function cacheKey(string $date): string
    {
        return self::CACHE_KEY_PREFIX.$date;
    }
}
