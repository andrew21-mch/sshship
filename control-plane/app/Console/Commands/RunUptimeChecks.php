<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\OnCallEscalation;
use App\Models\UptimeCheck;
use App\Models\UptimeCheckResult;
use App\Models\UptimeIncident;
use App\Services\AlertEmailDigest;
use App\Services\OnCall\OnCallAlertRouter;
use App\Services\Uptime\UptimeCheckRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RunUptimeChecks extends Command
{
    protected $signature = 'uptime:check {--check= : Run a specific uptime check ID only}';

    protected $description = 'Run HTTP+TCP uptime checks and record results + incidents.';

    public function __construct(
        private readonly UptimeCheckRunner $runner,
    ) {
        parent::__construct();
    }

    public function handle(AlertEmailDigest $digest): int
    {
        $query = UptimeCheck::query()->where('enabled', true);
        if ($id = $this->option('check')) {
            $query->where('id', $id);
        }

        $checks = $query->with(['server.group', 'user', 'project'])->get();
        if ($checks->isEmpty()) {
            $this->line('No enabled uptime checks.');

            return self::SUCCESS;
        }

        /** @var UptimeCheck $check */
        foreach ($checks as $check) {
            $this->runOne($check, $digest);
        }

        $digest->flush();

        $this->info("Done. Checked {$checks->count()} uptime check(s).");

        return self::SUCCESS;
    }

    private function runOne(UptimeCheck $check, AlertEmailDigest $digest): void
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
            $digest,
        );

        $via = $check->server_id ? 'server' : 'control-plane';
        $this->line("  [{$outcome['status']}] #{$check->id} {$check->name} ({$check->type} via {$via}) — {$outcome['latency_ms']}ms");
    }

    private function updateIncidentState(
        UptimeCheck $check,
        string $latestStatus,
        ?int $latencyMs,
        ?int $httpStatus,
        ?string $error,
        AlertEmailDigest $digest,
    ): void {
        DB::transaction(function () use ($check, $latestStatus, $latencyMs, $httpStatus, $error, $digest): void {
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

                $this->notifyUptime($check, down: true, latencyMs: $latencyMs, httpStatus: $httpStatus, error: $error, digest: $digest);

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

                $this->notifyUptime($check, down: false, latencyMs: $latencyMs, httpStatus: $httpStatus, error: null, digest: $digest);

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

    private function notifyUptime(
        UptimeCheck $check,
        bool $down,
        ?int $latencyMs,
        ?int $httpStatus,
        ?string $error,
        AlertEmailDigest $digest,
    ): void {
        $owner = $check->user;
        if (! $owner) {
            return;
        }

        $target = $check->type === UptimeCheck::TYPE_TCP
            ? trim(($check->host ?? '').':'.($check->port ?? ''))
            : (string) ($check->url ?? '');

        if ($down) {
            $title = "{$check->name} is down";
            $parts = ["We could not reach {$check->name}."];
            $parts[] = "Target: {$target}";
            if ($httpStatus) {
                $parts[] = "HTTP status: {$httpStatus}";
            }
            if ($error) {
                $parts[] = "Error: {$error}";
            }
            if ($latencyMs !== null) {
                $parts[] = "Latency: {$latencyMs} ms";
            }
            $plain = implode("\n", $parts);
            $severity = 'critical';
        } else {
            $title = "{$check->name} is back up";
            $parts = ["{$check->name} is responding again."];
            $parts[] = "Target: {$target}";
            if ($latencyMs !== null) {
                $parts[] = "Latency: {$latencyMs} ms";
            }
            $plain = implode("\n", $parts);
            $severity = 'recovery';
        }

        $link = url('/uptime');
        $serverLabel = $check->server?->name ?: $check->name;
        $server = $check->server;
        $teamId = $check->team_id ? (int) $check->team_id : null;
        $chat = "{$title}\n{$plain}";
        $slackMeta = [
            'title' => $title,
            'body' => $plain,
            'severity' => $severity,
            'link' => $link,
            'server' => $server?->name,
            'host' => $server?->host,
            'fields' => array_filter([
                'Target' => $target,
                'HTTP status' => $httpStatus,
                'Latency' => $latencyMs !== null ? "{$latencyMs} ms" : null,
            ], static fn ($v) => $v !== null && $v !== ''),
        ];

        AuditLog::record($down ? 'uptime.down' : 'uptime.recovered', $check, [
            'name' => $check->name,
            'type' => $check->type,
            'target' => $target,
            'http_status' => $httpStatus,
            'error' => $error,
            'latency_ms' => $latencyMs,
        ], $owner);

        $router = app(OnCallAlertRouter::class);
        if ($down) {
            $router->deliverCritical(
                $teamId,
                $owner,
                OnCallEscalation::SOURCE_UPTIME,
                (int) $check->id,
                $title,
                $plain,
                $link,
                $title,
                $chat,
                "uptime.{$check->id}",
                $server,
                $digest,
            );
        } else {
            $router->deliverRecovery(
                $teamId,
                $owner,
                OnCallEscalation::SOURCE_UPTIME,
                (int) $check->id,
                $title,
                $plain,
                $link,
                $title,
                $chat,
                "uptime.{$check->id}.recovery",
                $server,
                $digest,
                $serverLabel,
                'uptime',
            );
        }

        // Legacy project webhooks when chat channels are off for this server/group
        $channels = app(\App\Services\AlertChannels::class);
        $assignee = app(\App\Services\OnCall\OnCallResolver::class)->primary($teamId, $owner);
        if (! $channels->wantsSlack($assignee, $server)) {
            $slackUrl = $check->project?->notify_slack_url
                ?: $check->server?->projects()->whereNotNull('notify_slack_url')->value('notify_slack_url');
            if (is_string($slackUrl) && $slackUrl !== '') {
                $channels->postSlack($slackUrl, $chat, "uptime.{$check->id}", $slackMeta);
            }
        }
        if (! $channels->wantsDiscord($assignee, $server)) {
            $discordUrl = $check->project?->notify_discord_url
                ?: $check->server?->projects()->whereNotNull('notify_discord_url')->value('notify_discord_url');
            if (is_string($discordUrl) && $discordUrl !== '') {
                $channels->postDiscord($discordUrl, $chat, "uptime.{$check->id}");
            }
        }

        $this->warn('  [NOTIFY] '.($down ? 'down' : 'recovered')." — {$check->name}");
    }
}
