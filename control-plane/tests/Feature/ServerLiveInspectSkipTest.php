<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use App\Services\Executor\ExecutorClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerLiveInspectSkipTest extends TestCase
{
    use RefreshDatabase;

    public function test_docker_listing_skips_ssh_when_server_is_likely_unreachable(): void
    {
        $user = User::factory()->create(['plan' => 'pro']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'prod',
            'host' => '192.0.2.50',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
            'metrics_fail_streak' => 5,
        ]);

        $this->mock(ExecutorClient::class, function ($mock) {
            $mock->shouldNotReceive('exec');
        });

        $this->actingAs($user)
            ->getJson(route('servers.docker.containers', $server))
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'skipped' => true]);
    }
}
