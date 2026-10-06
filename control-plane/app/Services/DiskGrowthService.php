<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\OnCallEscalation;
use App\Models\Server;
use App\Models\ServerFilesystemDaily;
use App\Services\OnCall\OnCallAlertRouter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Persist daily per-mount disk usage and forecast days-until-full.
 */
class DiskGrowthService
{
    /** Pseudo-filesystems / noise we never forecast. */
    private const SKIP_FS_PREFIXES = [
        'tmpfs',
        'devtmpfs',
        'squashfs',
        'overlay',
        'fuse',
        'cgroup',
        'proc',
        'sysfs',
        'devpts',
        'securityfs',
        'pstore',
        'efivarfs',
        'autofs',
        'mqueue',
        'debugfs',
        'tracefs',
        'configfs',
        'bpf',
        'hugetlbfs',
        'rpc_pipefs',
        'nsfs',
        'ramfs',
    ];

    /**
     * Upsert today's daily snapshot for each meaningful mount.
     *
     * @param  list<array<string, mixed>>  $filesystems
     */
    public function recordDailySnapshots(Server $server, array $filesystems, ?Carbon $day = null): int
    {
        $day ??= now();
        $date = $day->toDateString();
        $saved = 0;

        foreach ($filesystems as $row) {
            if (! is_array($row) || ! $this->isTrackableMount($row)) {
                continue;
            }

            $mount = $this->normalizeMount((string) ($row['mount'] ?? ''));
            if ($mount === '') {
                continue;
            }

            $used = round((float) ($row['used_gb'] ?? 0), 3);
            $size = round((float) ($row['size_gb'] ?? 0), 3);
            $avail = isset($row['avail_gb']) ? round((float) $row['avail_gb'], 3) : max(0.0, round($size - $used, 3));
            $pct = isset($row['use_percent'])
                ? round((float) $row['use_percent'], 2)
                : ($size > 0 ? round(($used / $size) * 100, 2) : null);

            ServerFilesystemDaily::query()->updateOrCreate(
                [
                    'server_id' => $server->id,
                    'mount' => $mount,
                    'snapshot_date' => $date,
                ],
                [
                    'fs' => isset($row['fs']) ? substr((string) $row['fs'], 0, 255) : null,
                    'used_gb' => $used,
                    'size_gb' => $size,
                    'avail_gb' => $avail,
                    'use_percent' => $pct,
                ]
            );
            $saved++;
        }

        return $saved;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function analyze(Server $server, ?int $lookbackDays = null): array
    {
        $lookback = max(3, min(90, $lookbackDays ?? $this->lookbackDays()));
        $minSamples = $this->minSamples();
        $minSpan = $this->minSpanDays();
        $since = now()->subDays($lookback)->startOfDay();

        $rows = ServerFilesystemDaily::query()
            ->where('server_id', $server->id)
            ->where('snapshot_date', '>=', $since->toDateString())
            ->orderBy('mount')
            ->orderBy('snapshot_date')
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $out = [];

        foreach ($rows->groupBy('mount') as $mount => $samples) {
            /** @var Collection<int, ServerFilesystemDaily> $samples */
            $points = $this->stableCapacitySeries($samples);
            $latest = $points->last();
            if (! $latest) {
                continue;
            }

            // Skip boot/EFI and other noise already stored from older collectors.
            if (! $this->isForecastMount((string) $mount, (string) ($latest->fs ?? ''), (float) $latest->size_gb)) {
                continue;
            }

            $base = [
                'mount' => (string) $mount,
                'fs' => $latest->fs,
                'used_gb' => round((float) $latest->used_gb, 2),
                'size_gb' => round((float) $latest->size_gb, 2),
                'avail_gb' => round((float) ($latest->avail_gb ?? max(0, $latest->size_gb - $latest->used_gb)), 2),
                'use_percent' => $latest->use_percent !== null ? round((float) $latest->use_percent, 1) : null,
                'samples' => $points->count(),
                'span_days' => 0,
                'growth_gb_per_day' => null,
                'days_until_full' => null,
                'full_at' => null,
                'trend' => 'insufficient_data',
                'confidence' => null,
                'message' => 'Collecting history — need a few more daily samples.',
            ];

            if ($points->count() < $minSamples) {
                $out[] = $base;

                continue;
            }

            $first = $points->first();
            $spanDays = (int) abs($first->snapshot_date->diffInDays($latest->snapshot_date));
            $base['span_days'] = $spanDays;

            if ($spanDays < $minSpan) {
                $base['message'] = "Need at least {$minSpan} days of samples (have {$spanDays}).";
                $out[] = $base;

                continue;
            }

            $fit = $this->linearFit($points);
            $slope = $fit['slope'];
            $base['growth_gb_per_day'] = round($slope, 3);
            $base['confidence'] = $this->confidenceLabel($points->count(), $spanDays, $fit['r2']);

            if ($slope <= 0.01) {
                $base['trend'] = $slope < -0.01 ? 'shrinking' : 'stable';
                $base['days_until_full'] = null;
                $base['message'] = $base['trend'] === 'shrinking'
                    ? 'Usage is decreasing — no fill risk from growth.'
                    : 'Usage is flat — no meaningful growth detected.';
                $out[] = $base;

                continue;
            }

            $avail = (float) ($latest->avail_gb ?? max(0, $latest->size_gb - $latest->used_gb));
            $days = $avail > 0 ? ($avail / $slope) : 0.0;
            $daysRounded = round($days, 1);
            $base['trend'] = 'growing';
            $base['days_until_full'] = $daysRounded;
            $base['full_at'] = now()->addDays((int) max(0, ceil($days)))->toDateString();
            $base['message'] = $daysRounded < 1
                ? 'At current growth, this mount may fill within a day.'
                : 'At current growth (~'.round($slope, 2).' GB/day), ~'.$daysRounded.' days until full.';

            $out[] = $base;
        }

        usort($out, static function (array $a, array $b): int {
            $aEta = $a['days_until_full'];
            $bEta = $b['days_until_full'];
            if ($aEta === null && $bEta === null) {
                return strcmp((string) $a['mount'], (string) $b['mount']);
            }
            if ($aEta === null) {
                return 1;
            }
            if ($bEta === null) {
                return -1;
            }

            return $aEta <=> $bEta;
        });

        return $out;
    }

    /**
     * Alert when a trackable mount is predicted to fill soon.
     */
    public function checkAndAlert(Server $server, AlertEmailDigest $digest): void
    {
        if ($server->maintenance_until && $server->maintenance_until->isFuture()) {
            return;
        }

        $owner = $server->user;
        if (! $owner || PlanLimits::for($owner)->cannot('metrics')) {
            return;
        }

        $analyses = $this->analyze($server);
        $etaThreshold = $this->alertEtaDays();
        $minRate = $this->alertMinRateGbPerDay();
        $cooldownHours = $this->alertCooldownHours();
        $link = url('/servers/'.($server->public_id ?: $server->id));
        $router = app(OnCallAlertRouter::class);

        foreach ($analyses as $row) {
            if (($row['trend'] ?? '') !== 'growing') {
                continue;
            }
            $eta = $row['days_until_full'];
            $rate = (float) ($row['growth_gb_per_day'] ?? 0);
            if ($eta === null || $eta > $etaThreshold || $rate < $minRate) {
                continue;
            }
            if (($row['confidence'] ?? 'low') === 'low' && (int) ($row['samples'] ?? 0) < 5) {
                continue;
            }

            $mount = (string) $row['mount'];
            $cacheKey = 'disk.growth.alert.'.$server->id.'.'.sha1($mount);
            if (! Cache::add($cacheKey, true, now()->addHours($cooldownHours))) {
                continue;
            }

            $title = "Disk growth: {$mount} on {$server->name} may fill in ~{$eta} days";
            $body = "Mount `{$mount}` is growing at ~{$rate} GB/day "
                ."(used {$row['used_gb']} / {$row['size_gb']} GB, {$row['use_percent']}% full).\n\n"
                ."Predicted full around {$row['full_at']} if growth continues.\n\n"
                .'Free space, rotate logs, or expand the volume before it fills.';
            $plain = trim(str_replace(['**', '`'], '', $body));

            AuditLog::record('server.disk_growth', $server, [
                'mount' => $mount,
                'growth_gb_per_day' => $rate,
                'days_until_full' => $eta,
                'used_gb' => $row['used_gb'],
                'size_gb' => $row['size_gb'],
            ], $owner);

            $sourceId = (int) sprintf('%u', crc32($server->id.'|'.$mount)) % 2_000_000_000;
            if ($sourceId === 0) {
                $sourceId = (int) $server->id;
            }

            $router->deliverCritical(
                $server->team_id ? (int) $server->team_id : null,
                $owner,
                OnCallEscalation::SOURCE_DISK_GROWTH,
                $sourceId,
                $title,
                $plain,
                $link,
                "🚨 {$title}",
                "🚨 {$title}\n{$plain}",
                "disk.growth.{$server->id}.".$mount,
                $server,
                $digest,
            );
        }
    }

    public function pruneExpired(int $retentionDays = 0): int
    {
        $days = $retentionDays > 0 ? $retentionDays : $this->snapshotRetentionDays();
        $cutoff = now()->subDays($days)->toDateString();

        return ServerFilesystemDaily::query()
            ->where('snapshot_date', '<', $cutoff)
            ->delete();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function isTrackableMount(array $row): bool
    {
        $mount = $this->normalizeMount((string) ($row['mount'] ?? ''));
        $fs = strtolower((string) ($row['fs'] ?? ''));
        $size = (float) ($row['size_gb'] ?? 0);

        return $this->isForecastMount($mount, $fs, $size);
    }

    /**
     * Mounts worth forecasting for fill risk (skip boot/EFI and other noise).
     */
    public function isForecastMount(string $mount, string $fs, float $sizeGb): bool
    {
        $mount = $this->normalizeMount($mount);
        $fs = strtolower($fs);

        if ($mount === '' || $sizeGb < 0.5) {
            return false;
        }

        // Fixed firmware/boot partitions — almost never the capacity risk we care about.
        if (preg_match('#^/(boot|efi|boot/efi)(/|$)#', $mount)) {
            return false;
        }

        foreach (self::SKIP_FS_PREFIXES as $prefix) {
            if ($fs === $prefix || str_starts_with($fs, $prefix.'.') || str_starts_with($fs, $prefix.':')) {
                return false;
            }
        }

        if (preg_match('#^/(proc|sys|run|dev|snap)(/|$)#', $mount)) {
            return false;
        }

        // Docker/container rootfs views mirror the host disk — noise for capacity UI.
        if (
            str_contains($fs, 'overlay')
            || str_contains($mount, '/docker/overlay')
            || str_contains($mount, '/var/lib/docker/')
            || preg_match('#/(overlay2?|overlayfs)(/|$)#', $mount)
        ) {
            return false;
        }

        // vfat EFI partitions often report as /dev/sda15 with mount /boot/efi (already skipped),
        // but also reject tiny vfat volumes used only for firmware.
        if (($fs === 'vfat' || $fs === 'fat32' || str_contains($fs, 'vfat')) && $sizeGb <= 2.0) {
            return false;
        }

        return true;
    }

    public function normalizeMount(string $mount): string
    {
        $mount = trim($mount);
        if ($mount === '') {
            return '';
        }
        if ($mount !== '/') {
            $mount = rtrim($mount, '/') ?: '/';
        }

        return substr($mount, 0, 255);
    }

    /**
     * Drop samples before a capacity resize so slope isn't poisoned.
     *
     * @param  Collection<int, ServerFilesystemDaily>  $samples
     * @return Collection<int, ServerFilesystemDaily>
     */
    private function stableCapacitySeries(Collection $samples): Collection
    {
        $ordered = $samples->values();
        if ($ordered->count() < 2) {
            return $ordered;
        }

        $startIdx = 0;
        $prevSize = (float) $ordered[0]->size_gb;
        for ($i = 1; $i < $ordered->count(); $i++) {
            $size = (float) $ordered[$i]->size_gb;
            if ($prevSize > 0 && abs($size - $prevSize) / $prevSize > 0.05) {
                $startIdx = $i;
            }
            $prevSize = $size;
        }

        return $ordered->slice($startIdx)->values();
    }

    /**
     * @param  Collection<int, ServerFilesystemDaily>  $points
     * @return array{slope: float, r2: float}
     */
    private function linearFit(Collection $points): array
    {
        $n = $points->count();
        if ($n < 2) {
            return ['slope' => 0.0, 'r2' => 0.0];
        }

        $origin = $points->first()->snapshot_date->copy()->startOfDay();
        $xs = [];
        $ys = [];
        foreach ($points as $p) {
            $xs[] = (float) abs($origin->diffInDays($p->snapshot_date->copy()->startOfDay()));
            $ys[] = (float) $p->used_gb;
        }

        $sumX = array_sum($xs);
        $sumY = array_sum($ys);
        $sumXX = 0.0;
        $sumXY = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $sumXX += $xs[$i] * $xs[$i];
            $sumXY += $xs[$i] * $ys[$i];
        }

        $den = ($n * $sumXX) - ($sumX * $sumX);
        if (abs($den) < 1e-9) {
            return ['slope' => 0.0, 'r2' => 0.0];
        }

        $slope = (($n * $sumXY) - ($sumX * $sumY)) / $den;
        $intercept = ($sumY - ($slope * $sumX)) / $n;

        $ssTot = 0.0;
        $ssRes = 0.0;
        $meanY = $sumY / $n;
        for ($i = 0; $i < $n; $i++) {
            $pred = $intercept + ($slope * $xs[$i]);
            $ssRes += ($ys[$i] - $pred) ** 2;
            $ssTot += ($ys[$i] - $meanY) ** 2;
        }
        $r2 = $ssTot > 1e-9 ? max(0.0, min(1.0, 1.0 - ($ssRes / $ssTot))) : 0.0;

        return ['slope' => $slope, 'r2' => $r2];
    }

    private function confidenceLabel(int $samples, int $spanDays, float $r2): string
    {
        if ($samples >= 10 && $spanDays >= 7 && $r2 >= 0.7) {
            return 'high';
        }
        if ($samples >= 5 && $spanDays >= 3 && $r2 >= 0.4) {
            return 'medium';
        }

        return 'low';
    }

    private function lookbackDays(): int
    {
        return max(3, min(90, (int) config('stackpilot.metrics.disk_growth.lookback_days', 14)));
    }

    private function minSamples(): int
    {
        return max(2, min(14, (int) config('stackpilot.metrics.disk_growth.min_samples', 3)));
    }

    private function minSpanDays(): int
    {
        return max(1, min(14, (int) config('stackpilot.metrics.disk_growth.min_span_days', 2)));
    }

    private function alertEtaDays(): int
    {
        return max(1, min(90, (int) config('stackpilot.metrics.disk_growth.alert_eta_days', 14)));
    }

    private function alertMinRateGbPerDay(): float
    {
        return max(0.01, (float) config('stackpilot.metrics.disk_growth.alert_min_rate_gb_per_day', 0.1));
    }

    private function alertCooldownHours(): int
    {
        return max(6, min(168, (int) config('stackpilot.metrics.disk_growth.alert_cooldown_hours', 24)));
    }

    private function snapshotRetentionDays(): int
    {
        return max(30, min(800, (int) config('stackpilot.metrics.disk_growth.snapshot_retention_days', 400)));
    }
}
