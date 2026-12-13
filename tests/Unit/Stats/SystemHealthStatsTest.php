<?php

namespace Tests\Unit\Stats;

use App\Models\Secret;
use App\Services\Stats\SystemHealthStats;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SystemHealthStatsTest extends TestCase
{
    private const TODAY = '2026-09-15';

    private SystemHealthStats $systemHealth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->systemHealth = new SystemHealthStats();
    }

    /** Vérifie le décompte des secrets actifs, des fichiers sur disque et des contenus en attente de purge. */
    public function testGetSystemHealthCountsActiveFilesAndPendingCleanup(): void
    {
        $this->travelTo(self::TODAY.' 12:00:00');
        Storage::fake('secrets');
        Secret::factory()->create();
        Secret::factory()->withoutExpiry()->create();
        Secret::factory()->withStoredBlob()->create();
        Secret::factory()->expired()->create();
        Secret::factory()->expiresIn(0)->create();
        Secret::factory()->withMaxViews(2)->read(2)->create();
        Secret::factory()->revoked()->create();
        Secret::factory()->consumed()->create();

        $health = $this->systemHealth->getSystemHealth();

        $this->assertSame(['active_secrets' => 3, 'total_files' => 1, 'pending_cleanup' => 3], $health);
    }

    /** Vérifie que l'usage disque additionne les fichiers de tous les sous-répertoires et reste en cache une heure. */
    public function testGetCurrentDiskUsageSumsFileSizesAndCachesTheResult(): void
    {
        Storage::fake('secrets');
        Storage::disk('secrets')->put('ab/blob', str_repeat('x', 5000));
        Storage::disk('secrets')->put('ab/cd/blob', str_repeat('x', 300));
        Storage::disk('secrets')->put('root-blob', str_repeat('x', 20));

        $measured = $this->systemHealth->getCurrentDiskUsage();
        Storage::disk('secrets')->put('ef/blob', str_repeat('x', 50000));

        $this->assertSame(5320, $measured);
        $this->assertSame(5320, $this->systemHealth->getCurrentDiskUsage());
        $this->assertSame(5320, Cache::get('disk_usage_secrets'));
    }

    /** Vérifie que l'usage disque vaut 0 quand le répertoire du disque n'existe pas. */
    public function testGetCurrentDiskUsageIsZeroWithoutDirectory(): void
    {
        Storage::fake('secrets');
        File::deleteDirectory(Storage::disk('secrets')->path(''));

        $this->assertSame(0, $this->systemHealth->getCurrentDiskUsage());
    }
}
