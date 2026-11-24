<?php

namespace Tests\Feature;

use App\Mail\SimpleAlertMail;
use App\Models\BillingPayment;
use App\Models\InAppNotification;
use App\Models\Team;
use App\Models\User;
use App\Services\CriticalOutbound;
use App\Services\Messaging\SmsGateway;
use App\Services\Messaging\TelegramBot;
use App\Services\Messaging\WhatsAppSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChatChannelsAndRenewalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        config([
            'services.africastalking.username' => 'sshship',
            'services.africastalking.api_key' => 'at-key',
            'services.whatsapp.token' => 'wa-token',
            'services.whatsapp.phone_number_id' => '12345',
            'services.telegram.bot_token' => 'tg-token',
            'services.telegram.bot_username' => 'sshship_bot',
            'services.telegram.webhook_secret' => 'tg-secret',
        ]);
        Http::fake([
            'api.africastalking.com/*' => Http::response(['SMSMessageData' => ['Message' => 'Sent to 1/1', 'Recipients' => [['statusCode' => 101, 'status' => 'Success']]]], 201),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]]),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => []]),
        ]);
    }

    public function test_africas_talking_is_preferred_and_accepts_201(): void
    {
        config(['services.twilio.sid' => 'x', 'services.twilio.token' => 'y', 'services.twilio.from' => '+1']);
        $sms = app(SmsGateway::class);

        $this->assertSame('africastalking', $sms->provider());
        $this->assertTrue($sms->send('237680000000', 'hello'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.africastalking.com/version1/messaging')
            && $r->hasHeader('apiKey', 'at-key')
            && $r['to'] === '+237680000000'
            && $r['username'] === 'sshship');
    }

    public function test_whatsapp_template_params_are_single_line(): void
    {
        $this->assertTrue(app(WhatsAppSender::class)->sendAlert('+237680000000', "Disk\nfull", "line1\n\tline2     spaced"));
        Http::assertSent(function ($r) {
            if (! str_contains($r->url(), 'graph.facebook.com')) {
                return false;
            }
            $params = $r['template']['components'][0]['parameters'];

            return $r['to'] === '237680000000'
                && $r['template']['name'] === 'sshship_alert'
                && $params[0]['text'] === 'Disk full'
                && $params[1]['text'] === 'line1 line2 spaced';
        });
    }

    public function test_telegram_one_tap_linking_and_stop(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $url = app(TelegramBot::class)->connectUrl($user);
        $this->assertStringStartsWith('https://t.me/sshship_bot?start=', $url);
        $token = Str::after($url, 'start=');

        // Wrong secret is rejected.
        $this->postJson('/webhooks/telegram', ['message' => ['chat' => ['id' => 99], 'text' => "/start {$token}"]])
            ->assertStatus(401);

        $this->postJson('/webhooks/telegram',
            ['message' => ['chat' => ['id' => 99], 'text' => "/start {$token}"]],
            ['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret'],
        )->assertOk();

        $user->refresh();
        $this->assertSame('99', $user->telegram_chat_id);
        $this->assertTrue($user->alert_channel_telegram);

        // Token is single-use.
        $this->assertSame('expired', app(TelegramBot::class)->handleUpdate(['message' => ['chat' => ['id' => 100], 'text' => "/start {$token}"]]));

        app(TelegramBot::class)->handleUpdate(['message' => ['chat' => ['id' => 99], 'text' => '/stop']]);
        $this->assertNull($user->fresh()->telegram_chat_id);
    }

    public function test_critical_alert_fans_out_to_sms_whatsapp_and_telegram(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'alert_sms_phone' => '+254712345678',
            'alert_channel_sms' => true,
            'alert_channel_whatsapp' => true,
            'alert_channel_telegram' => true,
        ]);
        $user->forceFill(['telegram_chat_id' => '555'])->save();

        app(CriticalOutbound::class)->trigger($user, 'Cannot reach prod', 'SSH failed 3 times.', null, ['severity' => 'critical', 'link' => 'https://x.test/s/1']);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'africastalking'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'graph.facebook.com'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.telegram.org') && $r['chat_id'] === '555' && str_contains($r['text'], 'Cannot reach prod'));
    }

    public function test_warning_goes_to_telegram_but_not_paid_channels(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'alert_sms_phone' => '+254712345678',
            'alert_channel_sms' => true,
            'alert_channel_whatsapp' => true,
            'alert_channel_telegram' => true,
            'alert_critical_min_severity' => 'warning',
        ]);
        $user->forceFill(['telegram_chat_id' => '555'])->save();

        app(CriticalOutbound::class)->trigger($user, 'Disk 85%', 'Getting full.', null, ['severity' => 'warning']);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.telegram.org'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'africastalking') || str_contains($r->url(), 'graph.facebook.com'));
    }

    public function test_phone_settings_normalise_local_numbers(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->put(route('monitoring.phone-chat'), [
            'phone_country' => 'CM',
            'alert_sms_phone' => '6 80 00 00 00',
            'alert_channel_sms' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame('+237680000000', $user->fresh()->alert_sms_phone);
        $this->assertTrue($user->fresh()->alert_channel_sms);
    }

    private function teamExpiringIn(int $hours, string $phone = '237670000000'): Team
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::query()->create([
            'owner_id' => $owner->id, 'name' => 'Acme', 'slug' => 'acme-'.Str::random(5),
            'plan' => 'starter', 'plan_expires_at' => now()->addHours($hours),
        ]);
        BillingPayment::query()->create([
            'team_id' => $team->id, 'user_id' => $owner->id, 'provider' => 'tranzak',
            'provider_reference' => 'ref_'.Str::random(8), 'status' => 'paid', 'currency' => 'XAF',
            'amount_cents' => 300000, 'plan_code' => 'starter', 'interval' => 'monthly',
            'payer_phone' => $phone, 'country' => 'CM', 'paid_at' => now()->subMonth(), 'plan_applied_at' => now()->subMonth(),
        ]);

        return $team;
    }

    public function test_renewal_reminder_stages_send_once_each(): void
    {
        config(['services.whatsapp.token' => null]); // force SMS fallback for the phone leg
        $team = $this->teamExpiringIn(24 * 6); // 6 days out → d7

        $this->artisan('billing:renewal-reminders')->assertSuccessful();
        $this->artisan('billing:renewal-reminders')->assertSuccessful();

        Mail::assertSent(SimpleAlertMail::class, 1);
        $this->assertSame('d7', $team->fresh()->renewal_reminder_stage);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'africastalking')); // no SMS at d7

        $this->travel(4)->days(); // now ~2 days out → d3
        $this->artisan('billing:renewal-reminders')->assertSuccessful();

        Mail::assertSent(SimpleAlertMail::class, 2);
        $this->assertSame('d3', $team->fresh()->renewal_reminder_stage);
        // Falls back to the Mobile Money number they paid with.
        Http::assertSent(fn ($r) => str_contains($r->url(), 'africastalking') && $r['to'] === '+237670000000'
            && str_contains($r['message'], '/billing/checkout/'));
        $this->assertTrue(InAppNotification::query()->where('type', 'billing.renewal')->exists());
    }

    public function test_renewing_starts_a_new_cycle_and_opt_out_is_respected(): void
    {
        $team = $this->teamExpiringIn(20); // d1
        $this->artisan('billing:renewal-reminders');
        Mail::assertSent(SimpleAlertMail::class, 1);

        // Renewed: expiry moves a month out → nothing to send now.
        $team->forceFill(['plan_expires_at' => now()->addMonth()])->save();
        $this->artisan('billing:renewal-reminders');
        Mail::assertSent(SimpleAlertMail::class, 1);

        // Opted out team near expiry gets nothing.
        $other = $this->teamExpiringIn(20, '237690000000');
        $other->forceFill(['renewal_reminders_enabled' => false])->save();
        $this->artisan('billing:renewal-reminders');
        Mail::assertSent(SimpleAlertMail::class, 1);
    }
}
