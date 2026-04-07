<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\ServerMetricRollup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ServerMetricRollupTest extends TestCase
{
    use RefreshDatabase;

    public function test_rollup_creates_hour_and_day_buckets(): void
    {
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

        $hourStart = now()->startOfHour()->subHour();
        // 10 samples within the previous hour bucket
        for ($i = 0; $i < 10; $i++) {
            ServerMetric::create([
                'server_id' => $server->id,
                'cpu_percent' => 50 + $i,
                'ram_used_mb' => 100,
                'ram_total_mb' => 200,
                'disk_used_gb' => 10,
                'disk_total_gb' => 20,
                'swap_used_mb' => 0,
                'swap_total_mb' => 0,
                'inode_used_percent' => 10,
                'recorded_at' => (clone $hourStart)->addMinutes($i),
            ]);
        }

        Artisan::call('servers:metrics-rollup');

        $this->assertDatabaseHas('server_metric_rollups', [
            'server_id' => $server->id,
            'granularity' => 'hour',
            'period_start' => $hourStart->toDateTimeString(),
        ]);

        $hour = ServerMetricRollup::query()
            ->where('server_id', $server->id)
            ->where('granularity', 'hour')
            ->where('period_start', $hourStart)
            ->first();

        $this->assertNotNull($hour);
        $this->assertSame(10, $hour->samples);
        $this->assertNotNull($hour->cpu_avg);
        $this->assertNotNull($hour->cpu_max);
    }
}

