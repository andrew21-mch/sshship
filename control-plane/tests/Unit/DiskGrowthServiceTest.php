<?php

namespace Tests\Unit;

use App\Models\Server;
use App\Models\ServerFilesystemDaily;
use App\Models\User;
use App\Services\DiskGrowthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiskGrowthServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_skips_tmpfs_and_tiny_mounts(): void
    {
        $svc = app(DiskGrowthService::class);

        $this->assertFalse($svc->isTrackableMount([
            'mount' => '/run',
            'fs' => 'tmpfs',
            'size_gb' => 2,
            'used_gb' => 0.1,
        ]));
        $this->assertFalse($svc->isTrackableMount([
            'mount' => '/tiny',
            'fs' => '/dev/sda1',
            'size_gb' => 0.2,
            'used_gb' => 0.1,
        ]));
        $this->assertTrue($svc->isTrackableMount([
            'mount' => '/',
            'fs' => '/dev/sda1',
            'size_gb' => 40,
            'used_gb' => 20,
        ]));
        $this->assertFalse($svc->isTrackableMount([
            'mount' => '/boot',
            'fs' => '/dev/sda16',
            'size_gb' => 1,
            'used_gb' => 0.2,
        ]));
        $this->assertFalse($svc->isTrackableMount([
            'mount' => '/boot/efi',
            'fs' => 'vfat',
            'size_gb' => 1,
            'used_gb' => 0.1,
        ]));
        $this->assertFalse($svc->isTrackableMount([
            'mount' => '/var/lib/docker/rootfs/overlayfs/abc123',
            'fs' => 'overlay',
            'size_gb' => 100,
            'used_gb' => 40,
        ]));
    }

    public function test_records_and_forecasts_growing_mount(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'name' => 'db',
            'host' => '192.0.2.20',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKE',
        ]);

        $svc = app(DiskGrowthService::class);

        for ($i = 0; $i < 7; $i++) {
            $day = now()->subDays(6 - $i)->startOfDay();
            $svc->recordDailySnapshots($server, [[
                'mount' => '/var',
                'fs' => '/dev/sdb1',
                'size_gb' => 100,
                'used_gb' => 50 + ($i * 2), // +2 GB/day
                'avail_gb' => 50 - ($i * 2),
                'use_percent' => 50 + ($i * 2),
            ]], $day);
        }

        $this->assertSame(7, ServerFilesystemDaily::query()->where('server_id', $server->id)->count());

        $analysis = $svc->analyze($server);
        $this->assertNotEmpty($analysis);
        $var = collect($analysis)->firstWhere('mount', '/var');
        $this->assertNotNull($var);
        $this->assertSame('growing', $var['trend']);
        $this->assertEqualsWithDelta(2.0, (float) $var['growth_gb_per_day'], 0.15);
        $this->assertNotNull($var['days_until_full']);
        // ~38 GB free / 2 GB/day ≈ 19 days
        $this->assertGreaterThan(10, (float) $var['days_until_full']);
        $this->assertLessThan(30, (float) $var['days_until_full']);
    }

    public function test_capacity_resize_resets_series(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'name' => 'web',
            'host' => '192.0.2.21',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKE',
        ]);

        $svc = app(DiskGrowthService::class);

        // Old small disk growing, then resized to 200G
        for ($i = 0; $i < 4; $i++) {
            $svc->recordDailySnapshots($server, [[
                'mount' => '/',
                'fs' => '/dev/sda1',
                'size_gb' => 50,
                'used_gb' => 40 + $i,
                'avail_gb' => 10 - $i,
                'use_percent' => 80 + $i,
            ]], now()->subDays(10 - $i)->startOfDay());
        }
        for ($i = 0; $i < 5; $i++) {
            $svc->recordDailySnapshots($server, [[
                'mount' => '/',
                'fs' => '/dev/sda1',
                'size_gb' => 200,
                'used_gb' => 60 + ($i * 0.5),
                'avail_gb' => 140 - ($i * 0.5),
                'use_percent' => 30,
            ]], now()->subDays(4 - $i)->startOfDay());
        }

        $root = collect($svc->analyze($server))->firstWhere('mount', '/');
        $this->assertNotNull($root);
        // Should fit post-resize slope (~0.5 GB/day), not the old steep fill
        $this->assertSame('growing', $root['trend']);
        $this->assertLessThan(2.0, (float) $root['growth_gb_per_day']);
    }

    public function test_stable_mount_has_no_eta(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'name' => 'stable',
            'host' => '192.0.2.22',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKE',
        ]);
        $svc = app(DiskGrowthService::class);

        for ($i = 0; $i < 5; $i++) {
            $svc->recordDailySnapshots($server, [[
                'mount' => '/',
                'fs' => '/dev/sda1',
                'size_gb' => 80,
                'used_gb' => 40.0,
                'avail_gb' => 40.0,
                'use_percent' => 50,
            ]], now()->subDays(4 - $i)->startOfDay());
        }

        $root = collect($svc->analyze($server))->firstWhere('mount', '/');
        $this->assertSame('stable', $root['trend']);
        $this->assertNull($root['days_until_full']);
    }
}
