<?php

namespace App\Console\Commands;

use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\ServerMetricRollup;
use Illuminate\Console\Command;

class RollupServerMetrics extends Command
{
    protected $signature = 'servers:metrics-rollup';
    protected $description = 'Aggregate server_metrics into hourly/daily rollups and prune old rollups.';

    public function handle(): int
    {
        $hourStart = now()->startOfHour()->subHour();
        $hourEnd = (clone $hourStart)->addHour();

        $dayStart = now()->startOfDay()->subDay();
        $dayEnd = (clone $dayStart)->addDay();

        /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Server> $servers */
        $servers = Server::query()->select(['id'])->get();
        foreach ($servers as $server) {
            $this->rollup($server->id, 'hour', $hourStart, $hourEnd);

            // daily rollup once per day (safe to run hourly; upsert is idempotent)
            $this->rollup($server->id, 'day', $dayStart, $dayEnd);
        }

        // retention: keep hourly for 30d, daily for 365d
        ServerMetricRollup::where('granularity', 'hour')->where('period_start', '<', now()->subDays(30))->delete();
        ServerMetricRollup::where('granularity', 'day')->where('period_start', '<', now()->subDays(365))->delete();

        $this->info('Done.');
        return self::SUCCESS;
    }

    private function rollup(int $serverId, string $granularity, \Carbon\CarbonInterface $start, \Carbon\CarbonInterface $end): void
    {
        $samples = ServerMetric::query()
            ->where('server_id', $serverId)
            ->where('recorded_at', '>=', $start)
            ->where('recorded_at', '<', $end)
            ->get();

        if ($samples->isEmpty()) {
            return;
        }

        $cpu = $samples->pluck('cpu_percent')->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v);
        $cpuAvg = $cpu->isNotEmpty() ? (float) round($cpu->avg(), 2) : null;
        $cpuMax = $cpu->isNotEmpty() ? (float) round($cpu->max(), 2) : null;

        $ramAvg = (float) round($samples->avg(fn (ServerMetric $m) => $m->ramPercent()), 2);
        $diskAvg = (float) round($samples->avg(fn (ServerMetric $m) => $m->diskPercent()), 2);

        $swapVals = $samples->filter(fn (ServerMetric $m) => $m->swap_total_mb && $m->swap_total_mb > 0)
            ->map(fn (ServerMetric $m) => round(($m->swap_used_mb / $m->swap_total_mb) * 100, 3));
        $swapAvg = $swapVals->isNotEmpty() ? (float) round($swapVals->avg(), 2) : null;

        $inodeVals = $samples->pluck('inode_used_percent')->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v);
        $inodeAvg = $inodeVals->isNotEmpty() ? (float) round($inodeVals->avg(), 2) : null;

        ServerMetricRollup::updateOrCreate(
            [
                'server_id' => $serverId,
                'granularity' => $granularity,
                'period_start' => $start,
            ],
            [
                'cpu_avg' => $cpuAvg,
                'cpu_max' => $cpuMax,
                'ram_avg' => $ramAvg,
                'disk_avg' => $diskAvg,
                'swap_avg' => $swapAvg,
                'inode_avg' => $inodeAvg,
                'samples' => $samples->count(),
            ]
        );
    }
}

