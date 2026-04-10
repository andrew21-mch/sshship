<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Server;
use App\Models\ServerAlertRule;
use App\Models\ServerMetric;
use App\Models\User;
use App\Services\Executor\ExecutorClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class MonitoringAlertsV2Test extends TestCase
{
    use RefreshDatabase;

    public function test_windowed_threshold_alert_triggers_and_records_audit_log(): void
    {
        $user = User::factory()->create();
        $server = Server::create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'S1',
            'host' => 'example.com',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
        ]);

        // 4 previous minutes above threshold
        foreach ([4, 3, 2, 1] as $m) {
            ServerMetric::create([
                'server_id' => $server->id,
                'cpu_percent' => 95,
                'ram_used_mb' => 100,
                'ram_total_mb' => 200,
                'disk_used_gb' => 10,
                'disk_total_gb' => 20,
                'recorded_at' => now()->subMinutes($m),
            ]);
        }

        $rule = ServerAlertRule::create([
            'server_id' => $server->id,
            'kind' => 'threshold',
            'metric' => 'cpu',
            'operator' => 'gt',
            'threshold' => 80,
            'window_minutes' => 5,
            'breach_count' => 3,
            'cooldown_minutes' => 5,
            'notify_email' => false,
            'notify_slack' => false,
            'notify_discord' => false,
            'enabled' => true,
        ]);

        // Fake executor: returns 95% CPU for the current minute.
        App::bind(ExecutorClient::class, function () {
            return new class extends ExecutorClient {
                public function __construct() {}
                public function exec(array $sshPayload, string $script, int $timeoutSeconds = 60): array
                {
                    $fs = base64_encode("/dev/vda1 20G 10G 10G 50% /\n");
                    $top = base64_encode("PID COMMAND %CPU %MEM\n1 init 0.1 0.1\n");
                    return [
                        'ok' => true,
                        'output' => implode("\n", [
                            'CPU=95.0',
                            'RAM_USED=100',
                            'RAM_TOTAL=200',
                            'SWAP_USED=0',
                            'SWAP_TOTAL=0',
                            'DISK_USED=10',
                            'DISK_TOTAL=20',
                            'INODE_USED_PCT=10',
                            'LOAD=0.10 0.10 0.10',
                            "FS_B64={$fs}",
                            "TOP_B64={$top}",
                            'FAILED_B64=',
                        ]),
                        'message' => null,
                    ];
                }
            };
        });

        Log::spy();
        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'server.alert_triggered',
            'auditable_type' => Server::class,
            'auditable_id' => $server->id,
        ]);

        $rule->refresh();
        $this->assertSame('alerting', $rule->last_state);
        $this->assertNotNull($rule->last_alerted_at);
    }

    public function test_recovery_records_audit_log_when_enabled(): void
    {
        $user = User::factory()->create();
        $server = Server::create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'S1',
            'host' => 'example.com',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
        ]);

        ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 10,
            'ram_used_mb' => 100,
            'ram_total_mb' => 200,
            'disk_used_gb' => 10,
            'disk_total_gb' => 20,
            'recorded_at' => now()->subMinute(),
        ]);

        $rule = ServerAlertRule::create([
            'server_id' => $server->id,
            'kind' => 'threshold',
            'metric' => 'cpu',
            'operator' => 'gt',
            'threshold' => 80,
            'window_minutes' => 1,
            'breach_count' => 1,
            'cooldown_minutes' => 5,
            'notify_recovery' => true,
            'enabled' => true,
            'last_state' => 'alerting',
        ]);

        // Fake executor: stays below threshold.
        App::bind(ExecutorClient::class, function () {
            return new class extends ExecutorClient {
                public function __construct() {}
                public function exec(array $sshPayload, string $script, int $timeoutSeconds = 60): array
                {
                    return [
                        'ok' => true,
                        'output' => implode("\n", [
                            'CPU=10.0',
                            'RAM_USED=100',
                            'RAM_TOTAL=200',
                            'SWAP_USED=0',
                            'SWAP_TOTAL=0',
                            'DISK_USED=10',
                            'DISK_TOTAL=20',
                            'INODE_USED_PCT=10',
                            'LOAD=0.10 0.10 0.10',
                            'FS_B64=',
                            'TOP_B64=',
                            'FAILED_B64=',
                        ]),
                        'message' => null,
                    ];
                }
            };
        });

        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'server.alert_recovered',
            'auditable_type' => Server::class,
            'auditable_id' => $server->id,
        ]);

        $rule->refresh();
        $this->assertSame('ok', $rule->last_state);
    }
}

