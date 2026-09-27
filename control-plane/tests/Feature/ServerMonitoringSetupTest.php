<?php

namespace Tests\Feature;

use App\Models\LogAlertRule;
use App\Models\Project;
use App\Models\Server;
use App\Models\ServerAlertRule;
use App\Models\StatusPage;
use App\Models\User;
use App\Models\UptimeCheck;
use App\Services\Executor\ExecutorClient;
use App\Services\ServerMonitoringSetupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerMonitoringSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_suggestions_include_host_uptime_docker_pm2_and_systemd(): void
    {
        $user = User::factory()->create([
            'plan' => 'pro',
            'email' => 'owner@example.com',
        ]);
        $server = $this->makeServer($user);
        Project::query()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'name' => 'API',
            'deployment_type' => 'docker',
            'deploy_path' => '/var/www/api',
            'build_commands' => [],
            'health_check_url' => 'https://api.example.com/health',
        ]);

        $this->bindExecutor(<<<'OUT'
web|running|Up 2 hours
OUT
            , <<<'OUT'
[{"name":"web","pm2_env":{"status":"online","restart_time":0},"monit":{"cpu":1,"memory":1024}}]
OUT
            , <<<'OUT'
nginx.service loaded active running A high performance web server
mysql.service loaded active running MySQL Community Server
sshd.service loaded active running OpenSSH server
OUT
        );

        $result = app(ServerMonitoringSetupService::class)->suggestions($server, true, true);

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['discovered']['docker']['installed']);
        $this->assertTrue($result['discovered']['pm2']['installed']);
        $this->assertTrue($result['discovered']['systemd']['installed']);
        $ids = collect($result['suggestions'])->pluck('id')->all();
        $this->assertContains('host-critical-alerts', $ids);
        $this->assertTrue(collect($result['suggestions'])->contains(fn ($s) => str_starts_with((string) $s['id'], 'uptime-project-')));
        $this->assertContains('log-docker-web', $ids);
        $this->assertContains('log-pm2-web', $ids);
        $this->assertContains('systemd-watch-nginx.service', $ids);
        $this->assertContains('systemd-watch-mysql.service', $ids);
        $this->assertNotContains('systemd-watch-sshd.service', $ids);
    }

    public function test_apply_creates_systemd_watch(): void
    {
        $user = User::factory()->create([
            'plan' => 'pro',
            'email' => 'owner@example.com',
        ]);
        $server = $this->makeServer($user);

        $this->bindExecutor(
            "NO_DOCKER=1\n",
            "NO_PM2=1\n",
            "nginx.service loaded active running nginx\nmongod.service loaded active running MongoDB\n"
        );

        $service = app(ServerMonitoringSetupService::class);
        $result = $service->apply($server, [
            'systemd-watch-nginx.service',
            'systemd-watch-mongod.service',
        ], true, true, $user->id);

        $this->assertTrue($result['ok']);
        $this->assertCount(2, $result['applied']);
        $this->assertDatabaseHas('server_systemd_watches', [
            'server_id' => $server->id,
            'unit' => 'nginx.service',
            'enabled' => true,
        ]);
        $this->assertDatabaseHas('server_systemd_watches', [
            'server_id' => $server->id,
            'unit' => 'mongod.service',
            'enabled' => true,
        ]);
    }

    public function test_apply_creates_uptime_and_log_alerts(): void
    {
        $user = User::factory()->create([
            'plan' => 'pro',
            'email' => 'owner@example.com',
        ]);
        $server = $this->makeServer($user);
        $project = Project::query()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'name' => 'API',
            'deployment_type' => 'docker',
            'deploy_path' => '/var/www/api',
            'build_commands' => [],
            'health_check_url' => 'https://api.example.com/health',
        ]);

        $this->bindExecutor("api|running|Up\n", '[]');

        $service = app(ServerMonitoringSetupService::class);
        $result = $service->apply($server, [
            'host-critical-alerts',
            'uptime-project-'.$project->id,
            'log-docker-api',
        ], true, true, $user->id);

        $this->assertTrue($result['ok']);
        $this->assertGreaterThanOrEqual(1, count($result['applied']));

        $this->assertGreaterThanOrEqual(3, ServerAlertRule::query()->where('server_id', $server->id)->count());
        $this->assertDatabaseHas('uptime_checks', [
            'server_id' => $server->id,
            'url' => 'https://api.example.com/health',
            'enabled' => true,
        ]);
        $this->assertDatabaseHas('log_alert_rules', [
            'server_id' => $server->id,
            'source' => 'docker',
            'target' => 'api',
        ]);
    }

    public function test_manual_uptime_suggestion_accepts_url_payload(): void
    {
        $user = User::factory()->create([
            'plan' => 'pro',
            'email' => 'owner@example.com',
        ]);
        $server = $this->makeServer($user);
        $this->bindExecutor('', '[]');

        $service = app(ServerMonitoringSetupService::class);
        $suggestions = $service->suggestions($server, true, true);
        $manual = collect($suggestions['suggestions'])->firstWhere('id', 'uptime-manual');
        $this->assertNotNull($manual);
        $this->assertTrue($manual['needs_url']);
        $this->assertSame('create_uptime_http', $manual['action']);

        $result = $service->apply(
            $server,
            ['uptime-manual'],
            true,
            true,
            $user->id,
            ['uptime-manual' => ['url' => 'https://app.example.com/health']],
        );

        $this->assertTrue($result['ok']);
        $this->assertCount(1, $result['applied']);
        $this->assertDatabaseHas('uptime_checks', [
            'server_id' => $server->id,
            'url' => 'https://app.example.com/health',
            'enabled' => true,
        ]);
    }

    public function test_manual_uptime_offers_existing_checks_and_status_pages(): void
    {
        $user = User::factory()->create([
            'plan' => 'pro',
            'email' => 'owner@example.com',
        ]);
        $server = $this->makeServer($user);
        $other = $this->makeServer($user, 'S2');

        UptimeCheck::query()->create([
            'user_id' => $user->id,
            'server_id' => $other->id,
            'name' => 'Web health',
            'enabled' => true,
            'type' => UptimeCheck::TYPE_HTTP,
            'url' => 'https://web.example.com/health',
            'expected_status' => 200,
            'interval_seconds' => 60,
            'timeout_seconds' => 10,
            'failure_threshold' => 2,
            'recovery_threshold' => 2,
        ]);

        $page = StatusPage::query()->create([
            'user_id' => $user->id,
            'name' => 'Acme Status',
            'slug' => 'acme-status',
            'is_public' => true,
            'access_token' => 'tokentokentokentokentokentokentoken12',
        ]);

        $this->bindExecutor('', '[]');
        $suggestions = app(ServerMonitoringSetupService::class)->suggestions($server, true, true);
        $manual = collect($suggestions['suggestions'])->firstWhere('id', 'uptime-manual');

        $this->assertNotNull($manual);
        $this->assertTrue(collect($manual['url_options'])->contains(
            fn ($o) => ($o['value'] ?? '') === 'https://web.example.com/health'
        ));
        $this->assertTrue(collect($manual['status_pages'])->contains(
            fn ($p) => (int) ($p['id'] ?? 0) === $page->id
        ));

        $result = app(ServerMonitoringSetupService::class)->apply(
            $server,
            ['uptime-manual'],
            true,
            true,
            $user->id,
            ['uptime-manual' => [
                'url' => 'https://web.example.com/health',
                'name' => 'Web health',
                'status_page_id' => $page->id,
            ]],
        );

        $this->assertTrue($result['ok']);
        $check = UptimeCheck::query()
            ->where('server_id', $server->id)
            ->where('url', 'https://web.example.com/health')
            ->first();
        $this->assertNotNull($check);
        $this->assertDatabaseHas('status_page_items', [
            'status_page_id' => $page->id,
            'uptime_check_id' => $check->id,
        ]);
    }

    public function test_http_suggestions_endpoint_requires_auth(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $server = $this->makeServer($user);

        $this->actingAs($user)
            ->getJson(route('servers.monitoring.suggestions', $server))
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    private function makeServer(User $user, string $name = 'S1'): Server
    {
        return Server::create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => $name,
            'host' => strtolower($name).'.example.com',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
        ]);
    }

    private function bindExecutor(string $dockerOut, string $pm2Out, string $systemdOut = ''): void
    {
        $this->app->instance(ExecutorClient::class, new class($dockerOut, $pm2Out, $systemdOut) extends ExecutorClient {
            public function __construct(
                private string $dockerOut,
                private string $pm2Out,
                private string $systemdOut,
            ) {}

            public function exec(array $sshPayload, string $script, int $timeoutSeconds = 60): array
            {
                if (str_contains($script, 'pm2 jlist')) {
                    return ['ok' => true, 'output' => $this->pm2Out, 'message' => null];
                }
                if (str_contains($script, 'list-units') || str_contains($script, 'systemctl list-units')) {
                    return ['ok' => true, 'output' => $this->systemdOut !== '' ? $this->systemdOut : "NO_SYSTEMD=1\n", 'message' => null];
                }
                if (str_contains($script, 'docker')) {
                    return ['ok' => true, 'output' => $this->dockerOut, 'message' => null];
                }

                return ['ok' => true, 'output' => '', 'message' => null];
            }
        });
    }
}
