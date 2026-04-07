<?php

namespace Tests\Feature;

use App\Models\OpenclawToken;
use App\Models\Project;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OpenclawDeployTest extends TestCase
{
    use RefreshDatabase;

    public function test_openclaw_deploy_requires_deploy_ability(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 's1',
            'host' => '127.0.0.1',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => '-----BEGIN OPENSSH PRIVATE KEY-----fake-----END OPENSSH PRIVATE KEY-----',
        ]);

        $project = Project::create([
            'user_id' => $user->id,
            'team_id' => null,
            'server_id' => $server->id,
            'name' => 'p1',
            'deployment_type' => 'git',
            'repo_url' => 'https://example.com/repo.git',
            'branch' => 'main',
            'deploy_path' => '/var/www/app',
            'build_commands' => [],
        ]);

        $raw = 'oc_read_only';
        OpenclawToken::create([
            'name' => 'read',
            'token_hash' => hash('sha256', $raw),
            'abilities' => ['read'],
            'user_id' => $user->id,
            'team_id' => null,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$raw)
            ->postJson('/api/openclaw/projects/'.$project->id.'/deploy', [])
            ->assertStatus(403);
    }
}

