<?php

namespace Tests\Feature;

use App\Jobs\ExecuteDeploymentJob;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\Server;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\DeploymentService;
use App\Services\Executor\ExecutorClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeploymentConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private function setupProject(): array
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $dev = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::query()->create(['owner_id' => $owner->id, 'name' => 'T', 'slug' => 't-'.Str::random(5), 'plan' => 'pro', 'plan_expires_at' => now()->addMonth()]);
        foreach ([[$owner, TeamMember::ROLE_OWNER], [$dev, TeamMember::ROLE_DEVELOPER]] as [$u, $role]) {
            TeamMember::query()->create(['team_id' => $team->id, 'user_id' => $u->id, 'role' => $role, 'accepted_at' => now()]);
        }
        $server = Server::query()->create([
            'user_id' => $owner->id, 'team_id' => $team->id, 'name' => 'web', 'host' => '203.0.113.5',
            'port' => 22, 'ssh_user' => 'deploy', 'ssh_private_key' => 'k',
        ]);
        $project = Project::query()->create([
            'user_id' => $owner->id, 'team_id' => $team->id, 'server_id' => $server->id, 'name' => 'app',
            'deployment_type' => Project::TYPE_GIT, 'repo_url' => 'git@github.com:a/b.git', 'branch' => 'main',
            'deploy_path' => '/var/www/app', 'build_commands' => [],
        ]);

        return [$owner, $dev, $project];
    }

    public function test_team_developer_can_queue_deploy(): void
    {
        Queue::fake();
        [, $dev, $project] = $this->setupProject();

        $deployment = app(DeploymentService::class)->queueDeploy($dev, $project);

        $this->assertSame(Deployment::STATUS_QUEUED, $deployment->status);
        Queue::assertPushed(ExecuteDeploymentJob::class);
    }

    public function test_outsider_cannot_deploy(): void
    {
        Queue::fake();
        [, , $project] = $this->setupProject();
        $outsider = User::factory()->create(['email_verified_at' => now()]);

        $this->expectException(\RuntimeException::class);
        app(DeploymentService::class)->queueDeploy($outsider, $project);
    }

    public function test_redelivered_job_does_not_deploy_twice(): void
    {
        Queue::fake();
        [$owner, , $project] = $this->setupProject();
        $deployment = app(DeploymentService::class)->queueDeploy($owner, $project);

        // Simulate a worker already running it (claimed).
        $deployment->update(['status' => Deployment::STATUS_RUNNING, 'started_at' => now()]);

        $this->mock(ExecutorClient::class, fn ($m) => $m->shouldNotReceive('deploy'));
        app()->call([new ExecuteDeploymentJob($deployment->id), 'handle']);

        $this->assertSame(Deployment::STATUS_RUNNING, $deployment->fresh()->status);
    }

    public function test_stale_running_deployments_are_failed(): void
    {
        Queue::fake();
        [$owner, , $project] = $this->setupProject();
        $deployment = app(DeploymentService::class)->queueDeploy($owner, $project);
        $deployment->update(['status' => Deployment::STATUS_RUNNING, 'started_at' => now()->subHours(3)]);

        $this->artisan('deployments:fail-stale')->assertSuccessful();

        $this->assertSame(Deployment::STATUS_FAILED, $deployment->fresh()->status);
    }

    public function test_running_deployment_serves_live_incremental_log(): void
    {
        Queue::fake();
        config(['executor.url' => 'http://executor.test', 'executor.shared_secret' => 's']);
        [$owner, , $project] = $this->setupProject();
        $deployment = app(DeploymentService::class)->queueDeploy($owner, $project);
        $deployment->update(['status' => Deployment::STATUS_RUNNING, 'started_at' => now()]);

        \Illuminate\Support\Facades\Http::fake([
            'executor.test/logs/*' => function ($request) {
                $full = "step 1\nstep 2\n";
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
                $off = (int) ($q['offset'] ?? 0);

                return \Illuminate\Support\Facades\Http::response(substr($full, $off), 200, [
                    'X-Log-Length' => (string) strlen($full),
                    'X-Job-Status' => 'running',
                ]);
            },
        ]);

        $url = "/projects/{$project->id}/deployments/{$deployment->id}/status";
        $this->actingAs($owner)->getJson($url)
            ->assertOk()
            ->assertJson(['log' => "step 1\nstep 2\n", 'log_length' => 14]);

        $this->actingAs($owner)->getJson($url.'?offset=7')
            ->assertOk()
            ->assertJson(['log' => null, 'log_chunk' => "step 2\n", 'log_length' => 14]);
    }
}
