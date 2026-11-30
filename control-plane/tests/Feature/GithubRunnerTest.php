<?php

namespace Tests\Feature;

use App\Jobs\ProvisionGithubRunnerJob;
use App\Jobs\RemoveGithubRunnerJob;
use App\Models\GithubRunner;
use App\Models\Server;
use App\Models\User;
use App\Services\ServerService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GithubRunnerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Runners are hidden from the product by default; these tests cover the feature itself.
        config(['stackpilot.hidden_features' => []]);
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_free_plan_cannot_access_runners(): void
    {
        $user = User::factory()->create(['plan' => 'free']);

        $this->actingAs($user)
            ->get(route('runners.index'))
            ->assertRedirect();
    }

    public function test_pro_user_can_create_runner_and_dispatch_provision_job(): void
    {
        Queue::fake();

        $user = User::factory()->create(['plan' => 'pro']);
        $server = $this->makeServer($user);

        $response = $this->actingAs($user)->post(route('runners.store'), [
            'name' => 'CI box',
            'server_id' => $server->id,
            'scope' => 'repo',
            'github_url' => 'https://github.com/acme/app',
            'runner_name' => 'sshship-ci-1',
            'labels' => 'ci,backup',
            'install_path' => '/opt/actions-runner',
            'github_pat' => 'ghp_test_token_secret',
        ]);

        $runner = GithubRunner::query()->first();
        $this->assertNotNull($runner);
        $response->assertRedirect(route('runners.show', $runner));

        $this->assertSame('pending', $runner->status);
        $this->assertSame('repo', $runner->scope);
        $this->assertSame('https://github.com/acme/app', $runner->github_url);
        $this->assertSame('acme', $runner->owner);
        $this->assertSame('app', $runner->repo);
        $this->assertSame('ghp_test_token_secret', $runner->github_pat);
        $this->assertContains('self-hosted', $runner->labelList());
        $this->assertContains('sshship', $runner->labelList());
        $this->assertContains('ci', $runner->labelList());

        Queue::assertPushed(ProvisionGithubRunnerJob::class, fn (ProvisionGithubRunnerJob $job) => $job->githubRunnerId === $runner->id);
    }

    public function test_provision_job_registers_via_github_api_and_executes_install(): void
    {
        Http::fake([
            'https://api.github.com/repos/acme/app/actions/runners/registration-token' => Http::response([
                'token' => 'REG_TOKEN_SECRET',
                'expires_at' => now()->addHour()->toIso8601String(),
            ], 201),
            'https://api.github.com/repos/acme/app/actions/runners*' => Http::response([
                'runners' => [
                    ['id' => 4242, 'name' => 'sshship-ci-1'],
                ],
            ], 200),
        ]);

        $user = User::factory()->create(['plan' => 'pro']);
        $server = $this->makeServer($user);
        $runner = GithubRunner::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'server_id' => $server->id,
            'name' => 'CI',
            'status' => GithubRunner::STATUS_PENDING,
            'scope' => GithubRunner::SCOPE_REPO,
            'github_url' => 'https://github.com/acme/app',
            'owner' => 'acme',
            'repo' => 'app',
            'org' => null,
            'runner_name' => 'sshship-ci-1',
            'labels' => ['self-hosted', 'linux', 'sshship'],
            'install_path' => '/opt/actions-runner',
            'github_pat' => 'ghp_pat_should_not_leak',
        ]);

        $this->mock(ServerService::class, function ($mock) {
            $mock->shouldReceive('execScript')
                ->once()
                ->andReturnUsing(function ($server, string $script) {
                    $this->assertStringContainsString("REG_TOKEN='REG_TOKEN_SECRET'", $script);
                    $this->assertStringNotContainsString('ghp_pat_should_not_leak', $script);

                    return ['ok' => true, 'output' => "installed\nSTATUS=ok\n"];
                });
        });

        (new ProvisionGithubRunnerJob($runner->id))->handle(
            app(ServerService::class),
            app(\App\Services\GithubActionsRunnerApi::class)
        );

        $runner->refresh();
        $this->assertSame(GithubRunner::STATUS_ACTIVE, $runner->status);
        $this->assertSame(4242, $runner->github_runner_id);
        $this->assertStringContainsString('STATUS=ok', (string) $runner->provision_output);
        $this->assertStringNotContainsString('REG_TOKEN_SECRET', (string) $runner->provision_output);
        $this->assertStringNotContainsString('ghp_pat_should_not_leak', (string) $runner->provision_output);
    }

    public function test_provision_job_marks_error_when_github_api_fails(): void
    {
        Http::fake([
            'https://api.github.com/repos/acme/app/actions/runners/registration-token' => Http::response([
                'message' => 'Bad credentials',
            ], 401),
        ]);

        $user = User::factory()->create(['plan' => 'pro']);
        $server = $this->makeServer($user);
        $runner = GithubRunner::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'server_id' => $server->id,
            'name' => 'CI',
            'status' => GithubRunner::STATUS_PENDING,
            'scope' => GithubRunner::SCOPE_REPO,
            'github_url' => 'https://github.com/acme/app',
            'owner' => 'acme',
            'repo' => 'app',
            'org' => null,
            'runner_name' => 'r1',
            'labels' => ['self-hosted'],
            'install_path' => '/opt/actions-runner',
            'github_pat' => 'ghp_bad',
        ]);

        $this->mock(ServerService::class, function ($mock) {
            $mock->shouldNotReceive('execScript');
        });

        try {
            (new ProvisionGithubRunnerJob($runner->id))->handle(
                app(ServerService::class),
                app(\App\Services\GithubActionsRunnerApi::class)
            );
            $this->fail('Expected exception');
        } catch (\Throwable) {
            // expected — job rethrows after marking error
        }

        $runner->refresh();
        $this->assertSame(GithubRunner::STATUS_ERROR, $runner->status);
        $this->assertStringContainsString('401', (string) $runner->provision_output);
    }

    public function test_destroy_dispatches_remove_job(): void
    {
        Queue::fake();

        $user = User::factory()->create(['plan' => 'pro']);
        $server = $this->makeServer($user);
        $runner = GithubRunner::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'server_id' => $server->id,
            'name' => 'CI',
            'status' => GithubRunner::STATUS_ACTIVE,
            'scope' => GithubRunner::SCOPE_REPO,
            'github_url' => 'https://github.com/acme/app',
            'owner' => 'acme',
            'repo' => 'app',
            'org' => null,
            'runner_name' => 'r1',
            'labels' => ['self-hosted'],
            'install_path' => '/opt/actions-runner',
            'github_pat' => 'ghp_x',
        ]);

        $this->actingAs($user)
            ->get(route('runners.show', $runner))
            ->assertOk();

        $this->actingAs($user)
            ->delete(route('runners.destroy', $runner))
            ->assertRedirect(route('runners.index'));

        Queue::assertPushed(RemoveGithubRunnerJob::class, fn (RemoveGithubRunnerJob $job) => $job->githubRunnerId === $runner->id);
    }

    public function test_remove_job_calls_remove_token_and_exec_then_deletes_row(): void
    {
        Http::fake([
            'https://api.github.com/repos/acme/app/actions/runners/remove-token' => Http::response([
                'token' => 'REMOVE_TOKEN_SECRET',
                'expires_at' => now()->addHour()->toIso8601String(),
            ], 201),
        ]);

        $user = User::factory()->create(['plan' => 'pro']);
        $server = $this->makeServer($user);
        $runner = GithubRunner::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'server_id' => $server->id,
            'name' => 'CI',
            'status' => GithubRunner::STATUS_ACTIVE,
            'scope' => GithubRunner::SCOPE_REPO,
            'github_url' => 'https://github.com/acme/app',
            'owner' => 'acme',
            'repo' => 'app',
            'org' => null,
            'runner_name' => 'r1',
            'labels' => ['self-hosted'],
            'install_path' => '/opt/actions-runner',
            'github_pat' => 'ghp_remove_pat',
        ]);

        $this->mock(ServerService::class, function ($mock) {
            $mock->shouldReceive('execScript')
                ->once()
                ->andReturnUsing(function ($server, string $script) {
                    $this->assertStringContainsString("REMOVE_TOKEN='REMOVE_TOKEN_SECRET'", $script);
                    $this->assertStringNotContainsString('ghp_remove_pat', $script);

                    return ['ok' => true, 'output' => "STATUS=ok\n"];
                });
        });

        (new RemoveGithubRunnerJob($runner->id))->handle(
            app(ServerService::class),
            app(\App\Services\GithubActionsRunnerApi::class)
        );

        $this->assertDatabaseMissing('github_runners', ['id' => $runner->id]);
    }

    private function makeServer(User $user): Server
    {
        return Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'VPS-1',
            'host' => '192.0.2.10',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
        ]);
    }
}
