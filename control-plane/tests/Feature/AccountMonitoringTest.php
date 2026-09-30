<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Server;
use App\Models\ServerAlertRule;
use App\Models\User;
use App\Models\UptimeCheck;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_monitoring_index_redirects_to_observatory_when_configured(): void
    {
        config(['stackpilot.observatory_url' => 'https://observatory.example.test']);

        $user = User::factory()->create(['plan' => 'starter', 'email' => 'owner@example.com']);
        $this->makeServer($user, 'Alpha');

        $this->actingAs($user)
            ->get(route('monitoring.index'))
            ->assertRedirect();
    }

    public function test_monitoring_settings_shows_alert_delivery(): void
    {
        config(['stackpilot.observatory_url' => 'https://observatory.example.test']);

        $user = User::factory()->create(['plan' => 'starter', 'email' => 'owner@example.com']);
        $this->makeServer($user, 'Alpha');
        $this->makeServer($user, 'Beta');

        $this->actingAs($user)
            ->get(route('monitoring.index', ['settings' => 1]))
            ->assertOk()
            ->assertSee('Alert delivery')
            ->assertSee('Alert email')
            ->assertSee('Observatory');
    }

    public function test_monitoring_index_without_observatory_shows_settings(): void
    {
        config(['stackpilot.observatory_url' => '']);

        $user = User::factory()->create(['plan' => 'starter', 'email' => 'owner@example.com']);
        $this->makeServer($user, 'Alpha');

        $this->actingAs($user)
            ->get(route('monitoring.index'))
            ->assertOk()
            ->assertSee('Alert delivery');
    }

    public function test_apply_host_alerts_to_all_servers(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $a = $this->makeServer($user, 'A');
        $b = $this->makeServer($user, 'B');

        // Wipe observer-seeded rules to simulate older servers
        ServerAlertRule::query()->whereIn('server_id', [$a->id, $b->id])->delete();

        $this->actingAs($user)
            ->post(route('monitoring.apply'), ['action' => 'host_alerts'])
            ->assertRedirect();

        $this->assertGreaterThanOrEqual(3, ServerAlertRule::query()->where('server_id', $a->id)->count());
        $this->assertGreaterThanOrEqual(3, ServerAlertRule::query()->where('server_id', $b->id)->count());
    }

    public function test_apply_project_uptime_across_servers(): void
    {
        $user = User::factory()->create(['plan' => 'starter', 'email' => 'owner@example.com']);
        $server = $this->makeServer($user, 'Web');
        Project::query()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'name' => 'API',
            'deployment_type' => 'git',
            'deploy_path' => '/var/www/api',
            'build_commands' => [],
            'health_check_url' => 'https://api.example.com/health',
        ]);

        $this->actingAs($user)
            ->post(route('monitoring.apply'), ['action' => 'project_uptime'])
            ->assertRedirect();

        $this->assertDatabaseHas('uptime_checks', [
            'server_id' => $server->id,
            'url' => 'https://api.example.com/health',
            'enabled' => true,
        ]);
        $this->assertSame(1, UptimeCheck::query()->where('server_id', $server->id)->count());

        // Idempotent
        $this->actingAs($user)
            ->post(route('monitoring.apply'), ['action' => 'project_uptime'])
            ->assertRedirect();
        $this->assertSame(1, UptimeCheck::query()->where('server_id', $server->id)->count());
    }

    public function test_can_update_alert_email_from_monitoring_page(): void
    {
        $user = User::factory()->create([
            'plan' => 'starter',
            'email' => 'account@example.com',
            'infra_email_digest_minutes' => 30,
            'infra_email_enabled' => true,
            'alert_channel_email' => true,
        ]);

        $this->actingAs($user)
            ->put(route('monitoring.alert-email'), [
                'alert_email' => 'ops@example.com',
                'infra_email_digest_minutes' => 120,
                'unreachable_alert_cooldown_minutes' => 720,
                'alert_channel_email' => '0',
                'alert_channel_slack' => '1',
                'alert_channel_discord' => '0',
                'alert_channels_present' => '1',
                'alert_slack_webhook' => 'https://hooks.slack.com/services/T00/B00/XXXXXXXX',
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertSame('ops@example.com', $user->alert_email);
        $this->assertSame(120, $user->infra_email_digest_minutes);
        $this->assertSame(720, $user->unreachable_alert_cooldown_minutes);
        $this->assertFalse((bool) $user->alert_channel_email);
        $this->assertFalse((bool) $user->infra_email_enabled);
        $this->assertTrue((bool) $user->alert_channel_slack);
        $this->assertSame('https://hooks.slack.com/services/T00/B00/XXXXXXXX', $user->alert_slack_webhook);
    }

    public function test_monitoring_page_shows_alert_delivery_setup(): void
    {
        config(['stackpilot.observatory_url' => '']);

        $user = User::factory()->create(['plan' => 'starter', 'email' => 'owner@example.com']);
        $this->makeServer($user, 'Alpha');

        $this->actingAs($user)
            ->get(route('monitoring.index', ['settings' => 1]))
            ->assertOk()
            ->assertSee('Alert delivery')
            ->assertSee('Unreachable reminder every')
            ->assertSee('Slack webhook URL')
            ->assertSee('Discord webhook URL');
    }

    private function makeServer(User $user, string $name): Server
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
}
