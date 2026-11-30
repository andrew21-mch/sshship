<?php

namespace Tests\Feature;

use App\Jobs\DestroyPreviewJob;
use App\Jobs\ExecuteDeploymentJob;
use App\Jobs\PostPreviewCommentJob;
use App\Models\Deployment;
use App\Models\PreviewEnvironment;
use App\Models\Project;
use App\Models\ProjectEnvironment;
use App\Models\Server;
use App\Models\User;
use App\Services\DeploymentService;
use App\Services\Executor\ExecutorClient;
use App\Services\Previews\PreviewService;
use App\Services\Previews\PullRequestCommenter;
use App\Services\Previews\PullRequestEvent;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PreviewEnvironmentsTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Queue::fake();
    }

    // ── Webhook → preview lifecycle ────────────────────────────────────────────

    public function test_opened_pull_request_queues_an_isolated_preview_deploy(): void
    {
        [, $project] = $this->makeProject('pro');

        $this->githubPr($project, 'opened', 42, 'feature/login')->assertStatus(202);

        $preview = PreviewEnvironment::query()->sole();
        $this->assertSame(42, $preview->pr_number);
        $this->assertSame('feature/login', $preview->branch);
        $this->assertSame('pr-42.preview.example.com', $preview->hostname);
        $this->assertSame(PreviewService::PORT_MIN, $preview->port);
        $this->assertSame(PreviewEnvironment::STATUS_QUEUED, $preview->status);

        $deployment = Deployment::query()->sole();
        $this->assertSame($preview->id, $deployment->preview_environment_id);
        Queue::assertPushed(ExecuteDeploymentJob::class, fn ($j) => $j->deploymentId === $deployment->id);
        Queue::assertPushed(PostPreviewCommentJob::class);
    }

    public function test_fork_and_draft_pull_requests_are_never_deployed(): void
    {
        [, $project] = $this->makeProject('pro');

        $this->githubPr($project, 'opened', 7, 'evil', fork: true)->assertOk();
        $this->githubPr($project, 'opened', 8, 'wip', draft: true)->assertOk();

        $this->assertSame(0, PreviewEnvironment::query()->count());
        Queue::assertNotPushed(ExecuteDeploymentJob::class);
    }

    public function test_bad_signature_is_rejected(): void
    {
        [, $project] = $this->makeProject('pro');
        $body = json_encode($this->prPayload('opened', 1, 'x'));

        $this->call('POST', "/api/v1/webhooks/github/{$project->id}", [], [], [], [
            'HTTP_X_GITHUB_EVENT' => 'pull_request',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=nope',
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(403);
    }

    public function test_free_plan_and_disabled_projects_get_no_previews(): void
    {
        [, $free] = $this->makeProject('free');
        $this->githubPr($free, 'opened', 1, 'a')->assertOk();

        [, $off] = $this->makeProject('pro', ['previews_enabled' => false]);
        $this->githubPr($off, 'opened', 1, 'a')->assertOk();

        $this->assertSame(0, PreviewEnvironment::query()->count());
    }

    public function test_plan_limit_caps_running_previews_but_pushes_to_existing_ones_still_deploy(): void
    {
        [, $project] = $this->makeProject('starter'); // 1 at a time

        $this->githubPr($project, 'opened', 1, 'one')->assertStatus(202);
        $this->githubPr($project, 'opened', 2, 'two')->assertOk()->assertSee('limit');
        $this->assertSame(1, PreviewEnvironment::query()->count());

        $this->githubPr($project, 'synchronize', 1, 'one', sha: 'bbbbbbb')->assertStatus(202);
        $this->assertSame(2, Deployment::query()->count());
    }

    public function test_previews_on_one_server_get_distinct_ports(): void
    {
        [, $project] = $this->makeProject('pro');

        $this->githubPr($project, 'opened', 1, 'a');
        $this->githubPr($project, 'opened', 2, 'b');
        $this->githubPr($project, 'synchronize', 1, 'a', sha: 'c0ffee1');

        $ports = PreviewEnvironment::query()->orderBy('pr_number')->pluck('port')->all();
        $this->assertSame([PreviewService::PORT_MIN, PreviewService::PORT_MIN + 1], $ports);
    }

    public function test_closing_the_pull_request_queues_teardown(): void
    {
        [, $project] = $this->makeProject('pro');
        $this->githubPr($project, 'opened', 5, 'x');

        $this->githubPr($project, 'closed', 5, 'x')->assertStatus(202);

        $this->assertSame(PreviewEnvironment::STATUS_DESTROYING, PreviewEnvironment::query()->sole()->status);
        Queue::assertPushed(DestroyPreviewJob::class);
    }

    public function test_gitlab_merge_request_events_open_and_close_previews(): void
    {
        [, $project] = $this->makeProject('pro', ['repo_url' => 'https://gitlab.com/acme/shop.git']);

        $this->gitlabMr($project, 'open', 3)->assertStatus(202);
        $this->assertSame('gitlab', PreviewEnvironment::query()->sole()->provider);

        $this->gitlabMr($project, 'merge', 3, state: 'merged')->assertStatus(202);
        $this->assertSame(PreviewEnvironment::STATUS_DESTROYING, PreviewEnvironment::query()->sole()->status);
    }

    public function test_push_webhook_still_deploys_production(): void
    {
        [, $project] = $this->makeProject('pro');
        $body = json_encode(['ref' => 'refs/heads/main']);

        $this->call('POST', "/api/v1/webhooks/github/{$project->id}", [], [], [], [
            'HTTP_X_GITHUB_EVENT' => 'push',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET),
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(202);

        $this->assertNull(Deployment::query()->sole()->preview_environment_id);
    }

    // ── What actually gets sent to the server ─────────────────────────────────

    public function test_preview_payload_is_isolated_from_production(): void
    {
        [, $project] = $this->makeProject('pro', [
            'deploy_path' => '/var/www',
            'restart_command' => 'pm2 restart shop',
            'zero_downtime' => true,
            'preview_env' => "DB_DATABASE=shop_preview\nMAIL_MAILER=log",
            'preview_start_command' => 'pm2 startOrRestart app.js --name "$PREVIEW_NAME"',
        ]);
        $project->envVars()->create(['key' => 'DB_PASSWORD', 'value' => 'prod-secret']);
        $this->githubPr($project, 'opened', 42, 'feature/x');

        $payload = app(DeploymentService::class)->buildPayload(Deployment::query()->sole());

        $this->assertSame('/var/www/shop-previews', $payload->deployPath);
        $this->assertSame('shop-pr-42', $payload->projectName);
        $this->assertSame('feature/x', $payload->branch);
        $this->assertFalse($payload->zeroDowntime);
        $this->assertArrayNotHasKey('DB_PASSWORD', $payload->envVars, 'production secrets must not leak by default');
        $this->assertSame('shop_preview', $payload->envVars['DB_DATABASE']);
        $this->assertSame((string) PreviewService::PORT_MIN, $payload->envVars['PORT']);
        $this->assertSame('shop-pr-42', $payload->envVars['COMPOSE_PROJECT_NAME']);
        $this->assertSame('https://pr-42.preview.example.com', $payload->envVars['APP_URL']);
        $this->assertStringNotContainsString('pm2 restart shop', (string) $payload->restartCommand);
        $this->assertStringContainsString('$PREVIEW_NAME', (string) $payload->restartCommand);
        $this->assertSame('pr-42.preview.example.com', $payload->nginxDomain);
        $this->assertStringContainsString('proxy_pass http://127.0.0.1:'.PreviewService::PORT_MIN, (string) $payload->nginxConfig);
        $this->assertStringNotContainsString('map $', (string) $payload->nginxConfig);
    }

    public function test_production_env_is_used_only_when_opted_in(): void
    {
        [, $project] = $this->makeProject('pro', ['preview_inherit_env' => true, 'preview_env' => 'DB_DATABASE=preview']);
        $project->envVars()->create(['key' => 'DB_DATABASE', 'value' => 'prod']);
        $project->envVars()->create(['key' => 'APP_KEY', 'value' => 'base64:abc']);
        $this->githubPr($project, 'opened', 1, 'a');

        $env = app(DeploymentService::class)->buildPayload(Deployment::query()->sole())->envVars;

        $this->assertSame('base64:abc', $env['APP_KEY']);
        $this->assertSame('preview', $env['DB_DATABASE']);
    }

    public function test_static_previews_never_serve_dotfiles(): void
    {
        [, $project] = $this->makeProject('pro');
        $this->githubPr($project, 'opened', 9, 'docs');

        $config = app(DeploymentService::class)->buildPayload(Deployment::query()->sole())->nginxConfig;

        $this->assertStringContainsString('root /var/www/shop-previews/shop-pr-9;', (string) $config);
        $this->assertStringContainsString('deny all', (string) $config);
    }

    public function test_teardown_script_only_removes_the_preview_folder(): void
    {
        [, $project] = $this->makeProject('pro', ['deployment_type' => 'docker', 'preview_stop_command' => 'echo bye']);
        $this->githubPr($project, 'opened', 11, 'x');
        $preview = PreviewEnvironment::query()->with('project', 'server')->sole();

        $script = app(PreviewService::class)->teardownScript($preview, $preview->server);

        $this->assertStringContainsString("DIR='/var/www/shop-previews/shop-pr-11'", $script);
        $this->assertStringContainsString('docker compose -p "$NAME" down', $script);
        $this->assertStringContainsString('certbot delete --cert-name "$SITE"', $script);
        $this->assertStringContainsString('echo bye', $script);
        $this->assertStringNotContainsString("'/var/www/shop'", $script);
    }

    public function test_destroy_job_frees_the_preview_when_the_server_confirms(): void
    {
        [, $project] = $this->makeProject('pro');
        $this->githubPr($project, 'opened', 4, 'x');
        $preview = PreviewEnvironment::query()->sole();
        $preview->update(['status' => PreviewEnvironment::STATUS_DESTROYING]);

        $executor = $this->mock(ExecutorClient::class);
        $executor->shouldReceive('exec')->once()->andReturn(['ok' => true, 'output' => "…\nSSHSHIP_PREVIEW_DESTROYED\n"]);

        (new DestroyPreviewJob($preview->id))->handle(app(PreviewService::class), $executor);

        $preview->refresh();
        $this->assertSame(PreviewEnvironment::STATUS_DESTROYED, $preview->status);
        $this->assertNull($preview->port);
    }

    public function test_pull_request_comment_is_created_then_edited(): void
    {
        [, $project] = $this->makeProject('pro', ['git_http_token' => 'ghp_test']);
        $this->githubPr($project, 'opened', 42, 'x');
        $preview = PreviewEnvironment::query()->sole();

        Http::fake([
            'api.github.com/repos/acme/shop/issues/42/comments' => Http::response(['id' => 991], 201),
            'api.github.com/repos/acme/shop/issues/comments/991' => Http::response(['id' => 991], 200),
        ]);

        $commenter = app(PullRequestCommenter::class);
        $commenter->sync($preview);
        $this->assertSame('991', $preview->fresh()->comment_id);

        $preview->refresh()->update(['status' => PreviewEnvironment::STATUS_READY]);
        $commenter->sync($preview->fresh());

        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_contains($r['body'], 'https://pr-42.preview.example.com'));
    }

    public function test_repo_urls_are_parsed_for_comments(): void
    {
        $this->assertSame(['host' => 'github.com', 'path' => 'acme/shop'], PullRequestCommenter::parseRepo('git@github.com:acme/shop.git'));
        $this->assertSame(['host' => 'gitlab.example.org', 'path' => 'group/sub/app'], PullRequestCommenter::parseRepo('https://oauth2:tok@gitlab.example.org/group/sub/app.git'));
        $this->assertNull(PullRequestCommenter::parseRepo('not a url'));
    }

    public function test_gitlab_metadata_only_updates_do_not_redeploy(): void
    {
        $event = PullRequestEvent::fromGitLab([
            'object_attributes' => ['iid' => 1, 'action' => 'update', 'state' => 'opened', 'source_branch' => 'x',
                'source_project_id' => 1, 'target_project_id' => 1],
        ]);

        $this->assertSame(PullRequestEvent::ACTION_IGNORE, $event->action);
    }

    public function test_a_preview_deploy_can_never_be_rolled_back_to_production(): void
    {
        [$user, $project] = $this->makeProject('pro');
        $this->githubPr($project, 'opened', 3, 'unmerged');
        $deployment = Deployment::query()->sole();
        $deployment->update(['status' => Deployment::STATUS_SUCCESS, 'deployed_sha' => 'deadbeef']);

        $this->expectException(\RuntimeException::class);
        app(DeploymentService::class)->queueRollback($user, $project, $deployment);
    }

    // ── Dashboard ──────────────────────────────────────────────────────────────

    public function test_dashboard_page_and_settings(): void
    {
        [$user, $project] = $this->makeProject('pro', ['previews_enabled' => false, 'preview_domain' => null]);

        $this->actingAs($user)->get(route('previews.index', $project))
            ->assertOk()->assertSee('Pull request previews');

        $this->actingAs($user)->put(route('previews.settings', $project), [
            'previews_enabled' => '1',
            'preview_domain' => 'Preview.Shop.Example.com',
            'preview_https' => '1',
            'preview_ttl_days' => 3,
            'preview_build_commands' => "npm ci\n\nnpm run build",
        ])->assertRedirect();

        $project->refresh();
        $this->assertTrue($project->previews_enabled);
        $this->assertSame('preview.shop.example.com', $project->preview_domain);
        $this->assertSame(['npm ci', 'npm run build'], $project->preview_build_commands);
    }

    public function test_settings_reject_urls_as_preview_domain(): void
    {
        [$user, $project] = $this->makeProject('pro');

        $this->actingAs($user)->put(route('previews.settings', $project), [
            'preview_domain' => 'https://evil.com/x',
            'preview_ttl_days' => 7,
        ])->assertSessionHasErrors('preview_domain');
    }

    // ── Environments (fixed alongside previews) ───────────────────────────────

    public function test_environment_deploy_uses_the_environment_branch_and_path(): void
    {
        [$user, $project] = $this->makeProject('pro');
        $env = ProjectEnvironment::query()->create([
            'project_id' => $project->id, 'name' => 'staging', 'branch' => 'develop', 'deploy_path' => '/srv/staging',
        ]);

        $this->actingAs($user)->postJson(route('environments.deploy', [$project, $env]))->assertCreated();

        $payload = app(DeploymentService::class)->buildPayload(Deployment::query()->sole());
        $this->assertSame('develop', $payload->branch);
        $this->assertSame('/srv/staging', $payload->deployPath);
    }

    public function test_environment_cannot_target_another_users_server(): void
    {
        [$user, $project] = $this->makeProject('pro');
        $stranger = User::factory()->create(['plan' => 'pro']);
        $theirs = $this->makeServer($stranger);

        $this->actingAs($user)->post(route('environments.store', $project), [
            'name' => 'evil', 'server_id' => $theirs->id,
        ])->assertSessionHasErrors('server_id');
    }

    // ── Hidden side features ───────────────────────────────────────────────────

    public function test_hidden_features_are_out_of_the_menu_and_return_404(): void
    {
        config(['stackpilot.hidden_features' => ['object_storage', 'github_runners', 'db_migrations']]);
        $user = User::factory()->create(['plan' => 'pro']);

        $this->actingAs($user)->get('/storage')->assertNotFound();
        $this->actingAs($user)->get('/runners')->assertNotFound();
        $this->actingAs($user)->get('/db-migrations')->assertNotFound();
        $this->actingAs($user)->get(route('projects.index'))->assertOk()
            ->assertDontSee('DB migrate')->assertDontSee(route('runners.index'));
    }

    public function test_hidden_features_come_back_when_enabled(): void
    {
        config(['stackpilot.hidden_features' => []]);
        $user = User::factory()->create(['plan' => 'pro']);

        $this->actingAs($user)->get('/storage')->assertOk();
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    /** @return array{0: User, 1: Project} */
    private function makeProject(string $plan, array $overrides = []): array
    {
        $user = User::factory()->create(['plan' => $plan]);
        $server = $this->makeServer($user);

        $project = Project::query()->create(array_merge([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'name' => 'Shop',
            'deployment_type' => 'git',
            'repo_url' => 'https://github.com/acme/shop.git',
            'branch' => 'main',
            'deploy_path' => '/var/www/shop',
            'build_commands' => ['npm ci'],
            'webhook_secret' => self::SECRET,
            'previews_enabled' => true,
            'preview_domain' => 'preview.example.com',
            'preview_https' => true,
        ], $overrides));

        return [$user, $project];
    }

    private function makeServer(User $user): Server
    {
        return Server::query()->create([
            'user_id' => $user->id,
            'name' => 'web-'.$user->id,
            'host' => 'web'.$user->id.'.example.com',
            'port' => 22,
            'ssh_user' => 'deploy',
            'ssh_private_key' => 'FAKEKEY',
        ]);
    }

    private function prPayload(string $action, int $number, string $branch, bool $fork = false, bool $draft = false, string $sha = 'aaaaaaa'): array
    {
        return [
            'action' => $action,
            'pull_request' => [
                'number' => $number,
                'title' => "PR {$number}",
                'draft' => $draft,
                'html_url' => "https://github.com/acme/shop/pull/{$number}",
                'user' => ['login' => 'dev'],
                'head' => ['ref' => $branch, 'sha' => $sha, 'repo' => ['full_name' => $fork ? 'mallory/shop' : 'acme/shop']],
                'base' => ['ref' => 'main', 'repo' => ['full_name' => 'acme/shop']],
            ],
        ];
    }

    private function githubPr(Project $project, string $action, int $number, string $branch, bool $fork = false, bool $draft = false, string $sha = 'aaaaaaa')
    {
        $body = json_encode($this->prPayload($action, $number, $branch, $fork, $draft, $sha));

        return $this->call('POST', "/api/v1/webhooks/github/{$project->id}", [], [], [], [
            'HTTP_X_GITHUB_EVENT' => 'pull_request',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET),
            'CONTENT_TYPE' => 'application/json',
        ], $body);
    }

    private function gitlabMr(Project $project, string $action, int $iid, string $state = 'opened')
    {
        $body = json_encode([
            'object_kind' => 'merge_request',
            'user' => ['username' => 'dev'],
            'object_attributes' => [
                'iid' => $iid, 'action' => $action, 'state' => $state, 'title' => 'MR',
                'source_branch' => 'feature', 'source_project_id' => 10, 'target_project_id' => 10,
                'last_commit' => ['id' => 'abc1234'], 'url' => 'https://gitlab.com/acme/shop/-/merge_requests/'.$iid,
            ],
        ]);

        return $this->call('POST', "/api/v1/webhooks/gitlab/{$project->id}", [], [], [], [
            'HTTP_X_GITLAB_TOKEN' => self::SECRET,
            'CONTENT_TYPE' => 'application/json',
        ], $body);
    }
}
