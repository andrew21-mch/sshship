<?php

namespace App\Services;

use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\ServerMetricRollup;
use Carbon\CarbonInterface;

final class ServerMetricsTimeseries
{
    /** @var list<string> */
    public const RANGES = ['1h', '6h', '24h', '7d', '30d'];

    /**
     * @return array{
     *     server_id: int,
     *     range: string,
     *     resolution: 'raw'|'hour'|'day',
     *     from: string,
     *     to: string,
     *     points: list<array<string, mixed>>
     * }
     */
    public function forServer(Server $server, string $range): array
    {
        $range = $this->normalizeRange($range);
        [$from, $to] = $this->window($range);
        $resolution = $this->resolutionForRange($range);

        $points = match ($resolution) {
            'raw' => $this->rawPoints($server->id, $from, $to),
            'hour', 'day' => $this->rollupPoints($server->id, $resolution, $from, $to),
        };

        return [
            'server_id' => $server->id,
            'range' => $range,
            'resolution' => $resolution,
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'points' => $points,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function sparklineForServer(int $serverId, int $limit = 60): array
    {
        return ServerMetric::query()
            ->where('server_id', $serverId)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (ServerMetric $m) => $this->serializeRaw($m))
            ->all();
    }

    public function normalizeRange(string $range): string
    {
        $range = strtolower(trim($range));

        return in_array($range, self::RANGES, true) ? $range : '1h';
    }

    /**
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    public function windowForRange(string $range): array
    {
        return $this->window($this->normalizeRange($range));
    }

    /**
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    private function window(string $range): array
    {
        $to = now();
        $from = match ($range) {
            '6h' => (clone $to)->subHours(6),
            '24h' => (clone $to)->subHours(24),
            '7d' => (clone $to)->subDays(7),
            '30d' => (clone $to)->subDays(30),
            default => (clone $to)->subHour(),
        };

        return [$from, $to];
    }

    private function resolutionForRange(string $range): string
    {
        return in_array($range, ['7d', '30d'], true) ? 'hour' : 'raw';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rawPoints(int $serverId, CarbonInterface $from, CarbonInterface $to): array
    {
        return ServerMetric::query()
            ->where('server_id', $serverId)
            ->where('recorded_at', '>=', $from)
            ->where('recorded_at', '<=', $to)
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get()
            ->map(fn (ServerMetric $m) => $this->serializeRaw($m))
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rollupPoints(int $serverId, string $granularity, CarbonInterface $from, CarbonInterface $to): array
    {
        return ServerMetricRollup::query()
            ->where('server_id', $serverId)
            ->where('granularity', $granularity)
            ->where('period_start', '>=', $from)
            ->where('period_start', '<=', $to)
            ->orderBy('period_start')
            ->get()
            ->map(fn (ServerMetricRollup $r) => $this->serializeRollup($r))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRaw(ServerMetric $m): array
    {
        return [
            'ts' => $m->recorded_at?->toIso8601String(),
            'cpu' => round($m->cpu_percent ?? 0, 1),
            'cpu_iowait' => $m->cpu_iowait_percent !== null ? round($m->cpu_iowait_percent, 1) : null,
            'cpu_steal' => $m->cpu_steal_percent !== null ? round($m->cpu_steal_percent, 1) : null,
            'ram_pct' => $m->ramPercent(),
            'swap_pct' => $m->swapPercent(),
            'disk_pct' => $m->diskPercent(),
            'ram_used_mb' => $m->ram_used_mb,
            'ram_total_mb' => $m->ram_total_mb,
            'swap_used_mb' => $m->swap_used_mb,
            'swap_total_mb' => $m->swap_total_mb,
            'disk_used_gb' => $m->disk_used_gb,
            'disk_total_gb' => $m->disk_total_gb,
            'inode_pct' => $m->inode_used_percent,
            'load' => $m->load_avg,
            'net_rx_kbps' => $m->net_rx_kbps,
            'net_tx_kbps' => $m->net_tx_kbps,
            'disk_read_kbps' => $m->disk_read_kbps,
            'disk_write_kbps' => $m->disk_write_kbps,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRollup(ServerMetricRollup $r): array
    {
        return [
            'ts' => $r->period_start?->toIso8601String(),
            'cpu' => $this->num($r->cpu_avg),
            'cpu_max' => $this->num($r->cpu_max),
            'ram_pct' => $this->num($r->ram_avg),
            'swap_pct' => $this->num($r->swap_avg),
            'disk_pct' => $this->num($r->disk_avg),
            'inode_pct' => $this->num($r->inode_avg),
            'net_rx_kbps' => $this->num($r->net_rx_avg),
            'net_tx_kbps' => $this->num($r->net_tx_avg),
            'disk_read_kbps' => $this->num($r->disk_read_avg),
            'disk_write_kbps' => $this->num($r->disk_write_avg),
            'cpu_iowait' => $this->num($r->iowait_avg),
            'cpu_steal' => $this->num($r->steal_avg),
            'samples' => $r->samples,
        ];
    }

    private function num(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value)) {
            return null;
        }

        return round((float) $value, 1);
    }
}
