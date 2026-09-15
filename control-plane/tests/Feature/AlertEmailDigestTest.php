<?php

namespace Tests\Feature;

use App\Mail\InfraDigestMail;
use App\Mail\SimpleAlertMail;
use App\Models\User;
use App\Services\AlertEmailDigest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AlertEmailDigestTest extends TestCase
{
    use RefreshDatabase;

    public function test_queues_from_multiple_servers_into_one_digest_email(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'owner@example.com',
            'infra_email_enabled' => true,
            'infra_email_digest_minutes' => 1,
        ]);

        $digest = app(AlertEmailDigest::class);
        $digest->queue($user->id, $user->alertEmail(), 'Alpha', 'metric', ['CPU above 80%']);
        $digest->queue($user->id, $user->alertEmail(), 'Beta', 'docker', ['- `web`: **restarting**']);
        $digest->flush();

        Mail::assertSent(InfraDigestMail::class, function (InfraDigestMail $mail) use ($user): bool {
            return $mail->hasTo($user->email)
                && count($mail->items) === 2;
        });
        Mail::assertNotSent(SimpleAlertMail::class);
    }

    public function test_critical_alerts_send_immediately(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'owner@example.com',
            'alert_email' => 'ops@example.com',
        ]);

        app(AlertEmailDigest::class)->sendCritical(
            $user,
            '🚨 Critical: Alpha unreachable',
            'Critical: Alpha unreachable',
            'Could not reach Alpha.',
            url('/servers/1'),
        );

        Mail::assertSent(SimpleAlertMail::class, function (SimpleAlertMail $mail): bool {
            return $mail->hasTo('ops@example.com')
                && str_contains($mail->subjectLine, 'Critical: Alpha unreachable');
        });
        Mail::assertNotSent(InfraDigestMail::class);
    }
}
