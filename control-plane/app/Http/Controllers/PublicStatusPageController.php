<?php

namespace App\Http\Controllers;

use App\Models\StatusPage;
use App\Models\UptimeCheckResult;
use App\Models\UptimeIncident;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

class PublicStatusPageController extends Controller
{
    public function show(Request $request, string $slug)
    {
        $page = null;
        $checks = collect();

        try {
            $page = StatusPage::query()
                ->where('slug', $slug)
                ->with(['items.check.openIncident'])
                ->firstOrFail();

            if (! $page->is_public) {
                $token = (string) $request->query('token', '');
                abort_if($token === '' || $token !== (string) $page->access_token, 404);
            }

            $checks = $page->items
                ->map(fn ($i) => $i->check)
                ->filter()
                ->values();

            $checkIds = $checks->pluck('id')->all();
            $latestByCheckId = $this->latestResultsByCheckId($checkIds);

            $slo = $this->computeSlo($checks, [7, 30, 90]);
            $history24h = $this->historyBuckets($checks, hours: 24, bucketMinutes: 30);

            $recentIncidents = collect();
            if ($checkIds !== []) {
                $recentIncidents = UptimeIncident::query()
                    ->whereIn('uptime_check_id', $checkIds)
                    ->latest('started_at')
                    ->limit(20)
                    ->get()
                    ->load('check:id,name')
                    ->map(function (UptimeIncident $incident): array {
                        $startedAt = $this->modelDateTime($incident, 'started_at');
                        $resolvedAt = $this->modelDateTime($incident, 'resolved_at');

                        return [
                            'check_name' => $incident->check?->name ?? 'Service',
                            'started_at_label' => $startedAt?->toDayDateTimeString() ?? 'Unknown start time',
                            'status' => (string) $incident->status,
                            'last_http_status' => $incident->last_http_status,
                            'last_latency_ms' => $incident->last_latency_ms,
                            'last_error_message' => $incident->last_error_message ?: 'No additional details.',
                            'duration_label' => $startedAt && $resolvedAt
                                ? $startedAt->diffForHumans($resolvedAt, Carbon::DIFF_ABSOLUTE)
                                : null,
                        ];
                    })
                    ->values();
            }

            $overallDown = $checks->contains(fn ($c) => $c->openIncident !== null);

            return view('status.show', [
                'title' => $page->name,
                'page' => $page,
                'checks' => $checks,
                'overallDown' => $overallDown,
                'slo' => $slo,
                'history24h' => $history24h,
                'latestByCheckId' => $latestByCheckId,
                'recentIncidents' => $recentIncidents,
                'maintenances' => $page->maintenances()
                    ->where('ends_at', '>', now()->subDay())
                    ->orderBy('starts_at')
                    ->limit(10)
                    ->get(),
                'manualIncidents' => $page->incidents()
                    ->with('updates')
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get(),
            ]);
        } catch (Throwable $e) {
            $this->logPublicStatusFailure('render', $request, $slug, $page, $checks, $e);

            if ($page instanceof StatusPage) {
                return view('status.show', [
                    ...$this->emptyStatusPayload($page),
                    'loadWarning' => 'Some status metrics are temporarily unavailable. Core page data is shown below.',
                ]);
            }

            throw $e;
        }
    }

    public function exportCsv(Request $request, string $slug)
    {
        $page = null;
        $checks = collect();

        try {
            $page = StatusPage::query()
                ->where('slug', $slug)
                ->with(['items.check'])
                ->firstOrFail();

            if (! $page->is_public) {
                $token = (string) $request->query('token', '');
                abort_if($token === '' || $token !== (string) $page->access_token, 404);
            }

            $checks = $page->items->map(fn ($i) => $i->check)->filter()->values();
            $slo = $this->computeSlo($checks, [7, 30, 90]);

            $filename = 'status-'.$page->slug.'-slo.csv';

            return response()->streamDownload(function () use ($page, $slo) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['page', 'days', 'uptime_percent', 'incident_count', 'mttr_minutes', 'total_checks']);
                foreach ($slo as $row) {
                    fputcsv($out, [
                        $page->slug,
                        $row['days'],
                        $row['uptime_percent'],
                        $row['incident_count'],
                        $row['mttr_minutes'],
                        $row['total_checks'],
                    ]);
                }
                fclose($out);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        } catch (Throwable $e) {
            $this->logPublicStatusFailure('export', $request, $slug, $page, $checks, $e);
            throw $e;
        }
    }

    /**
     * @param \Illuminate\Support\Collection<int,\App\Models\UptimeCheck> $checks
     * @param array<int,int> $windowsDays
     */
    private function computeSlo(Collection $checks, array $windowsDays): array
    {
        $out = [];
        $checkIds = $checks->pluck('id')->all();

        if ($checkIds === []) {
            foreach ($windowsDays as $days) {
                $out[$days] = [
                    'days' => $days,
                    'total_checks' => 0,
                    'uptime_percent' => null,
                    'incident_count' => 0,
                    'mttr_minutes' => null,
                ];
            }

            return $out;
        }

        foreach ($windowsDays as $days) {
            $since = now()->subDays($days);
            $total = UptimeCheckResult::query()
                ->whereIn('uptime_check_id', $checkIds)
                ->where('checked_at', '>=', $since)
                ->count();
            $up = UptimeCheckResult::query()
                ->whereIn('uptime_check_id', $checkIds)
                ->where('checked_at', '>=', $since)
                ->where('status', 'up')
                ->count();

            $pct = $total > 0 ? round(($up / $total) * 100, 3) : null;

            $incidentCount = UptimeIncident::query()
                ->whereIn('uptime_check_id', $checkIds)
                ->where('started_at', '>=', $since)
                ->count();

            $out[$days] = [
                'days' => $days,
                'total_checks' => $total,
                'uptime_percent' => $pct,
                'incident_count' => $incidentCount,
                'mttr_minutes' => $this->averageResolvedMinutes($checkIds, $since),
            ];
        }

        return $out;
    }

    /**
     * @param  list<int>  $checkIds
     * @return \Illuminate\Support\Collection<int, array{status: string, checked_at_label: string|null}>
     */
    private function latestResultsByCheckId(array $checkIds): Collection
    {
        $latestByCheckId = collect();

        if ($checkIds === []) {
            return $latestByCheckId;
        }

        foreach ($checkIds as $checkId) {
            $row = UptimeCheckResult::query()
                ->where('uptime_check_id', $checkId)
                ->orderByDesc('checked_at')
                ->first(['uptime_check_id', 'status', 'checked_at']);

            if (! $row instanceof UptimeCheckResult) {
                continue;
            }

            $checkedAt = $this->modelDateTime($row, 'checked_at');

            $latestByCheckId->put((int) $checkId, [
                'status' => (string) $row->status,
                'checked_at_label' => $checkedAt?->diffForHumans(),
            ]);
        }

        return $latestByCheckId;
    }

    /**
     * @param  list<int>  $checkIds
     */
    private function averageResolvedMinutes(array $checkIds, Carbon $since): ?float
    {
        if ($checkIds === []) {
            return null;
        }

        $totalMinutes = 0;
        $resolvedCount = 0;

        $incidents = UptimeIncident::query()
            ->whereIn('uptime_check_id', $checkIds)
            ->where('started_at', '>=', $since)
            ->whereNotNull('resolved_at')
            ->cursor(['started_at', 'resolved_at']);

        foreach ($incidents as $incident) {
            if (! $incident instanceof UptimeIncident) {
                continue;
            }

            $startedAt = $this->modelDateTime($incident, 'started_at');
            $resolvedAt = $this->modelDateTime($incident, 'resolved_at');

            if (! $startedAt || ! $resolvedAt) {
                continue;
            }

            $totalMinutes += (int) round($startedAt->diffInMinutes($resolvedAt));
            $resolvedCount++;
        }

        return $resolvedCount > 0 ? round($totalMinutes / $resolvedCount, 1) : null;
    }

    /**
     * 24h uptime "graph" using check results, bucketed.
     *
     * @param \Illuminate\Support\Collection<int,\App\Models\UptimeCheck> $checks
     * @return array<int, array{check_id:int, buckets:array<int,string>}>
     */
    private function historyBuckets(Collection $checks, int $hours, int $bucketMinutes): array
    {
        if ($checks->isEmpty()) {
            return [];
        }

        $since = now()->subHours($hours);
        $bucketCount = (int) ceil(($hours * 60) / $bucketMinutes);

        $out = [];
        foreach ($checks as $check) {
            try {
                $out[] = $this->historyBucketsForCheck($check->id, $since, $bucketCount, $bucketMinutes);
            } catch (Throwable) {
                $out[] = [
                    'check_id' => $check->id,
                    'buckets' => array_fill(0, $bucketCount, 'unknown'),
                ];
            }
        }

        return $out;
    }

    /**
     * @return array{check_id: int, buckets: array<int, string>}
     */
    private function historyBucketsForCheck(int $checkId, Carbon $since, int $bucketCount, int $bucketMinutes): array
    {
        $buckets = array_fill(0, $bucketCount, 'unknown');
        $processed = 0;
        $maxRows = 10_000;

        $results = UptimeCheckResult::query()
            ->where('uptime_check_id', $checkId)
            ->where('checked_at', '>=', $since)
            ->orderBy('checked_at')
            ->cursor(['status', 'checked_at']);

        foreach ($results as $r) {
            if (++$processed > $maxRows) {
                break;
            }

            if (! $r instanceof UptimeCheckResult) {
                continue;
            }

            $checkedAt = $this->modelDateTime($r, 'checked_at');
            if ($checkedAt === null) {
                continue;
            }

            $minsFromStart = (int) floor($since->diffInMinutes($checkedAt, false));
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
            'check_id' => $checkId,
            'buckets' => $buckets,
        ];
    }

    private function modelDateTime(Model $model, string $column): ?Carbon
    {
        return $this->safeDateTime($model->getRawOriginal($column));
    }

    private function safeDateTime(mixed $value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value->copy();
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyStatusPayload(StatusPage $page): array
    {
        return [
            'title' => $page->name,
            'page' => $page,
            'checks' => collect(),
            'overallDown' => false,
            'slo' => $this->computeSlo(collect(), [7, 30, 90]),
            'history24h' => [],
            'latestByCheckId' => collect(),
            'recentIncidents' => collect(),
            'maintenances' => collect(),
            'manualIncidents' => collect(),
        ];
    }

    /**
     * @param \Illuminate\Support\Collection<int, mixed> $checks
     */
    private function logPublicStatusFailure(
        string $operation,
        Request $request,
        string $slug,
        ?StatusPage $page,
        Collection $checks,
        Throwable $e
    ): void {
        $requestId = (string) str()->uuid();

        $context = [
            'request_id' => $requestId,
            'operation' => $operation,
            'slug' => $slug,
            'full_url' => $request->fullUrl(),
            'method' => $request->method(),
            'ip' => $request->ip(),
            'has_token' => $request->query->has('token'),
            'page_id' => $page?->id,
            'team_id' => $page?->team_id,
            'is_public' => $page?->is_public,
            'check_count' => $checks->count(),
            'check_ids' => $checks->pluck('id')->values()->all(),
            'exception_class' => $e::class,
            'exception' => $e->getMessage(),
        ];

        try {
            Log::channel('single')->error('Public status page failed', $context);
        } catch (Throwable) {
            try {
                @file_put_contents(
                    storage_path('logs/public-status-fallback.log'),
                    '['.now()->toDateTimeString()."] Public status page failed ".json_encode($context, JSON_UNESCAPED_SLASHES).PHP_EOL,
                    FILE_APPEND
                );
            } catch (Throwable) {
                // Last-resort logging failed too. Preserve the original exception flow.
            }
        }
    }
}

