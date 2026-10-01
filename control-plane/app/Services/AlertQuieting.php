<?php

namespace App\Services;

use App\Models\AlertGroup;
use App\Models\AlertMuteWindow;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Mute/snooze windows + fingerprint grouping so critical noise collapses.
 */
final class AlertQuieting
{
    /** Minutes between re-notifies for the same fingerprint while still open. */
    public int $groupNotifyMinutes = 30;

    public function isMuted(?int $teamId, ?User $user, string $sourceType): bool
    {
        if ($user?->alert_mute_until && $user->alert_mute_until->isFuture()) {
            return true;
        }

        $now = now();
        $windows = AlertMuteWindow::query()
            ->where(function ($q) use ($teamId, $user) {
                if ($teamId) {
                    $q->orWhere('team_id', $teamId);
                }
                if ($user) {
                    $q->orWhere('user_id', $user->id);
                }
            })
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->get();

        foreach ($windows as $window) {
            if ($window->covers($sourceType)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Record occurrence. Returns false when delivery should be suppressed (grouped/quiet).
     */
    public function shouldNotify(
        ?int $teamId,
        ?User $user,
        string $sourceType,
        int $sourceId,
        string $title,
    ): bool {
        if ($this->isMuted($teamId, $user, $sourceType)) {
            Log::debug('Alert suppressed by mute window', [
                'team_id' => $teamId,
                'user_id' => $user?->id,
                'source_type' => $sourceType,
            ]);

            return false;
        }

        $fingerprint = $this->fingerprint($teamId, $user, $sourceType, $sourceId);

        $group = AlertGroup::query()
            ->when($teamId, fn ($q) => $q->where('team_id', $teamId), fn ($q) => $q->whereNull('team_id')->where('user_id', $user?->id))
            ->where('fingerprint', $fingerprint)
            ->first();

        $now = now();

        if (! $group) {
            AlertGroup::query()->create([
                'team_id' => $teamId,
                'user_id' => $user?->id,
                'fingerprint' => $fingerprint,
                'title' => $title,
                'source_type' => $sourceType,
                'occurrence_count' => 1,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
                'last_notified_at' => $now,
                'resolved_at' => null,
            ]);

            return true;
        }

        $group->forceFill([
            'occurrence_count' => (int) $group->occurrence_count + 1,
            'last_seen_at' => $now,
            'title' => $title,
            'resolved_at' => null,
        ])->save();

        if ($group->last_notified_at
            && $group->last_notified_at->copy()->addMinutes($this->groupNotifyMinutes)->isFuture()) {
            return false;
        }

        $group->forceFill(['last_notified_at' => $now])->save();

        return true;
    }

    public function resolveGroup(?int $teamId, ?User $user, string $sourceType, int $sourceId, string $title = ''): void
    {
        $fingerprint = $this->fingerprint($teamId, $user, $sourceType, $sourceId);

        AlertGroup::query()
            ->when($teamId, fn ($q) => $q->where('team_id', $teamId), fn ($q) => $q->whereNull('team_id')->where('user_id', $user?->id))
            ->where('fingerprint', $fingerprint)
            ->whereNull('resolved_at')
            ->update(['resolved_at' => now()]);
    }

    private function fingerprint(?int $teamId, ?User $user, string $sourceType, int $sourceId): string
    {
        return hash('sha256', implode('|', [
            (string) $teamId,
            (string) ($user?->id ?? 0),
            $sourceType,
            (string) $sourceId,
        ]));
    }
}
