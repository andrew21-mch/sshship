<?php

namespace App\Services\OnCall;

use App\Models\OnCallOverride;
use App\Models\OnCallRotation;
use App\Models\TeamOnCallSetting;
use App\Models\User;
use Carbon\Carbon;

/**
 * Resolve active on-call assignees: override → weekly rotation → static primary.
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

        if (! $setting) {
            return null;
        }

        // Rotation-only teams may omit static primary.
        if (! $setting->primary_user_id && ! $setting->active_rotation_id) {
            return null;
        }

        return $setting;
    }

    public function primary(?int $teamId, User $fallback): User
    {
        $setting = $this->settingForTeam($teamId);
        if (! $setting || ! $teamId) {
            return $fallback;
        }

        $override = $this->activeOverride($teamId);
        if ($override) {
            $user = $override->user ?: User::query()->find($override->user_id);
            if ($user instanceof User) {
                return $user;
            }
        }

        if ($setting->active_rotation_id) {
            $fromRotation = $this->currentFromRotation($setting);
            if ($fromRotation) {
                return $fromRotation;
            }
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

        $backup = $setting->relationLoaded('backupUser') && $setting->backupUser
            ? $setting->backupUser
            : User::query()->find($setting->backup_user_id);

        if (! $backup instanceof User) {
            return null;
        }

        if ($teamId) {
            $override = $this->activeOverride($teamId);
            if ($override && (int) $override->user_id === (int) $backup->id) {
                return null;
            }

            if ($setting->active_rotation_id) {
                $current = $this->currentFromRotation($setting);
                if ($current && (int) $current->id === (int) $backup->id) {
                    return null;
                }
            } elseif ($setting->primary_user_id && (int) $setting->primary_user_id === (int) $backup->id) {
                return null;
            }
        }

        return $backup;
    }

    public function activeOverride(int $teamId): ?OnCallOverride
    {
        return OnCallOverride::query()
            ->where('team_id', $teamId)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->orderByDesc('starts_at')
            ->first();
    }

    public function currentFromRotation(TeamOnCallSetting $setting): ?User
    {
        $rotation = OnCallRotation::query()
            ->with(['members' => fn ($q) => $q->orderBy('position')])
            ->where('id', $setting->active_rotation_id)
            ->where('team_id', $setting->team_id)
            ->where('enabled', true)
            ->first();

        if (! $rotation) {
            return null;
        }

        $members = $rotation->members;
        if ($members->isEmpty()) {
            return null;
        }

        $tz = $rotation->timezone ?: ($setting->timezone ?: 'UTC');
        $now = Carbon::now($tz);
        $anchor = $rotation->anchor_at
            ? Carbon::parse($rotation->anchor_at, $tz)
            : $this->defaultAnchor($rotation, $tz);

        $periodDays = max(1, (int) $rotation->rotation_days);
        $elapsedDays = max(0, (int) $anchor->diffInDays($now, false));
        $slot = intdiv($elapsedDays, $periodDays) % $members->count();
        if ($slot < 0) {
            $slot = ($slot % $members->count() + $members->count()) % $members->count();
        }

        $member = $members->values()->get($slot);
        if (! $member) {
            return null;
        }

        return $member->user ?: User::query()->find($member->user_id);
    }

    private function defaultAnchor(OnCallRotation $rotation, string $tz): Carbon
    {
        $handoff = preg_match('/^\d{1,2}:\d{2}$/', (string) $rotation->handoff_time)
            ? $rotation->handoff_time
            : '09:00';
        [$h, $m] = array_map('intval', explode(':', $handoff));
        $weekday = max(1, min(7, (int) $rotation->handoff_weekday));

        $anchor = Carbon::now($tz)->startOfWeek(Carbon::MONDAY)->addDays($weekday - 1)->setTime($h, $m, 0);
        if ($anchor->isFuture()) {
            $anchor->subWeek();
        }

        return $anchor;
    }
}
