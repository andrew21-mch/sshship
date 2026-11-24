<?php

namespace Tests\Feature;

use App\Mail\SimpleAlertMail;
use App\Models\InAppNotification;
use App\Models\OnCallEscalation;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\TeamOnCallSetting;
use App\Models\User;
use App\Services\AlertEmailDigest;
use App\Services\OnCall\OnCallAlertRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OnCallAlertRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_critical_routes_to_primary_and_opens_escalation(): void
    {
        Mail::fake();
        [$owner, $primary, $backup, $team] = $this->teamWithOnCall();

        $digest = app(AlertEmailDigest::class);
        app(OnCallAlertRouter::class)->deliverCritical(
            $team->id,
            $owner,
            OnCallEscalation::SOURCE_UPTIME,
            99,
            'Down: API',
            'Uptime check API is down.',
            url('/uptime'),
            '🚨 Down: API',
            "🚨 Down: API\nUptime check API is down.",
            'uptime.99',
            null,
            $digest,
        );

        $this->assertDatabaseHas('on_call_escalations', [
            'team_id' => $team->id,
            'source_type' => OnCallEscalation::SOURCE_UPTIME,
            'source_id' => 99,
            'primary_user_id' => $primary->id,
            'backup_user_id' => $backup->id,
            'resolved_at' => null,
        ]);

        $this->assertTrue(
            InAppNotification::query()->where('user_id', $primary->id)->where('title', 'Down: API')->exists()
        );
        $this->assertTrue(
            InAppNotification::query()->where('user_id', $owner->id)->where('title', 'Down: API')->exists()
        );

        Mail::assertSent(SimpleAlertMail::class, function (SimpleAlertMail $mail) use ($primary) {
            return $mail->hasTo($primary->alertEmail() ?? $primary->email);
        });
    }

    public function test_escalate_command_notifies_backup_after_delay(): void
    {
        Mail::fake();
        [$owner, $primary, $backup, $team] = $this->teamWithOnCall(escalationMinutes: 5);

        OnCallEscalation::query()->create([
            'team_id' => $team->id,
            'source_type' => OnCallEscalation::SOURCE_UPTIME,
            'source_id' => 42,
            'primary_user_id' => $primary->id,
            'backup_user_id' => $backup->id,
            'escalation_minutes' => 5,
            'notify_channels' => ['email'],
            'title' => 'Down: API',
            'body' => 'Still down',
            'link' => url('/uptime'),
            'chat_context' => 'uptime.42',
            'primary_notified_at' => now()->subMinutes(6),
        ]);

        Artisan::call('on-call:escalate');

        $row = OnCallEscalation::query()->where('source_id', 42)->first();
        $this->assertNotNull($row?->backup_notified_at);
        $this->assertTrue(
            InAppNotification::query()
                ->where('user_id', $backup->id)
                ->where('title', 'No one acknowledged: Down: API')
                ->exists()
        );
        Mail::assertSent(SimpleAlertMail::class, function (SimpleAlertMail $mail) use ($backup) {
            return $mail->hasTo($backup->alertEmail() ?? $backup->email)
                && str_contains($mail->subjectLine, 'No one acknowledged');
        });
    }

    public function test_recovery_resolves_escalation(): void
    {
        Mail::fake();
        [$owner, $primary, $backup, $team] = $this->teamWithOnCall();

        OnCallEscalation::query()->create([
            'team_id' => $team->id,
            'source_type' => OnCallEscalation::SOURCE_UPTIME,
            'source_id' => 7,
            'primary_user_id' => $primary->id,
            'backup_user_id' => $backup->id,
            'escalation_minutes' => 15,
            'notify_channels' => ['email'],
            'title' => 'Down: API',
            'body' => 'down',
            'primary_notified_at' => now()->subMinutes(2),
        ]);

        $digest = app(AlertEmailDigest::class);
        app(OnCallAlertRouter::class)->deliverRecovery(
            $team->id,
            $owner,
            OnCallEscalation::SOURCE_UPTIME,
            7,
            'Recovered: API',
            'Back up',
            url('/uptime'),
            '✅ Recovered: API',
            "✅ Recovered: API\nBack up",
            'uptime.7.recovery',
            null,
            $digest,
            'API',
            'uptime',
        );

        $this->assertNotNull(
            OnCallEscalation::query()->where('source_id', 7)->value('resolved_at')
        );
    }

    public function test_personal_workspace_falls_back_to_owner(): void
    {
        Mail::fake();
        $owner = User::factory()->create([
            'alert_channel_email' => true,
            'infra_email_enabled' => true,
        ]);

        $digest = app(AlertEmailDigest::class);
        app(OnCallAlertRouter::class)->deliverCritical(
            null,
            $owner,
            OnCallEscalation::SOURCE_SERVER_UNREACHABLE,
            1,
            'Critical: box unreachable',
            'Cannot reach box',
            url('/servers/1'),
            '🚨 Critical: box unreachable',
            "🚨 Critical: box unreachable\nCannot reach box",
            'server.unreachable.1',
            null,
            $digest,
        );

        $this->assertSame(0, OnCallEscalation::query()->count());
        $this->assertTrue(
            InAppNotification::query()->where('user_id', $owner->id)->exists()
        );
        Mail::assertSent(SimpleAlertMail::class);
    }

    /**
     * @return array{0: User, 1: User, 2: User, 3: Team}
     */
    private function teamWithOnCall(int $escalationMinutes = 15): array
    {
        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'alert_channel_email' => true,
            'infra_email_enabled' => true,
        ]);
        $primary = User::factory()->create([
            'email_verified_at' => now(),
            'alert_channel_email' => true,
            'infra_email_enabled' => true,
            'alert_email' => 'primary-oncall@example.com',
        ]);
        $backup = User::factory()->create([
            'email_verified_at' => now(),
            'alert_channel_email' => true,
            'infra_email_enabled' => true,
            'alert_email' => 'backup-oncall@example.com',
        ]);

        $team = Team::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Ops',
            'slug' => 'ops-oncall-'.uniqid(),
            'plan' => 'pro',
        ]);

        foreach ([[$owner, TeamMember::ROLE_OWNER], [$primary, TeamMember::ROLE_ADMIN], [$backup, TeamMember::ROLE_DEVELOPER]] as [$user, $role]) {
            TeamMember::query()->create([
                'team_id' => $team->id,
                'user_id' => $user->id,
                'role' => $role,
                'accepted_at' => now(),
            ]);
        }

        TeamOnCallSetting::query()->create([
            'team_id' => $team->id,
            'enabled' => true,
            'primary_user_id' => $primary->id,
            'backup_user_id' => $backup->id,
            'timezone' => 'UTC',
            'escalation_minutes' => $escalationMinutes,
            'notify_channels' => ['email'],
        ]);

        $owner->update(['current_team_id' => $team->id]);

        return [$owner, $primary, $backup, $team];
    }
}
