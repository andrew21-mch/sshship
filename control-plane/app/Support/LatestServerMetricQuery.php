<?php

namespace App\Support;

use App\Models\ServerMetric;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Indexed latest-metric lookups (server_id + recorded_at DESC + id DESC).
 *
 * Avoids Laravel latestOfMany() / ofMany() join subqueries that scan tens of thousands of rows per server.
 */
final class LatestServerMetricQuery
{
    public static function firstForServer(int $serverId): ?ServerMetric
    {
        return ServerMetric::query()
            ->where('server_id', $serverId)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  list<int>  $serverIds
     * @return EloquentCollection<int, ServerMetric>
     */
    public static function collectionForServerIds(array $serverIds): EloquentCollection
    {
        $serverIds = array_values(array_unique(array_map('intval', $serverIds)));
        if ($serverIds === []) {
            return new EloquentCollection;
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            $placeholders = implode(',', array_fill(0, count($serverIds), '?'));
            $rows = DB::select(
                "SELECT DISTINCT ON (server_id) * FROM server_metrics WHERE server_id IN ({$placeholders}) ORDER BY server_id, recorded_at DESC, id DESC",
                $serverIds,
            );

            return ServerMetric::query()->hydrate($rows);
        }

        // SQLite / other drivers (tests): one indexed lookup per server — fine for small datasets.
        $metrics = new EloquentCollection;
        foreach ($serverIds as $serverId) {
            $metric = self::firstForServer($serverId);
            if ($metric !== null) {
                $metrics->push($metric);
            }
        }

        return $metrics;
    }
}
