<?php

namespace App\Services;

use App\Models\Server;
use App\Models\ServerAlertRule;

class DefaultServerCriticalAlerts
{
    /**
     * Critical defaults seeded for every monitored server.
     *
     * @return list<array{metric:string, operator:string, threshold:int, cooldown_minutes:int}>
     */
    public static function definitions(): array
    {
        return [
            ['metric' => 'cpu',  'operator' => 'gt', 'threshold' => 90, 'cooldown_minutes' => 15],
            ['metric' => 'ram',  'operator' => 'gt', 'threshold' => 90, 'cooldown_minutes' => 15],
            ['metric' => 'disk', 'operator' => 'gt', 'threshold' => 90, 'cooldown_minutes' => 60],
        ];
    }

    /**
     * Ensure critical CPU/RAM/disk rules exist (idempotent).
     */
    public function ensureFor(Server $server): void
    {
        foreach (self::definitions() as $def) {
            $exists = ServerAlertRule::query()
                ->where('server_id', $server->id)
                ->where('metric', $def['metric'])
                ->where('operator', $def['operator'])
                ->where(function ($q) use ($def) {
                    $q->where('threshold', $def['threshold'])
                        ->orWhere('threshold_value', $def['threshold']);
                })
                ->exists();

            if ($exists) {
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
                'window_minutes' => 1,
                'breach_count' => 1,
                'notify_email' => true,
                'notify_slack' => false,
                'notify_discord' => false,
                'notify_recovery' => true,
                'enabled' => true,
                'cooldown_minutes' => $def['cooldown_minutes'],
            ]);
        }
    }
}
