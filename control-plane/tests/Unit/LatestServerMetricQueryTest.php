<?php

namespace Tests\Unit;

use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\User;
use App\Support\LatestServerMetricQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LatestServerMetricQueryTest extends TestCase
{
    use RefreshDatabase;

    private function makeServer(User $user, string $name = 'S1'): Server
    {
        return Server::create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => $name,
            'host' => 'example.com',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
        ]);
    }

    public function test_first_for_server_returns_newest_by_recorded_at_then_id(): void
    {
        $user = User::factory()->create();
        $server = $this->makeServer($user);

        ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 10,
            'recorded_at' => now()->subMinutes(2),
        ]);
        ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 50,
            'recorded_at' => now()->subMinute(),
        ]);
        $newest = ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 90,
            'recorded_at' => now(),
        ]);

        $latest = LatestServerMetricQuery::firstForServer($server->id);

        $this->assertNotNull($latest);
        $this->assertSame($newest->id, $latest->id);
    }

    public function test_server_latest_metric_relation_does_not_use_latest_of_many_join(): void
    {
        $user = User::factory()->create();
        $server = $this->makeServer($user);
        ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 42,
            'recorded_at' => now(),
        ]);

        DB::enableQueryLog();
        $metric = $server->fresh()->latestMetric;
        $sql = collect(DB::getQueryLog())->pluck('query')->implode(' ');

        $this->assertNotNull($metric);
        $this->assertSame(42.0, (float) $metric->cpu_percent);
        $this->assertStringNotContainsString('latestofmany', strtolower($sql));
        $this->assertStringNotContainsString('join (', strtolower($sql));
    }

    public function test_eager_load_latest_metric_uses_bounded_queries(): void
    {
        $user = User::factory()->create();
        $a = $this->makeServer($user, 'A');
        $b = $this->makeServer($user, 'B');

        foreach ([$a, $b] as $server) {
            for ($i = 0; $i < 5; $i++) {
                ServerMetric::create([
                    'server_id' => $server->id,
                    'cpu_percent' => $i,
                    'recorded_at' => now()->subMinutes(5 - $i),
                ]);
            }
        }

        DB::enableQueryLog();
        $servers = Server::query()->with('latestMetric')->whereIn('id', [$a->id, $b->id])->get();
        $queries = DB::getQueryLog();

        $this->assertCount(2, $servers);
        $this->assertNotNull($servers[0]->latestMetric);
        $this->assertNotNull($servers[1]->latestMetric);
        // One servers query + one latest-metrics query (not N+1, not full table scan per server).
        $this->assertLessThanOrEqual(3, count($queries));
    }
}
