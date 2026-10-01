<?php

namespace Tests\Feature;

use App\Models\OnCallEscalation;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\TeamOnCallSetting;
use App\Models\User;
use App\Services\AlertEmailDigest;
use App\Services\CriticalOutbound;
use App\Services\OnCall\OnCallAlertRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CriticalDeliveryAndAckTest extends TestCase
{
    use RefreshDatabase;

    public function test_alert_delivery_persists_pagerduty_and_webhook(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['read']);

        $this->putJson('/api/v1/monitoring/alert-delivery', [
            'alert_channel_pagerduty' => true,
            'alert_pagerduty_routing_key' => 'r0utingkey1234567890',
            'alert_channel_webhook' => true,
            'alert_outbound_webhook' => 'https://hooks.example.com/stackpilot',
            'alert_critical_min_severity' => 'warning',
        ])->assertOk()
            ->assertJsonPath('delivery.alert_channel_pagerduty', true)
            ->assertJsonPath('delivery.has_pagerduty_key', true)
            ->assertJsonPath('delivery.alert_critical_min_severity', 'warning');
    }

    public function test_critical_outbound_posts_pagerduty_and_webhook(): void
    {
        Http::fake([
            'events.pagerduty.com/*' => Http::response(['status' => 'success'], 202),
            'hooks.example.com/*' => Http::response(['ok' => true], 200),
        ]);

        $user = User::factory()->create([
            'alert_channel_pagerduty' => true,
            'alert_pagerduty_routing_key' => 'r0utingkey1234567890',
            'alert_channel_webhook' => true,
            'alert_outbound_webhook' => 'https://hooks.example.com/stackpilot',
            'alert_critical_min_severity' => 'critical',
        ]);

        app(CriticalOutbound::class)->trigger(
            $user,
            'Disk full',
            'Root filesystem at 98%',
            null,
            ['dedupe_key' => 'disk-1', 'severity' => 'critical'],
        );

        Http::assertSent(fn ($req) => str_contains($req->url(), 'pagerduty.com'));
        Http::assertSent(fn ($req) => str_contains($req->url(), 'hooks.example.com')
            && ($req['action'] ?? null) === 'trigger'
            && ($req['severity'] ?? null) === 'critical');
    }

    public function test_ack_stops_escalation(): void
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $backup = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Ops',
            'slug' => 'ops-ack',
            'plan' => 'pro',
        ]);
        foreach ([$owner, $backup] as $i => $u) {
            TeamMember::query()->create([
                'team_id' => $team->id,
                'user_id' => $u->id,
                'role' => $i === 0 ? TeamMember::ROLE_OWNER : TeamMember::ROLE_ADMIN,
                'accepted_at' => now(),
            ]);
        }
        $owner->forceFill(['current_team_id' => $team->id])->save();

        TeamOnCallSetting::query()->create([
            'team_id' => $team->id,
            'enabled' => true,
            'primary_user_id' => $owner->id,
            'backup_user_id' => $backup->id,
            'timezone' => 'UTC',
            'escalation_minutes' => 5,
            'notify_channels' => ['email'],
        ]);

        $router = app(OnCallAlertRouter::class);
        $digest = app(AlertEmailDigest::class);
        $router->deliverCritical(
            $team->id,
            $owner,
            OnCallEscalation::SOURCE_UPTIME,
            42,
            'Down',
            'Check failed',
            null,
            'Down',
            'Down',
            'uptime.test',
            null,
            $digest,
        );

        $esc = OnCallEscalation::query()->first();
        $this->assertNotNull($esc);

        Sanctum::actingAs($owner, ['read']);
        $this->postJson('/api/v1/monitoring/on-call/escalations/'.$esc->id.'/ack')
            ->assertOk()
            ->assertJsonPath('escalation.acknowledged_by_user_id', $owner->id);

        $esc->refresh();
        $esc->forceFill(['primary_notified_at' => now()->subMinutes(30)])->save();
        $this->assertFalse($esc->dueForBackupEscalation());
        $this->assertSame(0, $router->escalateDue($digest));
    }
}
