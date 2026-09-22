<?php

namespace Tests\Unit;

use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\User;
use App\Services\ServerMetricRetention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerMetricRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_prune_respects_configured_retention_hours(): void
    {
        config(['stackpilot.metrics.raw_retention_hours' => 24]);

        $user = User::factory()->create();
        $server = Server::create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'S1',
            'host' => 'example.com',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
        ]);

        ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 1,
            'recorded_at' => now()->subHours(30),
        ]);
        ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 2,
            'recorded_at' => now()->subHour(),
        ]);

        $deleted = app(ServerMetricRetention::class)->pruneExpiredRaw();

        $this->assertSame(1, $deleted);
        $this->assertSame(1, ServerMetric::query()->count());
        $this->assertSame(2.0, (float) ServerMetric::query()->value('cpu_percent'));
    }
}
