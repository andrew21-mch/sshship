<?php

namespace App\Console\Commands;

use App\Models\UptimeCheck;
use App\Models\UptimeCheckResult;
use App\Models\UptimeIncident;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class RunUptimeChecks extends Command
{
    protected $signature = 'uptime:check {--check= : Run a specific uptime check ID only}';
    protected $description = 'Run HTTP+TCP uptime checks and record results + incidents.';

    public function handle(): int
    {
        $query = UptimeCheck::query()->where('enabled', true);
        if ($id = $this->option('check')) {
            $query->where('id', $id);
        }

        $checks = $query->get();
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
        $started = microtime(true);
        $status = 'down';
        $httpStatus = null;
        $error = null;

        try {
            if ($check->type === UptimeCheck::TYPE_HTTP) {
                $expected = $check->expected_status ?: 200;
                $resp = Http::timeout((int) $check->timeout_seconds)
                    ->connectTimeout(min(5, (int) $check->timeout_seconds))
                    ->withoutVerifying()
                    ->get((string) $check->url);
                $httpStatus = $resp->status();
                $status = $resp->status() === $expected ? 'up' : 'down';
                if ($status === 'down') {
                    $error = 'Unexpected HTTP status '.$resp->status().' (expected '.$expected.')';
                }
            } elseif ($check->type === UptimeCheck::TYPE_TCP) {
                $host = (string) $check->host;
                $port = (int) $check->port;
                if ($host === '' || $port <= 0) {
                    throw new \RuntimeException('TCP check missing host/port');
                }
                $timeout = (int) $check->timeout_seconds;
                $errno = 0;
                $errstr = '';
                $fp = @fsockopen($host, $port, $errno, $errstr, $timeout);
                if ($fp) {
                    fclose($fp);
                    $status = 'up';
                } else {
                    $status = 'down';
                    $error = trim($errstr) !== '' ? $errstr : ('TCP connect failed (errno '.$errno.')');
                }
            } else {
                throw new \RuntimeException('Unknown check type: '.$check->type);
            }
        } catch (\Throwable $e) {
            $status = 'down';
            $error = $e->getMessage();
        }

        $latencyMs = (int) round((microtime(true) - $started) * 1000);

        UptimeCheckResult::create([
            'uptime_check_id' => $check->id,
            'status' => $status,
            'latency_ms' => $latencyMs,
            'http_status' => $httpStatus,
            'error_message' => $error,
            'checked_at' => now(),
        ]);

        $this->updateIncidentState($check, $status, $latencyMs, $httpStatus, $error);
        $this->line("  [{$status}] #{$check->id} {$check->name} ({$check->type}) — {$latencyMs}ms");
    }

    private function updateIncidentState(
        UptimeCheck $check,
        string $latestStatus,
        ?int $latencyMs,
        ?int $httpStatus,
        ?string $error
    ): void {
        $open = UptimeIncident::query()
            ->where('uptime_check_id', $check->id)
            ->where('status', 'open')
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
    }
}

