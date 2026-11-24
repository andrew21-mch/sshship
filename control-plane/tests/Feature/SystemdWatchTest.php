<?php

namespace Tests\Feature;

use App\Mail\SimpleAlertMail;
use App\Models\Server;
use App\Models\ServerSystemdWatch;
use App\Models\User;
use App\Services\Executor\ExecutorClient;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SystemdWatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_unit_appends_service_suffix(): void
    {
        $this->assertSame('nginx.service', ServerSystemdWatch::normalizeUnit('nginx'));
        $this->assertSame('mysql.service', ServerSystemdWatch::normalizeUnit('MySQL.service'));
        $this->assertSame('nginx.socket', ServerSystemdWatch::normalizeUnit('nginx.socket'));
    }

    public function test_can_create_toggle_and_remove_watch(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $user = User::factory()->create(['plan' => 'pro']);
        $server = $this->makeServer($user);

        $this->actingAs($user)
            ->post(route('servers.systemd.watches.store', $server), ['unit' => 'nginx'])
            ->assertRedirect();

        $watch = ServerSystemdWatch::query()->where('server_id', $server->id)->first();
        $this->assertNotNull($watch);
        $this->assertSame('nginx.service', $watch->unit);
        $this->assertTrue($watch->enabled);

        $this->actingAs($user)
            ->put(route('servers.systemd.watches.toggle', [$server, $watch]))
            ->assertRedirect();
        $this->assertFalse($watch->fresh()->enabled);

        $this->actingAs($user)
            ->delete(route('servers.systemd.watches.destroy', [$server, $watch]))
            ->assertRedirect();
        $this->assertSame(0, ServerSystemdWatch::query()->where('server_id', $server->id)->count());
    }

    public function test_inactive_watch_sends_critical_then_cools_down_then_recovers(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'plan' => 'pro',
            'email' => 'ops@example.com',
            'unreachable_alert_cooldown_minutes' => 360,
        ]);
        $server = $this->makeServer($user);

        $watch = ServerSystemdWatch::query()->create([
            'server_id' => $server->id,
            'unit' => 'nginx.service',
            'enabled' => true,
            'is_down' => false,
        ]);

        $this->bindCollectExecutor(states: ['nginx.service' => 'inactive']);

        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);

        Mail::assertSent(SimpleAlertMail::class, function (SimpleAlertMail $mail) {
            return str_contains($mail->subjectLine, 'nginx.service')
                && str_contains($mail->subjectLine, 'stopped');
        });
        Mail::assertSent(SimpleAlertMail::class, 1);

        $watch->refresh();
        $this->assertTrue($watch->is_down);
        $this->assertSame('inactive', $watch->last_state);
        $this->assertNotNull($watch->last_alerted_at);

        // Still down within cooldown — no second mail
        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);
        Mail::assertSent(SimpleAlertMail::class, 1);

        // Recover
        $this->bindCollectExecutor(states: ['nginx.service' => 'active']);
        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);

        Mail::assertSent(SimpleAlertMail::class, 2);
        Mail::assertSent(SimpleAlertMail::class, function (SimpleAlertMail $mail) {
            return str_contains($mail->subjectLine, 'running again')
                && str_contains($mail->subjectLine, 'nginx.service');
        });

        $watch->refresh();
        $this->assertFalse($watch->is_down);
        $this->assertSame('active', $watch->last_state);
        $this->assertNull($watch->last_alerted_at);
    }

    public function test_disabled_watch_does_not_alert(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'plan' => 'pro',
            'email' => 'ops@example.com',
        ]);
        $server = $this->makeServer($user);

        ServerSystemdWatch::query()->create([
            'server_id' => $server->id,
            'unit' => 'nginx.service',
            'enabled' => false,
            'is_down' => false,
        ]);

        $this->bindCollectExecutor(states: ['nginx.service' => 'failed']);

        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);

        Mail::assertNothingSent();
    }

    private function makeServer(User $user): Server
    {
        return Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'prod',
            'host' => '192.0.2.80',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
        ]);
    }

    /**
     * @param  array<string, string>  $states
     */
    private function bindCollectExecutor(array $states): void
    {
        App::bind(ExecutorClient::class, function () use ($states) {
            return new class($states) extends ExecutorClient {
                /** @param array<string, string> $states */
                public function __construct(private array $states) {}

                public function exec(array $sshPayload, string $script, int $timeoutSeconds = 60): array
                {
                    if (str_contains($script, 'systemctl is-active') || str_contains($script, 'for u in')) {
                        $lines = [];
                        foreach ($this->states as $unit => $state) {
                            $lines[] = "{$unit}={$state}";
                        }

                        return ['ok' => true, 'output' => implode("\n", $lines), 'message' => null];
                    }

                    if (
                        str_contains($script, 'docker ps')
                        || str_contains($script, 'pm2 jlist')
                        || str_contains($script, 'state=failed')
                    ) {
                        return ['ok' => true, 'output' => '', 'message' => null];
                    }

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
}
