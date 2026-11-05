<?php

namespace Tests\Feature\Api;

use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\ServerSystemdWatch;
use App\Models\User;
use App\Services\Executor\ExecutorClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MonitoringRuntimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_runtime_requires_authentication(): void
    {
        $this->getJson('/api/v1/servers/1/runtime')->assertUnauthorized();
    }

    public function test_runtime_returns_host_processes_and_watches_without_live_ssh_on_starter(): void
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
            'disk_used_gb' => 1,
            'disk_total_gb' => 10,
            'top_processes' => [
                ['pid' => 1, 'comm' => 'php-fpm', 'cpu' => 2.5, 'mem' => 1.1],
            ],
            'failed_services' => ['nginx.service'],
            'recorded_at' => now(),
        ]);

        ServerSystemdWatch::query()->create([
            'server_id' => $server->id,
            'unit' => 'nginx.service',
            'enabled' => true,
            'is_down' => false,
            'last_state' => 'active',
        ]);

        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/servers/'.$server->id.'/runtime')
            ->assertOk()
            ->assertJsonPath('docker_monitoring', false)
            ->assertJsonPath('live', false)
            ->assertJsonPath('host.top_processes.0.comm', 'php-fpm')
            ->assertJsonPath('host.failed_services.0', 'nginx.service')
            ->assertJsonPath('systemd_watches.0.unit', 'nginx.service')
            ->assertJsonPath('docker.installed', false)
            ->assertJsonPath('pm2.installed', false);
    }

    public function test_docker_logs_download_requires_docker_monitoring_plan(): void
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

        Sanctum::actingAs($user, ['read']);

        $this->get('/api/v1/servers/'.$server->public_id.'/runtime/docker-logs/download?container=web')
            ->assertForbidden()
            ->assertJsonPath('upgrade_required', true);
    }

    public function test_docker_logs_download_returns_text_for_pro(): void
    {
        $user = User::factory()->create(['plan' => 'pro']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Edge',
            'host' => '192.0.2.10',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'dummy-private-key',
        ]);

        App::bind(ExecutorClient::class, function () {
            return new class extends ExecutorClient
            {
                public function __construct() {}

                public function exec(array $sshPayload, string $script, int $timeoutSeconds = 60): array
                {
                    return ['ok' => true, 'output' => "line-one\nline-two\n", 'message' => null];
                }
            };
        });

        Sanctum::actingAs($user, ['read']);

        $response = $this->get('/api/v1/servers/'.$server->public_id.'/runtime/docker-logs/download?container=web&lines=100');
        $response->assertOk();
        $this->assertStringContainsString('text/plain', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('line-one', $response->streamedContent());
    }

    public function test_log_stream_requires_deploy_or_admin_ability(): void
    {
        $user = User::factory()->create(['plan' => 'pro']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Edge',
            'host' => '192.0.2.10',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'dummy-private-key',
        ]);

        Sanctum::actingAs($user, ['read']);

        $this->get('/api/v1/servers/'.$server->public_id.'/runtime/docker-logs/stream?container=web')
            ->assertForbidden();
    }
}
