<?php

namespace Tests\Feature\Api;

use App\Models\ObservatoryDashboard;
use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ObservatoryDashboardsAndFilesystemsTest extends TestCase
{
    use RefreshDatabase;

    public function test_filesystems_returns_mounts_from_latest_metric(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Edge',
            'host' => '192.0.2.10',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'dummy-private-key',
        ]);

        ServerMetric::query()->create([
            'server_id' => $server->id,
            'cpu_percent' => 10,
            'ram_used_mb' => 100,
            'ram_total_mb' => 1000,
            'disk_used_gb' => 20,
            'disk_total_gb' => 100,
            'filesystems' => [
                [
                    'fs' => '/dev/sda1',
                    'mount' => '/',
                    'size_gb' => 100,
                    'used_gb' => 40,
                    'avail_gb' => 60,
                    'use_percent' => 40,
                ],
                [
                    'fs' => '/dev/sdb1',
                    'mount' => '/var',
                    'size_gb' => 200,
                    'used_gb' => 180,
                    'avail_gb' => 20,
                    'use_percent' => 90,
                ],
                [
                    'fs' => '/dev/sda16',
                    'mount' => '/boot',
                    'size_gb' => 1,
                    'used_gb' => 0.2,
                    'avail_gb' => 0.8,
                    'use_percent' => 15,
                ],
                [
                    'fs' => 'overlay',
                    'mount' => '/var/lib/docker/rootfs/overlayfs/abc123',
                    'size_gb' => 100,
                    'used_gb' => 40,
                    'avail_gb' => 60,
                    'use_percent' => 40,
                ],
            ],
            'recorded_at' => now(),
        ]);

        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/servers/'.$server->id.'/filesystems')
            ->assertOk()
            ->assertJsonCount(2, 'filesystems')
            ->assertJsonPath('filesystems.0.mount', '/')
            ->assertJsonPath('filesystems.1.use_percent', 90);
    }

    public function test_dashboards_presets_and_crud(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/observatory/dashboards')
            ->assertOk()
            ->assertJsonCount(3, 'presets')
            ->assertJsonCount(0, 'dashboards');

        $this->postJson('/api/v1/observatory/dashboards', [
            'name' => 'Edge 24h',
            'kind' => 'server',
            'config' => ['server_id' => 5, 'range' => '24h'],
            'pinned' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('name', 'Edge 24h')
            ->assertJsonPath('config.server_id', 5)
            ->assertJsonPath('builtin', false);

        $this->assertDatabaseHas('observatory_dashboards', [
            'user_id' => $user->id,
            'name' => 'Edge 24h',
        ]);

        $id = ObservatoryDashboard::query()->where('user_id', $user->id)->value('id');

        $this->deleteJson('/api/v1/observatory/dashboards/'.$id)
            ->assertOk();

        $this->assertDatabaseMissing('observatory_dashboards', ['id' => $id]);
    }
}
