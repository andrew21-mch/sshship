<?php

namespace App\Services;

use App\Models\ServerMetric;
use Illuminate\Support\Facades\Log;

class ServerMetricRetention
{
    public function rawRetentionHours(): int
    {
        $hours = (int) config('stackpilot.metrics.raw_retention_hours', 24);

        return max(1, min(24 * 90, $hours));
    }

    public function pruneBatchSize(): int
    {
        $size = (int) config('stackpilot.metrics.prune_batch_size', 5000);

        return max(500, min(50000, $size));
    }

    /**
     * Delete raw metric samples older than the configured retention window.
     * Rollups retain longer history; this only trims server_metrics rows.
     */
    public function pruneExpiredRaw(): int
    {
        $cutoff = now()->subHours($this->rawRetentionHours());
        $batch = $this->pruneBatchSize();
        $total = 0;

        do {
            $deleted = ServerMetric::query()
                ->where('recorded_at', '<', $cutoff)
                ->limit($batch)
                ->delete();
            $total += $deleted;
        } while ($deleted >= $batch);

        if ($total > 0) {
            Log::info('Pruned expired server_metrics rows', [
                'deleted' => $total,
                'retention_hours' => $this->rawRetentionHours(),
                'cutoff' => $cutoff->toIso8601String(),
            ]);
        }

        return $total;
    }
}
