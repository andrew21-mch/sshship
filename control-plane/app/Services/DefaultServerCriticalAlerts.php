<?php

namespace App\Services;

use App\Models\Server;
use App\Models\ServerAlertRule;

class DefaultServerCriticalAlerts
{
    /**
     * Critical defaults seeded for every monitored server.
     *
     * CPU/RAM use a multi-sample window so brief spikes do not page, and a
     * 60-minute cooldown so a sustained issue does not re-notify like spam.
     *
     * @return list<array{
     *     metric:string,
     *     operator:string,
     *     threshold:int,
     *     cooldown_minutes:int,
     *     window_minutes:int,
     *     breach_count:int
     * }>
     */
    public static function definitions(): array
    {
        return [
            [
                'metric' => 'cpu',
                'operator' => 'gt',
                'threshold' => 90,
                'cooldown_minutes' => 60,
                'window_minutes' => 5,
                'breach_count' => 3,
            ],
            [
                'metric' => 'ram',
                'operator' => 'gt',
                'threshold' => 90,
                'cooldown_minutes' => 60,
                'window_minutes' => 5,
                'breach_count' => 3,
            ],
            [
                'metric' => 'disk',
                'operator' => 'gt',
                'threshold' => 90,
                'cooldown_minutes' => 60,
                'window_minutes' => 5,
                'breach_count' => 2,
            ],
        ];
    }

    /**
     * Ensure critical CPU/RAM/disk rules exist (idempotent).
     * Also upgrades older noisy seeded defaults (1-sample / 15m cooldown).
     */
    public function ensureFor(Server $server): void
    {
        foreach (self::definitions() as $def) {
            $rule = ServerAlertRule::query()
                ->where('server_id', $server->id)
                ->where('metric', $def['metric'])
                ->where('operator', $def['operator'])
                ->where(function ($q) use ($def) {
                    $q->where('threshold', $def['threshold'])
                        ->orWhere('threshold_value', $def['threshold']);
                })
                ->first();

            if ($rule) {
                $this->upgradeNoisyDefault($rule, $def);
                $this->ensureCriticalNotifyChannels($rule);

                continue;
            }

            ServerAlertRule::query()->create([
                'server_id' => $server->id,
                'metric' => $def['metric'],
                'operator' => $def['operator'],
                'threshold' => $def['threshold'],
                'threshold_value' => $def['threshold'],
                'threshold_unit' => '%',
                'kind' => 'threshold',
                'window_minutes' => $def['window_minutes'],
                'breach_count' => $def['breach_count'],
                'notify_email' => true,
                'notify_slack' => false,
                'notify_discord' => false,
                'notify_recovery' => true,
                'enabled' => true,
                'cooldown_minutes' => $def['cooldown_minutes'],
            ]);
        }

        // Rules with every channel off never email — turn email back on so monitoring works.
        ServerAlertRule::query()
            ->where('server_id', $server->id)
            ->where('enabled', true)
            ->where('notify_email', false)
            ->where('notify_slack', false)
            ->where('notify_discord', false)
            ->update(['notify_email' => true]);
    }

    /**
     * Critical seeded rules must keep email on (and recovery notify).
     */
    private function ensureCriticalNotifyChannels(ServerAlertRule $rule): void
    {
        $updates = [];
        if (! $rule->notify_email) {
            $updates['notify_email'] = true;
        }
        if (! $rule->notify_recovery) {
            $updates['notify_recovery'] = true;
        }
        if ($updates !== []) {
            $rule->forceFill($updates)->save();
        }
    }

    /**
     * Quiet previously seeded critical rules that fired on a single sample
     * every 15 minutes. Leave intentionally customized rules alone.
     *
     * @param  array{cooldown_minutes:int, window_minutes:int, breach_count:int}  $def
     */
    private function upgradeNoisyDefault(ServerAlertRule $rule, array $def): void
    {
        $window = (int) ($rule->window_minutes ?: 1);
        $breaches = (int) ($rule->breach_count ?: 1);
        $cooldown = (int) ($rule->cooldown_minutes ?: 60);

        $looksLikeOldSeed =
            $window <= 1
            && $breaches <= 1
            && $cooldown <= 15;

        if (! $looksLikeOldSeed) {
            return;
        }

        $rule->forceFill([
            'window_minutes' => $def['window_minutes'],
            'breach_count' => $def['breach_count'],
            'cooldown_minutes' => $def['cooldown_minutes'],
        ])->save();
    }
}
