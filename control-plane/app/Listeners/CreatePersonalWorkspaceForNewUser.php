<?php

namespace App\Listeners;

use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Str;

class CreatePersonalWorkspaceForNewUser
{
    public function handle(Registered $event): void
    {
        /** @var User $user */
        $user = $event->user;

        if (Team::where('owner_id', $user->id)->exists()) {
            return;
        }

        $team = Team::create([
            'owner_id' => $user->id,
            'name'     => $user->name . "'s workspace",
            'slug'     => Str::slug('workspace-' . $user->id . '-' . Str::lower(Str::random(8))),
        ]);

        TeamMember::create([
            'team_id'     => $team->id,
            'user_id'     => $user->id,
            'role'        => TeamMember::ROLE_OWNER,
            'accepted_at' => now(),
        ]);

        $user->update(['current_team_id' => $team->id]);
    }
}
    