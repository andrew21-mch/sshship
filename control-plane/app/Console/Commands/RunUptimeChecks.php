<?php

namespace App\Console\Commands;

use App\Models\UptimeCheck;
use App\Models\UptimeCheckResult;
use App\Models\UptimeIncident;
use App\Services\Uptime\UptimeCheckRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RunUptimeChecks extends Command
{
    protected $signature = 'uptime:check {--check= : Run a specific uptime check ID only}';

    protected $description = 'Run HTTP+TCP uptime checks and record results + incidents.';

    public function __construct(
        private readonly UptimeCheckRunner $runner,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $query = UptimeCheck::query()->where('enabled', true);
        if ($id = $this->option('check')) {
            $query->where('id', $id);
        }

        $checks = $query->with('server')->get();
        if ($checks->isEmpty()) {
            $this->line('No enabled uptime checks.');

            return self::SUCCESS;
        }

        /** @var UptimeCheck $check */
        foreach ($checks as $check) {
            $this->runOne($check);
        }

        $this->info("Done. Checked {$checks->count()} uptime check(s).");

        return self::SUCCESS;
    }

    private function runOne(UptimeCheck $check): void
    {
        $outcome = $this->runner->probe($check);

        UptimeCheckResult::create([
            'uptime_check_id' => $check->id,
            'status' => $outcome['status'],
            'latency_ms' => $outcome['latency_ms'],
            'http_status' => $outcome['http_status'],
            'error_message' => $outcome['error'],
            'checked_at' => now(),
        ]);

        $this->updateIncidentState(
            $check,
            $outcome['status'],
            $outcome['latency_ms'],
            $outcome['http_status'],
            $outcome['error'],
        );

        $via = $check->server_id ? 'server' : 'control-plane';
        $this->line("  [{$outcome['status']}] #{$check->id} {$check->name} ({$check->type} via {$via}) — {$outcome['latency_ms']}ms");
    }

    private function updateIncidentState(
        UptimeCheck $check,
        string $latestStatus,
        ?int $latencyMs,
        ?int $httpStatus,
        ?string $error
    ): void {
        DB::transaction(function () use ($check, $latestStatus, $latencyMs, $httpStatus, $error): void {
            $open = UptimeIncident::query()
                ->where('uptime_check_id', $check->id)
                ->where('status', 'open')
                ->lockForUpdate()
                ->first();

            $recent = UptimeCheckResult::query()
                ->where('uptime_check_id', $check->id)
                ->orderByDesc('checked_at')
                ->limit(max($check->failure_threshold, $check->recovery_threshold))
                ->get();

            $consecutiveDown = 0;
            foreach ($recent as $r) {
                if ($r->status !== 'down') {
                    break;
                }
                $consecutiveDown++;
            }

            $consecutiveUp = 0;
            foreach ($recent as $r) {
                if ($r->status !== 'up') {
                    break;
                }
                $consecutiveUp++;
            }

            if (! $open && $latestStatus === 'down' && $consecutiveDown >= $check->failure_threshold) {
                UptimeIncident::create([
                    'uptime_check_id' => $check->id,
                    'status' => 'open',
                    'started_at' => now(),
                    'last_latency_ms' => $latencyMs,
                    'last_http_status' => $httpStatus,
                    'last_error_message' => $error,
                ]);

                return;
            }

            if ($open && $latestStatus === 'up' && $consecutiveUp >= $check->recovery_threshold) {
                $open->update([
                    'status' => 'resolved',
                    'resolved_at' => now(),
                    'last_latency_ms' => $latencyMs,
                    'last_http_status' => $httpStatus,
                    'last_error_message' => null,
                ]);

                return;
            }

            if ($open) {
                $open->update([
                    'last_latency_ms' => $latencyMs,
                    'last_http_status' => $httpStatus,
                    'last_error_message' => $latestStatus === 'down' ? $error : null,
                ]);
            }
        });
    }
}
