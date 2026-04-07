<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\ServerMetricRollup;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportsController extends Controller
{
    public function serverMetricsCsv(Request $request, Server $server): StreamedResponse
    {
        abort_if($server->user_id !== $request->user()->id, 404);

        $data = $request->validate([
            'granularity' => ['nullable', 'in:hour,day'],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $granularity = $data['granularity'] ?? 'hour';
        $days = (int) ($data['days'] ?? 7);
        $since = now()->subDays($days);

        $rows = ServerMetricRollup::query()
            ->where('server_id', $server->id)
            ->where('granularity', $granularity)
            ->where('period_start', '>=', $since)
            ->orderBy('period_start')
            ->cursor();

        $filename = "server-{$server->id}-metrics-{$granularity}-{$days}d.csv";

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['period_start', 'granularity', 'samples', 'cpu_avg', 'cpu_max', 'ram_avg', 'disk_avg', 'swap_avg', 'inode_avg']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->period_start?->toIso8601String(),
                    $r->granularity,
                    $r->samples,
                    $r->cpu_avg,
                    $r->cpu_max,
                    $r->ram_avg,
                    $r->disk_avg,
                    $r->swap_avg,
                    $r->inode_avg,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

