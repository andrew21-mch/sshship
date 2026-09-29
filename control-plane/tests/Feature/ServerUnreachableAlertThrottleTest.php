<?php

namespace Tests\Feature;

use App\Mail\SimpleAlertMail;
use App\Models\Server;
use App\Models\User;
use App\Services\Executor\ExecutorClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ServerUnreachableAlertThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_unreachable_requires_three_failures_then_cools_down(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'ops@example.com',
            'unreachable_alert_cooldown_minutes' => 360,
        ]);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'prod',
            'host' => '192.0.2.50',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
        ]);

        App::bind(ExecutorClient::class, function () {
            return new class extends ExecutorClient {
                public function __construct() {}

                public function exec(array $sshPayload, string $script, int $timeoutSeconds = 60): array
                {
                    return ['ok' => false, 'message' => 'connection refused', 'output' => ''];
                }
            };
        });

        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);
        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);
        Mail::assertNothingSent();
        $server->refresh();
        $this->assertSame(2, (int) $server->metrics_fail_streak);

        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);
        Mail::assertSent(SimpleAlertMail::class, 1);
        $server->refresh();
        $this->assertSame(3, (int) $server->metrics_fail_streak);
        $this->assertNotNull($server->unreachable_notified_at);

        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);
        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);
        Mail::assertSent(SimpleAlertMail::class, 1);

        // Still inside 6h cooldown
        $server->forceFill([
            'unreachable_notified_at' => now()->subMinutes(61),
        ])->save();
        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);
        Mail::assertSent(SimpleAlertMail::class, 1);

        $server->forceFill([
            'unreachable_notified_at' => now()->subMinutes(361),
        ])->save();

        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);
        Mail::assertSent(SimpleAlertMail::class, 2);
    }

    public function test_overlapping_unreachable_claims_only_send_one_email(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'ops@example.com',
            'unreachable_alert_cooldown_minutes' => 360,
        ]);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'prod',
            'host' => '192.0.2.50',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
            'metrics_fail_streak' => 5,
            'unreachable_notified_at' => null,
        ]);

        App::bind(ExecutorClient::class, function () {
            return new class extends ExecutorClient {
                public function __construct() {}

                public function exec(array $sshPayload, string $script, int $timeoutSeconds = 60): array
                {
                    return ['ok' => false, 'message' => 'i/o timeout', 'output' => ''];
                }
            };
        });

        // Two back-to-back collects simulate overlapping schedulers racing the same down host.
        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);
        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);

        Mail::assertSent(SimpleAlertMail::class, 1);
        $server->refresh();
        $this->assertNotNull($server->unreachable_notified_at);
    }

    public function test_successful_collect_resets_unreachable_streak(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'prod',
            'host' => '192.0.2.50',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
            'metrics_fail_streak' => 5,
            'unreachable_notified_at' => now()->subMinutes(10),
        ]);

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

        $server->refresh();
        $this->assertSame(0, (int) $server->metrics_fail_streak);
        $this->assertNull($server->unreachable_notified_at);
        Mail::assertNothingSent();
    }

    public function test_metrics_fail_streak_caps_instead_of_overflowing(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'ops@example.com',
            'unreachable_alert_cooldown_minutes' => 360,
        ]);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'prod',
            'host' => '192.0.2.50',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
            'metrics_fail_streak' => 32767,
            'unreachable_notified_at' => now(),
        ]);

        App::bind(ExecutorClient::class, function () {
            return new class extends ExecutorClient {
                public function __construct() {}

                public function exec(array $sshPayload, string $script, int $timeoutSeconds = 60): array
                {
                    return ['ok' => false, 'message' => 'ssh: handshake failed', 'output' => ''];
                }
            };
        });

        $exit = Artisan::call('servers:collect-metrics', ['--server' => $server->id]);

        $this->assertSame(0, $exit);
        $server->refresh();
        $this->assertSame(32767, (int) $server->metrics_fail_streak);
        Mail::assertNothingSent();
    }
}
