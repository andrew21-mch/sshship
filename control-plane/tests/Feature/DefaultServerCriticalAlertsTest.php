<?php

namespace Tests\Feature;

use App\Models\Server;
use App\Models\ServerAlertRule;
use App\Models\User;
use App\Services\DefaultServerCriticalAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DefaultServerCriticalAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_sustained_cpu_ram_disk_rules(): void
    {
        $server = $this->makeServer();

        app(DefaultServerCriticalAlerts::class)->ensureFor($server);

        foreach (['cpu', 'ram'] as $metric) {
            $rule = ServerAlertRule::query()
                ->where('server_id', $server->id)
                ->where('metric', $metric)
                ->first();

            $this->assertNotNull($rule);
            $this->assertSame(5, (int) $rule->window_minutes);
            $this->assertSame(3, (int) $rule->breach_count);
            $this->assertSame(60, (int) $rule->cooldown_minutes);
        }
    }

    public function test_upgrades_noisy_legacy_cpu_ram_defaults(): void
    {
        $server = $this->makeServer();

        // Observer already seeded quiet defaults; force the old noisy shape.
        $legacy = ServerAlertRule::query()
            ->where('server_id', $server->id)
            ->where('metric', 'cpu')
            ->firstOrFail();

        $legacy->forceFill([
            'window_minutes' => 1,
            'breach_count' => 1,
            'cooldown_minutes' => 15,
        ])->save();

        app(DefaultServerCriticalAlerts::class)->ensureFor($server);

        $legacy->refresh();
        $this->assertSame(5, (int) $legacy->window_minutes);
        $this->assertSame(3, (int) $legacy->breach_count);
        $this->assertSame(60, (int) $legacy->cooldown_minutes);
    }

    public function test_does_not_overwrite_customized_critical_rules(): void
    {
        $server = $this->makeServer();

        $custom = ServerAlertRule::query()
            ->where('server_id', $server->id)
            ->where('metric', 'ram')
            ->firstOrFail();

        $custom->forceFill([
            'window_minutes' => 10,
            'breach_count' => 5,
            'cooldown_minutes' => 120,
        ])->save();

        app(DefaultServerCriticalAlerts::class)->ensureFor($server);

        $custom->refresh();
        $this->assertSame(10, (int) $custom->window_minutes);
        $this->assertSame(5, (int) $custom->breach_count);
        $this->assertSame(120, (int) $custom->cooldown_minutes);
    }

    public function test_reenables_email_on_muted_critical_rules(): void
    {
        $server = $this->makeServer();

        $rule = ServerAlertRule::query()
            ->where('server_id', $server->id)
            ->where('metric', 'cpu')
            ->firstOrFail();

        $rule->forceFill([
            'notify_email' => false,
            'notify_slack' => false,
            'notify_discord' => false,
            'notify_recovery' => false,
        ])->save();

        app(DefaultServerCriticalAlerts::class)->ensureFor($server);

        $rule->refresh();
        $this->assertTrue($rule->notify_email);
        $this->assertTrue($rule->notify_recovery);
    }

    private function makeServer(): Server
    {
        $user = User::factory()->create();

        return Server::create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'S1',
            'host' => 'example.com',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
        ]);
    }
}
