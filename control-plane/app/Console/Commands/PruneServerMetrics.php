<?php

namespace App\Console\Commands;

use App\Services\DiskGrowthService;
use App\Services\ServerMetricRetention;
use Illuminate\Console\Command;

class PruneServerMetrics extends Command
{
    protected $signature = 'servers:prune-metrics';

    protected $description = 'Delete raw server_metrics older than the configured retention period (rollups keep longer history).';

    public function handle(ServerMetricRetention $retention, DiskGrowthService $diskGrowth): int
    {
        $deleted = $retention->pruneExpiredRaw();
        $this->info("Pruned {$deleted} expired metric row(s) (retention: {$retention->rawRetentionHours()} hour(s)).");

        $fsDeleted = $diskGrowth->pruneExpired();
        if ($fsDeleted > 0) {
            $this->info("Pruned {$fsDeleted} expired filesystem daily snapshot(s).");
        }

        return self::SUCCESS;
    }
}
