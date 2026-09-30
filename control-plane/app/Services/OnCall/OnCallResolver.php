<?php

namespace App\Services\OnCall;

use App\Models\TeamOnCallSetting;
use App\Models\User;

/**
 * Resolve active on-call assignees for a team-scoped resource.
 */
final class OnCallResolver
{
    public function settingForTeam(?int $teamId): ?TeamOnCallSetting
    {
        if (! $teamId) {
            return null;
        }

        $setting = TeamOnCallSetting::query()
            ->where('team_id', $teamId)
            ->where('enabled', true)
            ->first();

        if (! $setting || ! $setting->primary_user_id) {
            return null;
        }

        return $setting;
    }

    public function primary(?int $teamId, User $fallback): User
    {
        $setting = $this->settingForTeam($teamId);
        if (! $setting) {
            return $fallback;
        }

        $primary = $setting->primaryUser;
        if ($primary instanceof User) {
            return $primary;
        }

        $loaded = User::query()->find($setting->primary_user_id);

        return $loaded instanceof User ? $loaded : $fallback;
    }

    public function backup(?int $teamId): ?User
    {
        $setting = $this->settingForTeam($teamId);
        if (! $setting?->backup_user_id) {
            return null;
        }

        if ($setting->relationLoaded('backupUser') && $setting->backupUser) {
            return $setting->backupUser;
        }

        return User::query()->find($setting->backup_user_id);
    }
}
