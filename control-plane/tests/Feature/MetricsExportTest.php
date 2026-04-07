<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\ServerMetricRollup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MetricsExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_metrics_csv_export_requires_auth_and_returns_csv(): void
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

        ServerMetricRollup::create([
            'server_id' => $server->id,
            'granularity' => 'hour',
            'period_start' => now()->startOfHour()->subHour(),
            'cpu_avg' => 10,
            'cpu_max' => 20,
            'ram_avg' => 30,
            'disk_avg' => 40,
            'samples' => 5,
        ]);

        $this->get(route('exports.server-metrics', $server))
            ->assertRedirect(); // to login

        $this->actingAs($user)
            ->get(route('exports.server-metrics', $server).'?granularity=hour&days=7')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }
}

