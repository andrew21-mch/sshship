<?php

namespace Tests\Feature;

use App\Mail\SimpleAlertMail;
use App\Models\User;
use App\Models\UptimeCheck;
use App\Services\Uptime\UptimeCheckRunner;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AlertEmailPreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_can_set_alert_email(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $user = User::factory()->create([
            'email' => 'account@example.com',
            'alert_email' => null,
        ]);

        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'alert_email' => 'ops@example.com',
                'infra_email_enabled' => '1',
                'infra_email_digest_minutes' => 30,
                'weekly_report_email_enabled' => '1',
                'login_alert_email_enabled' => '1',
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertSame('ops@example.com', $user->alert_email);
        $this->assertSame('ops@example.com', $user->alertEmail());
    }

    public function test_blank_alert_email_falls_back_to_account_email(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $user = User::factory()->create([
            'email' => 'account@example.com',
            'alert_email' => 'ops@example.com',
        ]);

        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'alert_email' => '',
                'infra_email_enabled' => '1',
                'infra_email_digest_minutes' => 30,
                'weekly_report_email_enabled' => '1',
                'login_alert_email_enabled' => '1',
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertNull($user->alert_email);
        $this->assertSame('account@example.com', $user->alertEmail());
    }

    public function test_uptime_alert_uses_custom_alert_email(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'account@example.com',
            'alert_email' => 'ops@example.com',
        ]);
        $check = UptimeCheck::query()->create([
            'user_id' => $user->id,
            'name' => 'API health',
            'enabled' => true,
            'type' => UptimeCheck::TYPE_HTTP,
            'url' => 'https://example.com/health',
            'expected_status' => 200,
            'interval_seconds' => 60,
            'timeout_seconds' => 5,
            'failure_threshold' => 1,
            'recovery_threshold' => 1,
        ]);

        $this->mock(UptimeCheckRunner::class, function ($mock): void {
            $mock->shouldReceive('probe')->once()->andReturn([
                'status' => 'down',
                'latency_ms' => 12,
                'http_status' => 503,
                'error' => 'Service Unavailable',
            ]);
        });

        Artisan::call('uptime:check', ['--check' => $check->id]);

        Mail::assertSent(SimpleAlertMail::class, function (SimpleAlertMail $mail): bool {
            return $mail->hasTo('ops@example.com')
                && ! $mail->hasTo('account@example.com');
        });
    }
}
