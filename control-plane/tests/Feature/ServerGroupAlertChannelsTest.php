<?php

namespace Tests\Feature;

use App\Mail\SimpleAlertMail;
use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\User;
use App\Services\AlertChannels;
use App\Services\AlertEmailDigest;
use App\Services\Executor\ExecutorClient;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ServerGroupAlertChannelsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_group_override_routes_critical_email_to_group_address(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'owner@example.com',
            'alert_email' => 'account@example.com',
            'alert_channel_email' => true,
            'infra_email_enabled' => true,
        ]);
        $group = ServerGroup::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Production',
            'alerts_override' => true,
            'alert_channel_email' => true,
            'alert_channel_slack' => false,
            'alert_channel_discord' => false,
            'alert_email' => 'prod-ops@example.com',
        ]);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'server_group_id' => $group->id,
            'name' => 'prod-1',
            'host' => '192.0.2.80',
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
        Artisan::call('servers:collect-metrics', ['--server' => $server->id]);

        Mail::assertSent(SimpleAlertMail::class, function (SimpleAlertMail $mail): bool {
            return $mail->hasTo('prod-ops@example.com');
        });
        Mail::assertNotSent(SimpleAlertMail::class, function (SimpleAlertMail $mail): bool {
            return $mail->hasTo('account@example.com');
        });
    }

    public function test_group_override_uses_group_slack_webhook(): void
    {
        Http::fake();

        $user = User::factory()->create([
            'alert_channel_slack' => true,
            'alert_slack_webhook' => 'https://hooks.slack.com/services/T00/B00/ACCOUNT',
        ]);
        $group = ServerGroup::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'Staging',
            'alerts_override' => true,
            'alert_channel_email' => false,
            'alert_channel_slack' => true,
            'alert_channel_discord' => false,
            'alert_slack_webhook' => 'https://hooks.slack.com/services/T00/B00/GROUP',
        ]);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'server_group_id' => $group->id,
            'name' => 'stg-1',
            'host' => '192.0.2.81',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
        ]);
        $server->setRelation('group', $group);

        $channels = app(AlertChannels::class);
        $this->assertTrue($channels->wantsSlack($user, $server));
        $this->assertSame(
            'https://hooks.slack.com/services/T00/B00/GROUP',
            $channels->slackWebhook($user, $server)
        );

        $channels->notifyChat($user, 'hello group', $server, 'test');

        Http::assertSent(function ($request) {
            $data = $request->data();

            return $request->url() === 'https://hooks.slack.com/services/T00/B00/GROUP'
                && isset($data['text'], $data['blocks'])
                && is_array($data['blocks'])
                && ($data['blocks'][0]['type'] ?? null) === 'header';
        });
        Http::assertNotSent(function ($request) {
            return $request->url() === 'https://hooks.slack.com/services/T00/B00/ACCOUNT';
        });
    }

    public function test_can_save_group_notification_settings(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $group = ServerGroup::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'EU',
        ]);

        $this->actingAs($user)
            ->put(route('server-groups.update', $group), [
                'name' => 'EU',
                'alerts_settings_present' => '1',
                'alerts_override' => '1',
                'alert_channel_email' => '1',
                'alert_channel_slack' => '1',
                'alert_channel_discord' => '0',
                'alert_email' => 'eu@example.com',
                'alert_slack_webhook' => 'https://hooks.slack.com/services/T00/B00/EUHOOK',
            ])
            ->assertRedirect();

        $group->refresh();
        $this->assertTrue((bool) $group->alerts_override);
        $this->assertTrue((bool) $group->alert_channel_email);
        $this->assertTrue((bool) $group->alert_channel_slack);
        $this->assertFalse((bool) $group->alert_channel_discord);
        $this->assertSame('eu@example.com', $group->alert_email);
        $this->assertSame('https://hooks.slack.com/services/T00/B00/EUHOOK', $group->alert_slack_webhook);
    }

    public function test_ungrouped_server_still_uses_account_channels(): void
    {
        $user = User::factory()->create([
            'alert_email' => 'ops@example.com',
            'alert_channel_email' => true,
            'infra_email_enabled' => true,
        ]);
        $server = Server::query()->create([
            'user_id' => $user->id,
            'team_id' => null,
            'name' => 'solo',
            'host' => '192.0.2.82',
            'port' => 22,
            'ssh_user' => 'root',
            'ssh_private_key' => 'FAKEKEY',
        ]);

        $channels = app(AlertChannels::class);
        $this->assertTrue($channels->wantsEmail($user, $server));
        $this->assertSame('ops@example.com', $channels->alertEmail($user, $server));

        Mail::fake();
        app(AlertEmailDigest::class)->sendCritical(
            $user,
            'test',
            'Test',
            'Body',
            null,
            $server,
        );
        Mail::assertSent(SimpleAlertMail::class, fn (SimpleAlertMail $m) => $m->hasTo('ops@example.com'));
    }
}
