<?php

namespace Tests\Feature\Api;

use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AlertDeliveryAndOnCallTest extends TestCase
{
    use RefreshDatabase;

    public function test_alert_delivery_get_and_update(): void
    {
        $user = User::factory()->create([
            'alert_email' => null,
            'alert_channel_email' => true,
            'alert_channel_slack' => false,
        ]);
        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/monitoring/alert-delivery')
            ->assertOk()
            ->assertJsonPath('delivery.alert_channel_email', true);

        $this->putJson('/api/v1/monitoring/alert-delivery', [
            'alert_email' => 'ops@example.com',
            'infra_email_digest_minutes' => 45,
            'unreachable_alert_cooldown_minutes' => 120,
            'alert_channel_email' => true,
            'alert_channel_slack' => true,
            'alert_channel_discord' => false,
            'alert_slack_webhook' => 'https://hooks.slack.com/services/T00/B00/XXXXXXXX',
            'alert_discord_webhook' => null,
        ])->assertOk()
            ->assertJsonPath('delivery.alert_email', 'ops@example.com')
            ->assertJsonPath('delivery.alert_channel_slack', true)
            ->assertJsonPath('delivery.has_slack_webhook', true);

        $user->refresh();
        $this->assertSame('ops@example.com', $user->alert_email);
        $this->assertTrue((bool) $user->alert_channel_slack);
    }

    public function test_on_call_personal_workspace_reports_requires_team(): void
    {
        $user = User::factory()->create(['current_team_id' => null]);
        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/v1/monitoring/on-call')
            ->assertOk()
            ->assertJsonPath('requires_team', true)
            ->assertJsonPath('on_call', null);
    }

    public function test_on_call_team_update(): void
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $backup = User::factory()->create(['email_verified_at' => now()]);
        $team = Team::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Ops',
            'slug' => 'ops',
            'plan' => 'pro',
        ]);
        TeamMember::query()->create([
            'team_id' => $team->id,
            'user_id' => $owner->id,
            'role' => TeamMember::ROLE_OWNER,
            'accepted_at' => now(),
        ]);
        TeamMember::query()->create([
            'team_id' => $team->id,
            'user_id' => $backup->id,
            'role' => TeamMember::ROLE_ADMIN,
            'accepted_at' => now(),
        ]);
        $owner->update(['current_team_id' => $team->id]);

        Sanctum::actingAs($owner, ['admin']);

        $this->getJson('/api/v1/monitoring/on-call')
            ->assertOk()
            ->assertJsonPath('requires_team', false)
            ->assertJsonCount(2, 'members');

        $this->putJson('/api/v1/monitoring/on-call', [
            'enabled' => true,
            'primary_user_id' => $owner->id,
            'backup_user_id' => $backup->id,
            'timezone' => 'Europe/London',
            'escalation_minutes' => 20,
            'notify_channels' => ['email', 'slack'],
        ])->assertOk()
            ->assertJsonPath('on_call.enabled', true)
            ->assertJsonPath('on_call.primary_user_id', $owner->id)
            ->assertJsonPath('on_call.backup_user_id', $backup->id)
            ->assertJsonPath('on_call.escalation_minutes', 20);

        $this->assertDatabaseHas('team_on_call_settings', [
            'team_id' => $team->id,
            'enabled' => 1,
            'primary_user_id' => $owner->id,
        ]);
    }
}
