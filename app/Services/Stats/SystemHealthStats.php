<?php

namespace App\Services\Stats;

use App\Services\SecretStorageService;
use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Live state of the secrets table and of the secrets disk.
 */
class SystemHealthStats
{
    /**
     * @return array{active_secrets: int, total_files: int, pending_cleanup: int}
     * Active secrets, file count on disk, and secrets awaiting cleanup.
     */
    public function getSystemHealth(): array
    {
        $now = now();

        $result = DB::table('secrets')
            ->selectRaw('
                SUM(CASE WHEN revoked_at IS NULL
                    AND (expire_at IS NULL OR expire_at > ?)
                    AND (max_views IS NULL OR read_count < max_views)
                    THEN 1 ELSE 0 END) as active_secrets,
                SUM(CASE WHEN (revoked_at IS NOT NULL
                    OR (expire_at IS NOT NULL AND expire_at <= ?)
                    OR (max_views IS NOT NULL AND read_count >= max_views))
                    AND (ciphertext IS NOT NULL OR file_path IS NOT NULL)
                    THEN 1 ELSE 0 END) as pending_cleanup
            ', [$now, $now])
            ->first();

        $path = Storage::disk('secrets')->path('');
        $totalFiles = is_dir($path)
            ? count(Storage::disk('secrets')->allFiles())
            : 0;

        return [
            'active_secrets' => (int) ($result->active_secrets ?? 0),
            'total_files' => $totalFiles,
            'pending_cleanup' => (int) ($result->pending_cleanup ?? 0),
        ];
    }

    public function getCurrentDiskUsage(): int
    {
        return Cache::remember(SecretStorageService::DISK_USAGE_CACHE_KEY, 3600, function () {
            $path = Storage::disk('secrets')->path('');

            if (! is_dir($path)) {
                return 0;
            }

            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            );

            $total = 0;

            foreach ($files as $file) {
                if ($file instanceof SplFileInfo && $file->isFile()) {
                    $total += $file->getSize();
                }
            }

            return $total;
        });
    }
}
