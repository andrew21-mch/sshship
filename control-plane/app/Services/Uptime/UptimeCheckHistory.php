<?php

namespace App\Services\Uptime;

use App\Models\UptimeCheckResult;

class UptimeCheckHistory
{
    /** @return array{since: string, bucket_minutes: int, buckets: list<string>} */
    public function historyBucketsForCheck(int $checkId, int $hours, int $bucketMinutes): array
    {
        $since = now()->subHours($hours);
        $bucketCount = (int) ceil(($hours * 60) / $bucketMinutes);

        $buckets = array_fill(0, $bucketCount, 'unknown');

        $results = UptimeCheckResult::query()
            ->where('uptime_check_id', $checkId)
            ->where('checked_at', '>=', $since)
            ->orderBy('checked_at')
            ->get(['status', 'checked_at']);

        foreach ($results as $r) {
            $minsFromStart = $since->diffInMinutes($r->checked_at, false);
            if ($minsFromStart < 0) {
                continue;
            }
            $idx = (int) floor($minsFromStart / $bucketMinutes);
            if ($idx < 0 || $idx >= $bucketCount) {
                continue;
            }

            if ($r->status === 'down') {
                $buckets[$idx] = 'down';
            } elseif ($buckets[$idx] !== 'down') {
                $buckets[$idx] = 'up';
            }
        }

        return [
            'since' => $since->toIso8601String(),
            'bucket_minutes' => $bucketMinutes,
            'buckets' => $buckets,
        ];
    }

    /** @return array{since: string, bucket_minutes: int, buckets: list<float|null>} */
    public function latencyBucketsForCheck(int $checkId, int $hours, int $bucketMinutes): array
    {
        $since = now()->subHours($hours);
        $bucketCount = (int) ceil(($hours * 60) / $bucketMinutes);

        $sum = array_fill(0, $bucketCount, 0.0);
        $cnt = array_fill(0, $bucketCount, 0);

        $results = UptimeCheckResult::query()
            ->where('uptime_check_id', $checkId)
            ->where('checked_at', '>=', $since)
            ->whereNotNull('latency_ms')
            ->orderBy('checked_at')
            ->get(['status', 'latency_ms', 'checked_at']);

        foreach ($results as $r) {
            if (($r->status ?? null) !== 'up') {
                continue;
            }
            $minsFromStart = $since->diffInMinutes($r->checked_at, false);
            if ($minsFromStart < 0) {
                continue;
            }
            $idx = (int) floor($minsFromStart / $bucketMinutes);
            if ($idx < 0 || $idx >= $bucketCount) {
                continue;
            }

            $sum[$idx] += (float) $r->latency_ms;
            $cnt[$idx] += 1;
        }

        $buckets = [];
        for ($i = 0; $i < $bucketCount; $i++) {
            $buckets[] = $cnt[$i] > 0 ? round($sum[$i] / $cnt[$i], 1) : null;
        }

        return [
            'since' => $since->toIso8601String(),
            'bucket_minutes' => $bucketMinutes,
            'buckets' => $buckets,
        ];
    }
}
