<?php

namespace Tests\Feature\Api;

use App\Models\Deployment;
use App\Models\InAppNotification;
use App\Models\Project;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MonitoringAnnotationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_annotations_requires_authentication(): void
    {
        $this->getJson('/api/v1/servers/1/annotations')->assertUnauthorized();
    }

    public function test_annotations_returns_deploys_and_alerts_in_range(): void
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

        $project = Project::query()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'name' => 'API',
            'deployment_type' => 'docker',
            'deploy_path' => '/var/www/api',
            'build_commands' => [],
        ]);

        Deployment::query()->create([
            'project_id' => $project->id,
            'server_id' => $server->id,
            'status' => Deployment::STATUS_SUCCESS,
            'deployed_sha' => 'abcdef1234567890',
            'started_at' => now()->subMinutes(20),
            'completed_at' => now()->subMinutes(18),
        ]);

        InAppNotification::notify(
            $user->id,
            'critical',
            'CPU spiked',
            '95%',
            '/servers/'.$server->id,
        );

        // Outside the window / wrong server — should not appear for 1h if we use old alert... 
        // link to other server
        InAppNotification::notify($user->id, 'alert', 'Other host', null, '/servers/999');

        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/servers/'.$server->id.'/annotations?range=1h')
            ->assertOk()
            ->assertJsonPath('range', '1h')
            ->assertJsonCount(2, 'annotations')
            ->assertJsonFragment(['kind' => 'deploy', 'label' => 'Deploy'])
            ->assertJsonFragment(['kind' => 'alert', 'detail' => 'CPU spiked']);
    }

    public function test_docker_logs_forbidden_without_plan_feature(): void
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

        $this->getJson('/api/v1/servers/'.$server->id.'/runtime/docker-logs?container=web')
            ->assertForbidden()
            ->assertJsonPath('upgrade_required', true);
    }

    public function test_acknowledge_alert_marks_read(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $n = InAppNotification::notify($user->id, 'alert', 'CPU high', null, '/servers/1');

        Sanctum::actingAs($user, ['read']);

        $this->postJson('/api/v1/monitoring/alerts/'.$n->id.'/ack')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertNotNull($n->fresh()->read_at);
    }

    public function test_annotations_match_full_url_links(): void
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

        InAppNotification::notify(
            $user->id,
            'alert',
            'Disk full on Edge',
            null,
            'https://sshship.cloud/servers/'.$server->id,
        );

        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/servers/'.$server->id.'/annotations?range=1h')
            ->assertOk()
            ->assertJsonCount(1, 'annotations')
            ->assertJsonPath('annotations.0.kind', 'alert');
    }
}
