<?php

namespace Tests\Feature\Api;

use App\Models\LogAlertRule;
use App\Models\Server;
use App\Models\ServerAlertRule;
use App\Models\ServerMetric;
use App\Models\ServerSystemdWatch;
use App\Models\User;
use App\Services\Executor\ExecutorClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ServerMonitoringConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_alert_rules_crud_via_api(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $server = $this->makeServer($user);

        Sanctum::actingAs($user, ['admin']);

        $before = $this->getJson('/api/v1/servers/'.$server->public_id.'/alert-rules')
            ->assertOk()
            ->json('data');
        $this->assertIsArray($before);

        $created = $this->postJson('/api/v1/servers/'.$server->public_id.'/alert-rules', [
            'metric' => 'cpu',
            'operator' => 'gt',
            'threshold' => 85,
            'cooldown_minutes' => 30,
            'window_minutes' => 5,
            'breach_count' => 3,
            'notify_email' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.metric', 'cpu')
            ->assertJsonPath('data.enabled', true)
            ->json('data');

        $ruleId = (int) $created['id'];
        $this->assertDatabaseHas('server_alert_rules', [
            'id' => $ruleId,
            'server_id' => $server->id,
            'metric' => 'cpu',
        ]);

        $this->putJson('/api/v1/servers/'.$server->public_id.'/alert-rules/'.$ruleId.'/toggle')
            ->assertOk()
            ->assertJsonPath('data.enabled', false);

        $this->deleteJson('/api/v1/servers/'.$server->public_id.'/alert-rules/'.$ruleId)
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseMissing('server_alert_rules', ['id' => $ruleId]);
    }

    public function test_alert_rules_write_requires_admin_ability(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $server = $this->makeServer($user);

        Sanctum::actingAs($user, ['read']);

        $this->postJson('/api/v1/servers/'.$server->public_id.'/alert-rules', [
            'metric' => 'cpu',
            'operator' => 'gt',
            'threshold' => 80,
            'cooldown_minutes' => 60,
        ])->assertForbidden();
    }

    public function test_systemd_watches_crud_via_api(): void
    {
        $user = User::factory()->create(['plan' => 'pro']);
        $server = $this->makeServer($user);

        Sanctum::actingAs($user, ['admin']);

        $this->postJson('/api/v1/servers/'.$server->public_id.'/systemd-watches', [
            'unit' => 'nginx',
        ])
            ->assertCreated()
            ->assertJsonPath('data.unit', 'nginx.service')
            ->assertJsonPath('data.enabled', true);

        $watch = ServerSystemdWatch::query()->where('server_id', $server->id)->first();
        $this->assertNotNull($watch);

        $this->getJson('/api/v1/servers/'.$server->public_id.'/systemd-watches')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->putJson('/api/v1/servers/'.$server->public_id.'/systemd-watches/'.$watch->id.'/toggle')
            ->assertOk()
            ->assertJsonPath('data.enabled', false);

        $this->deleteJson('/api/v1/servers/'.$server->public_id.'/systemd-watches/'.$watch->id)
            ->assertOk();

        $this->assertSame(0, ServerSystemdWatch::query()->where('server_id', $server->id)->count());
    }

    public function test_collect_metrics_stores_sample(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $server = $this->makeServer($user);
        $this->bindMetricsExecutor();

        Sanctum::actingAs($user, ['read']);

        $this->postJson('/api/v1/servers/'.$server->public_id.'/collect-metrics')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('cpu', 12.5);

        $this->assertDatabaseHas('server_metrics', [
            'server_id' => $server->id,
        ]);
        $this->assertSame(1, ServerMetric::query()->where('server_id', $server->id)->count());
    }

    public function test_log_alerts_crud_via_api(): void
    {
        $user = User::factory()->create(['plan' => 'pro']);
        $server = $this->makeServer($user);

        Sanctum::actingAs($user, ['admin']);

        $this->postJson('/api/v1/servers/'.$server->public_id.'/log-alerts', [
            'source' => 'docker',
            'target' => 'web',
            'pattern' => 'ERROR',
            'window_minutes' => 5,
            'threshold_count' => 3,
            'cooldown_minutes' => 30,
            'notify_email' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.pattern', 'ERROR');

        $rule = LogAlertRule::query()->where('server_id', $server->id)->first();
        $this->assertNotNull($rule);

        $this->getJson('/api/v1/servers/'.$server->public_id.'/log-alerts')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->putJson('/api/v1/servers/'.$server->public_id.'/log-alerts/'.$rule->id.'/toggle')
            ->assertOk()
            ->assertJsonPath('data.enabled', false);

        $this->deleteJson('/api/v1/servers/'.$server->public_id.'/log-alerts/'.$rule->id)
            ->assertOk();

        $this->assertSame(0, LogAlertRule::query()->where('server_id', $server->id)->count());
    }

    public function test_monitoring_suggestions_and_apply(): void
    {
        $user = User::factory()->create(['plan' => 'pro', 'email' => 'ops@example.com']);
        $server = $this->makeServer($user);
        $this->bindSetupExecutor();

        Sanctum::actingAs($user, ['admin']);

        $scan = $this->getJson('/api/v1/servers/'.$server->public_id.'/monitoring/suggestions')
            ->assertOk()
            ->assertJsonPath('ok', true);

        $ids = collect($scan->json('suggestions'))->pluck('id')->all();
        $this->assertContains('host-critical-alerts', $ids);
        $this->assertContains('systemd-watch-nginx.service', $ids);

        $this->postJson('/api/v1/servers/'.$server->public_id.'/monitoring/apply', [
            'ids' => ['systemd-watch-nginx.service'],
        ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('server_systemd_watches', [
            'server_id' => $server->id,
            'unit' => 'nginx.service',
            'enabled' => true,
        ]);
    }

    private function makeServer(User $user): Server
    {
        return Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Edge',
            'host' => '192.0.2.10',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'dummy-private-key',
        ]);
    }

    private function bindMetricsExecutor(): void
    {
        App::bind(ExecutorClient::class, function () {
            return new class extends ExecutorClient
            {
                public function __construct() {}

                public function exec(array $sshPayload, string $script, int $timeoutSeconds = 60): array
                {
                    return [
                        'ok' => true,
                        'output' => implode("\n", [
                            'CPU=12.5',
                            'RAM_USED=100',
                            'RAM_TOTAL=200',
                            'SWAP_USED=0',
                            'SWAP_TOTAL=0',
                            'DISK_USED=10',
                            'DISK_TOTAL=20',
                            'INODE_USED_PCT=10',
                            'LOAD=0.10 0.10 0.10',
                            'NET_RX_KBPS=0',
                            'NET_TX_KBPS=0',
                            'DISK_READ_KBPS=0',
                            'DISK_WRITE_KBPS=0',
                            'FS_B64=',
                            'TOP_B64=',
                            'FAILED_B64=',
                        ]),
                        'message' => null,
                    ];
                }
            };
        });
    }

    private function bindSetupExecutor(): void
    {
        App::bind(ExecutorClient::class, function () {
            return new class extends ExecutorClient
            {
                public function __construct() {}

                public function exec(array $sshPayload, string $script, int $timeoutSeconds = 60): array
                {
                    if (str_contains($script, 'docker')) {
                        return ['ok' => true, 'output' => "NO_DOCKER=1\n", 'message' => null];
                    }
                    if (str_contains($script, 'pm2')) {
                        return ['ok' => true, 'output' => "NO_PM2=1\n", 'message' => null];
                    }

                    return [
                        'ok' => true,
                        'output' => "nginx.service loaded active running nginx\n",
                        'message' => null,
                    ];
                }
            };
        });
    }
}
