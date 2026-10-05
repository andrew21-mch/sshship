<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\TeamAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerCreateAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_personal_workspace_can_open_create_page(): void
    {
        $user = User::factory()->create([
            'plan' => 'starter',
            'current_team_id' => null,
        ]);

        $this->actingAs($user)
            ->get(route('servers.create'))
            ->assertOk();
    }

    public function test_stale_current_team_is_cleared_and_create_works(): void
    {
        $user = User::factory()->create(['plan' => 'starter']);
        $orphanOwner = User::factory()->create();
        $team = Team::query()->create([
            'owner_id' => $orphanOwner->id,
            'name' => 'Gone',
            'slug' => 'gone-'.uniqid(),
        ]);
        // Pointer set, but user was never accepted as a member → role null
        $user->forceFill(['current_team_id' => $team->id])->save();
        $this->assertNull($user->fresh()->roleInTeam($team));

        $this->actingAs($user)
            ->get(route('servers.create'))
            ->assertOk();

        $this->assertNull($user->fresh()->current_team_id);
    }

    public function test_team_viewer_cannot_open_create_page(): void
    {
        $owner = User::factory()->create(['plan' => 'pro']);
        $viewer = User::factory()->create(['plan' => 'starter']);
        $team = Team::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Ops',
            'slug' => 'ops-'.uniqid(),
        ]);
        TeamMember::query()->create([
            'team_id' => $team->id,
            'user_id' => $viewer->id,
            'role' => TeamMember::ROLE_VIEWER,
            'accepted_at' => now(),
        ]);
        $viewer->forceFill(['current_team_id' => $team->id])->save();

        $this->actingAs($viewer)
            ->get(route('servers.create'))
            ->assertRedirect(route('servers.index'));
    }

    public function test_team_owner_can_open_create_page(): void
    {
        $owner = User::factory()->create(['plan' => 'pro']);
        $team = Team::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Ops',
            'slug' => 'ops-'.uniqid(),
        ]);
        $owner->forceFill(['current_team_id' => $team->id])->save();

        $this->actingAs($owner)
            ->get(route('servers.create'))
            ->assertOk();
    }

    public function test_active_workspace_role_clears_stale_pointer(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $team = Team::query()->create([
            'owner_id' => $other->id,
            'name' => 'Other',
            'slug' => 'other-'.uniqid(),
        ]);
        $user->forceFill(['current_team_id' => $team->id])->save();

        $role = TeamAccess::for($user)->activeWorkspaceRole();
        $this->assertNull($role);
        $this->assertNull($user->fresh()->current_team_id);
    }
}
