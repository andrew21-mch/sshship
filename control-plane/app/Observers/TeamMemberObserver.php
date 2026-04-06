<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\TeamMember;

class TeamMemberObserver
{
    public function created(TeamMember $member): void
    {
        if ($member->role === TeamMember::ROLE_OWNER && $member->accepted_at !== null) {
            return;
        }
        if ($member->invite_email && $member->accepted_at === null) {
            return;
        }
        AuditLog::record('team.member_added', $member, [
            'role'         => $member->role,
            'user_id'      => $member->user_id,
            'invite_email' => $member->invite_email,
        ]);
    }

    public function updated(TeamMember $member): void
    {
        if ($member->wasChanged('accepted_at') && $member->accepted_at !== null) {
            AuditLog::record('team.invite_accepted', $member, [
                'user_id' => $member->user_id,
                'role'    => $member->role,
            ]);
        }
    }

    public function deleted(TeamMember $member): void
    {
        AuditLog::record('team.member_removed', $member, [
            'user_id'      => $member->user_id,
            'invite_email' => $member->invite_email,
            'role'         => $member->role,
        ]);
    }
}
