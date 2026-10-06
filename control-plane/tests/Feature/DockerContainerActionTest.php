<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\User;
use App\Services\DockerContainerActionService;
use App\Services\Executor\ExecutorClient;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DockerContainerActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_web_restart_runs_allowlisted_docker_action(): void
    {
        $user = User::factory()->create(['plan' => 'pro']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'name' => 'edge',
            'host' => '192.0.2.55',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKE',
        ]);

        $this->app->instance(ExecutorClient::class, new class extends ExecutorClient {
            public function __construct() {}

            public function exec(array $sshPayload, string $script, int $timeoutSeconds = 60): array
            {
                if (! str_contains($script, 'docker restart')) {
                    return ['ok' => false, 'message' => 'unexpected script', 'output' => ''];
                }

                return ['ok' => true, 'output' => 'web', 'message' => null];
            }
        });

        $this->actingAs($user)
            ->postJson(route('servers.docker.action', $server), [
                'action' => 'restart',
                'container' => 'web',
                'confirmation' => 'web',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('action', 'restart')
            ->assertJsonPath('container', 'web');
    }

    public function test_rejects_mismatched_confirmation(): void
    {
        $user = User::factory()->create(['plan' => 'pro']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'name' => 'edge',
            'host' => '192.0.2.54',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKE',
        ]);

        $this->actingAs($user)
            ->postJson(route('servers.docker.action', $server), [
                'action' => 'stop',
                'container' => 'web',
                'confirmation' => 'wrong',
            ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);
    }

    public function test_rejects_invalid_container_name(): void
    {
        $user = User::factory()->create(['plan' => 'pro']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'name' => 'edge',
            'host' => '192.0.2.56',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKE',
        ]);

        $this->actingAs($user)
            ->postJson(route('servers.docker.action', $server), [
                'action' => 'restart',
                'container' => 'web; rm -rf /',
                'confirmation' => 'web; rm -rf /',
            ])
            ->assertStatus(422);
    }

    public function test_service_rejects_unknown_action(): void
    {
        $user = User::factory()->create(['plan' => 'pro']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'name' => 'edge',
            'host' => '192.0.2.57',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKE',
        ]);

        $result = app(DockerContainerActionService::class)->run($server, 'kill', 'web');
        $this->assertFalse($result['ok']);
    }

    public function test_web_rm_runs_force_remove(): void
    {
        $user = User::factory()->create(['plan' => 'pro']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'name' => 'edge',
            'host' => '192.0.2.59',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKE',
        ]);

        $this->app->instance(ExecutorClient::class, new class extends ExecutorClient {
            public function __construct() {}

            public function exec(array $sshPayload, string $script, int $timeoutSeconds = 60): array
            {
                if (! str_contains($script, 'docker rm -f')) {
                    return ['ok' => false, 'message' => 'unexpected script', 'output' => ''];
                }

                return ['ok' => true, 'output' => 'web', 'message' => null];
            }
        });

        $this->actingAs($user)
            ->postJson(route('servers.docker.action', $server), [
                'action' => 'rm',
                'container' => 'web',
                'confirmation' => 'web',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('action', 'rm');
    }

    public function test_api_docker_action_requires_deploy_ability(): void
    {
        $user = User::factory()->create(['plan' => 'pro']);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'name' => 'edge',
            'host' => '192.0.2.58',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKE',
        ]);

        Sanctum::actingAs($user, ['read']);
        $this->postJson('/api/v1/servers/'.$server->id.'/runtime/docker-action', [
            'action' => 'restart',
            'container' => 'web',
            'confirmation' => 'web',
        ])->assertForbidden();

        $this->app->instance(ExecutorClient::class, new class extends ExecutorClient {
            public function __construct() {}

            public function exec(array $sshPayload, string $script, int $timeoutSeconds = 60): array
            {
                return ['ok' => true, 'output' => 'web', 'message' => null];
            }
        });

        Sanctum::actingAs($user, ['deploy']);
        $this->postJson('/api/v1/servers/'.$server->id.'/runtime/docker-action', [
            'action' => 'stop',
            'container' => 'web',
            'confirmation' => 'web',
        ])->assertOk()->assertJsonPath('action', 'stop');
    }
}
