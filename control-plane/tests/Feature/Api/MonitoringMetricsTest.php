<?php

namespace Tests\Feature\Api;

use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MonitoringMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_requires_authentication(): void
    {
        $this->getJson('/api/v1/monitoring/overview')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_server_metrics_returns_raw_points_for_one_hour(): void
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
            'cpu_percent' => 12.5,
            'ram_used_mb' => 512,
            'ram_total_mb' => 1024,
            'disk_used_gb' => 10,
            'disk_total_gb' => 100,
            'recorded_at' => now()->subMinutes(5),
        ]);

        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/servers/'.$server->id.'/metrics?range=1h')
            ->assertOk()
            ->assertJsonPath('range', '1h')
            ->assertJsonPath('resolution', 'raw')
            ->assertJsonCount(1, 'points')
            ->assertJsonPath('points.0.cpu', 12.5);
    }

    public function test_overview_includes_latest_and_sparkline_when_metrics_exist(): void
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
            'cpu_percent' => 40,
            'ram_used_mb' => 800,
            'ram_total_mb' => 1000,
            'disk_used_gb' => 20,
            'disk_total_gb' => 100,
            'recorded_at' => now()->subMinute(),
        ]);

        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/monitoring/overview')
            ->assertOk()
            ->assertJsonPath('servers.0.name', 'Edge')
            ->assertJsonPath('servers.0.latest.cpu', 40)
            ->assertJsonCount(1, 'servers.0.sparkline');
    }

    public function test_overview_includes_groups_and_server_group(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $group = \App\Models\ServerGroup::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Production',
        ]);
        Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'server_group_id' => $group->id,
            'name' => 'Edge',
            'host' => '192.0.2.10',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'dummy-private-key',
        ]);

        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/monitoring/overview')
            ->assertOk()
            ->assertJsonPath('groups.0.name', 'Production')
            ->assertJsonPath('servers.0.group.name', 'Production');
    }
}
