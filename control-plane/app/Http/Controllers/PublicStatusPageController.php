<?php

namespace App\Http\Controllers;

use App\Models\StatusPage;
use App\Models\UptimeCheckResult;
use App\Models\UptimeIncident;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class PublicStatusPageController extends Controller
{
    public function show(Request $request, string $slug)
    {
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
        $latestByCheckId = collect();
        if ($checkIds !== []) {
            $latestByCheckId = UptimeCheckResult::query()
                ->whereIn('uptime_check_id', $checkIds)
                ->orderByDesc('checked_at')
                ->get(['uptime_check_id', 'status', 'checked_at'])
                ->groupBy('uptime_check_id')
                ->map(fn ($rows) => $rows->first());
        }

        $slo = $this->computeSlo($checks, [7, 30, 90]);
        $history24h = $this->historyBuckets($checks, hours: 24, bucketMinutes: 30);

        $recentIncidents = collect();
        if ($checkIds !== []) {
            $recentIncidents = UptimeIncident::query()
                ->whereIn('uptime_check_id', $checkIds)
                ->latest('started_at')
                ->limit(20)
                ->get()
                ->load('check:id,name');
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
        ]);
    }

    public function exportCsv(Request $request, string $slug)
    {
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

            $incidents = UptimeIncident::query()
                ->whereIn('uptime_check_id', $checkIds)
                ->where('started_at', '>=', $since)
                ->get();

            $resolved = $incidents->filter(fn ($i) => $i->started_at !== null && $i->resolved_at !== null);
            $mttrMin = $resolved->isNotEmpty()
                ? round($resolved->avg(fn ($i) => $i->started_at->diffInMinutes($i->resolved_at)), 1)
                : null;

            $out[$days] = [
                'days' => $days,
                'total_checks' => $total,
                'uptime_percent' => $pct,
                'incident_count' => $incidents->count(),
                'mttr_minutes' => $mttrMin,
            ];
        }

        return $out;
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
            $buckets = array_fill(0, $bucketCount, 'unknown'); // up | down | unknown

            $results = UptimeCheckResult::query()
                ->where('uptime_check_id', $check->id)
                ->where('checked_at', '>=', $since)
                ->orderBy('checked_at')
                ->get(['status', 'checked_at']);

            foreach ($results as $r) {
                if ($r->checked_at === null) {
                    continue;
                }

                $minsFromStart = $since->diffInMinutes($r->checked_at, false);
                if ($minsFromStart < 0) continue;
                $idx = (int) floor($minsFromStart / $bucketMinutes);
                if ($idx < 0 || $idx >= $bucketCount) {
                    continue;
                }
                // down dominates
                if ($r->status === 'down') {
                    $buckets[$idx] = 'down';
                } elseif ($buckets[$idx] !== 'down') {
                    $buckets[$idx] = 'up';
                }
            }

            $out[] = [
                'check_id' => $check->id,
                'buckets' => $buckets,
            ];
        }

        return $out;
    }
}

