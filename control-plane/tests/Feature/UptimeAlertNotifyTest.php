<?php

namespace Tests\Feature;

use App\Mail\InfraDigestMail;
use App\Mail\SimpleAlertMail;
use App\Models\User;
use App\Models\UptimeCheck;
use App\Models\UptimeCheckResult;
use App\Models\UptimeIncident;
use App\Services\Uptime\UptimeCheckRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class UptimeAlertNotifyTest extends TestCase
{
    use RefreshDatabase;

    public function test_opens_incident_and_emails_owner_when_check_goes_down(): void
    {
        Mail::fake();

        $user = User::factory()->create(['email' => 'owner@example.com']);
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

        $this->assertDatabaseHas('uptime_incidents', [
            'uptime_check_id' => $check->id,
            'status' => 'open',
        ]);

        Mail::assertSent(SimpleAlertMail::class, function (SimpleAlertMail $mail) use ($user): bool {
            return $mail->hasTo($user->email)
                && str_contains($mail->subjectLine, 'API health is down');
        });
    }

    public function test_emails_recovery_when_incident_resolves(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'owner@example.com',
            'infra_email_enabled' => true,
            'infra_email_digest_minutes' => 1,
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

        UptimeCheckResult::query()->create([
            'uptime_check_id' => $check->id,
            'status' => 'down',
            'latency_ms' => 10,
            'http_status' => 503,
            'error_message' => 'fail',
            'checked_at' => now()->subMinute(),
        ]);

        UptimeIncident::query()->create([
            'uptime_check_id' => $check->id,
            'status' => 'open',
            'started_at' => now()->subMinutes(5),
        ]);

        $this->mock(UptimeCheckRunner::class, function ($mock): void {
            $mock->shouldReceive('probe')->once()->andReturn([
                'status' => 'up',
                'latency_ms' => 40,
                'http_status' => 200,
                'error' => null,
            ]);
        });

        Artisan::call('uptime:check', ['--check' => $check->id]);

        $this->assertDatabaseHas('uptime_incidents', [
            'uptime_check_id' => $check->id,
            'status' => 'resolved',
        ]);

        // Recoveries are batched into the account digest (not a one-off email).
        Mail::assertSent(InfraDigestMail::class, function (InfraDigestMail $mail) use ($user): bool {
            return $mail->hasTo($user->email);
        });
        Mail::assertNotSent(SimpleAlertMail::class);
    }
}
