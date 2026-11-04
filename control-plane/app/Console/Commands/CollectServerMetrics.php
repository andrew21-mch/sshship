<?php

namespace App\Console\Commands;

use App\Models\Server;
use App\Models\ServerAlertRule;
use App\Models\ServerMetric;
use App\Models\InAppNotification;
use App\Support\ServerMetricsScript;
use App\Services\DefaultServerCriticalAlerts;
use App\Services\AlertChannels;
use App\Services\AlertEmailDigest;
use App\Services\DiskGrowthService;
use App\Services\Executor\ExecutorClient;
use App\Services\NotificationService;
use App\Services\OnCall\OnCallAlertRouter;
use App\Services\PlanLimits;
use App\Models\OnCallEscalation;
use App\Services\DowntimeRiskService;
use App\Services\ServerMetricRetention;
use App\Models\ServerDowntimeRisk;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CollectServerMetrics extends Command
{
    /**
     * PostgreSQL maps Laravel unsignedSmallInteger to signed smallint (max 32767).
     * Cap the streak so a long-down host cannot crash the collector with "smallint out of range".
     */
    public const METRICS_FAIL_STREAK_MAX = 32767;

    protected $signature   = 'servers:collect-metrics {--server= : Collect for a specific server ID only}';
    protected $description = 'SSH into every server via the executor and collect CPU, RAM, disk metrics.';

    private static function metricsScript(): string
    {
        return ServerMetricsScript::CORE.<<<'BASH'


# Network rx/tx KB/s (all non-loopback interfaces combined)
NET_RX_BYTES=$(awk -F'[: ]+' 'NR>2 && $1 !~ /^lo$/ && $1 != "" {rx+=$3} END{print rx+0}' /proc/net/dev)
NET_TX_BYTES=$(awk -F'[: ]+' 'NR>2 && $1 !~ /^lo$/ && $1 != "" {tx+=$11} END{print tx+0}' /proc/net/dev)

# Disk read/write KB/s (all physical devices)
DISK_READ_SECT=$(awk '($3 ~ /^(sd|vd|xvd|nvme)[a-z0-9]+$/){r+=$6; w+=$10} END{print r+0" "w+0}' /proc/diskstats)
DISK_R_SECT=$(echo "$DISK_READ_SECT" | awk '{print $1}')
DISK_W_SECT=$(echo "$DISK_READ_SECT" | awk '{print $2}')

PREV=/tmp/sshship-metrics-prev
NOW=$(date +%s)
if [ -f "$PREV" ]; then
  . "$PREV" || true
fi

DT=1
if [ -n "${TS:-}" ]; then
  DT=$((NOW-TS))
  if [ "$DT" -le 0 ]; then DT=1; fi
fi

NET_RX_KBPS=$(awk -v cur="$NET_RX_BYTES" -v prev="${NET_RX_BYTES_PREV:-0}" -v dt="$DT" 'BEGIN{printf "%.1f", (cur-prev)/dt/1024}')
NET_TX_KBPS=$(awk -v cur="$NET_TX_BYTES" -v prev="${NET_TX_BYTES_PREV:-0}" -v dt="$DT" 'BEGIN{printf "%.1f", (cur-prev)/dt/1024}')
DISK_READ_KBPS=$(awk -v cur="$DISK_R_SECT" -v prev="${DISK_R_SECT_PREV:-0}" -v dt="$DT" 'BEGIN{printf "%.1f", (cur-prev)/dt/2}')
DISK_WRITE_KBPS=$(awk -v cur="$DISK_W_SECT" -v prev="${DISK_W_SECT_PREV:-0}" -v dt="$DT" 'BEGIN{printf "%.1f", (cur-prev)/dt/2}')

cat > "$PREV" <<EOF
TS=$NOW
NET_RX_BYTES_PREV=$NET_RX_BYTES
NET_TX_BYTES_PREV=$NET_TX_BYTES
DISK_R_SECT_PREV=$DISK_R_SECT
DISK_W_SECT_PREV=$DISK_W_SECT
EOF

echo "NET_RX_KBPS=$NET_RX_KBPS"
echo "NET_TX_KBPS=$NET_TX_KBPS"
echo "DISK_READ_KBPS=$DISK_READ_KBPS"
echo "DISK_WRITE_KBPS=$DISK_WRITE_KBPS"

# Structured extras (base64 so we can keep them single-line)
FS_B64=$(df -P -BG -x tmpfs -x devtmpfs -x overlay -x squashfs -x fuse.portal 2>/dev/null | tail -n +2 | base64 -w0 || true)
TOP_B64=$(ps -eo pid,comm,%cpu,%mem --sort=-%cpu | head -n 6 | base64 -w0 || true)
if command -v systemctl >/dev/null 2>&1; then
  FAILED_B64=$(systemctl --no-pager --plain --state=failed --type=service 2>/dev/null | base64 -w0 || true)
else
  FAILED_B64=""
fi
echo "FS_B64=$FS_B64"
echo "TOP_B64=$TOP_B64"
echo "FAILED_B64=$FAILED_B64"
BASH;
    }

    public function handle(
        ExecutorClient $client,
        NotificationService $notifications,
        AlertEmailDigest $digest,
        ServerMetricRetention $retention,
    ): int {
        $query = Server::query()->with(['alertRules', 'group', 'user', 'systemdWatches']);
        if ($id = $this->option('server')) {
            $query->where('id', $id);
        }

        /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Server> $servers */
        $servers = $query->get();

        if ($servers->isEmpty()) {
            $this->line('No servers found.');
            return self::SUCCESS;
        }

        foreach ($servers as $server) {
            $this->collectFor($server, $client, $notifications, $digest);
        }

        $digest->flush();

        $retention->pruneExpiredRaw();
        app(DiskGrowthService::class)->pruneExpired();

        $this->info("Done. Collected metrics for {$servers->count()} server(s).");
        return self::SUCCESS;
    }

    private function collectFor(Server $server, ExecutorClient $client, NotificationService $notifications, AlertEmailDigest $digest): void
    {
        app(DefaultServerCriticalAlerts::class)->ensureFor($server);
        $server->load('alertRules');

        try {
            $result = $client->exec($server->executorSshPayload(), self::metricsScript());

            if (! $result['ok']) {
                throw new \RuntimeException($result['message'] ?? 'exec failed');
            }

            $data = ServerMetricsScript::parseOutput((string) ($result['output'] ?? ''));

            $created = ServerMetric::create([
                'server_id' => $server->id,
                ...ServerMetricsScript::metricAttributes($data),
                'net_rx_kbps'   => is_numeric($data['NET_RX_KBPS'] ?? null) ? (float) $data['NET_RX_KBPS'] : null,
                'net_tx_kbps'   => is_numeric($data['NET_TX_KBPS'] ?? null) ? (float) $data['NET_TX_KBPS'] : null,
                'disk_read_kbps'  => is_numeric($data['DISK_READ_KBPS'] ?? null) ? (float) $data['DISK_READ_KBPS'] : null,
                'disk_write_kbps' => is_numeric($data['DISK_WRITE_KBPS'] ?? null) ? (float) $data['DISK_WRITE_KBPS'] : null,
                'filesystems'   => $this->parseFilesystemsB64($data['FS_B64'] ?? null),
                'top_processes' => $this->parseTopB64($data['TOP_B64'] ?? null),
                'failed_services' => $this->parseFailedServicesB64($data['FAILED_B64'] ?? null),
                'recorded_at'   => now(),
            ]);

            if (is_array($created->filesystems) && $created->filesystems !== []) {
                $growth = app(DiskGrowthService::class);
                $growth->recordDailySnapshots($server, $created->filesystems);
                $growth->checkAndAlert($server, $digest);
            }

            $this->line("  [ok] #{$server->id} {$server->name}  — CPU: ".($data['CPU'] ?? '?').'%  RAM: '.($data['RAM_USED'] ?? '?').'MB');

            // Clear unreachable streak after a successful collect (DB-backed — survives scheduler processes)
            if ((int) $server->metrics_fail_streak > 0 || $server->unreachable_notified_at) {
                $server->forceFill([
                    'metrics_fail_streak' => 0,
                    'unreachable_notified_at' => null,
                ])->save();
                app(OnCallAlertRouter::class)->resolveQuietly(
                    $server->team_id ? (int) $server->team_id : null,
                    OnCallEscalation::SOURCE_SERVER_UNREACHABLE,
                    (int) $server->id,
                );
            }
            Cache::forget("server:unreachable:{$server->id}");
            Cache::forget("server:unreachable:notify:{$server->id}");

            // Check alert rules
            $metricValues = [
                'cpu'  => is_numeric($data['CPU'] ?? null) ? (float) $data['CPU'] : null,
                'ram'  => $created ? $created->ramPercent() : null,
                'disk' => $created ? $created->diskPercent() : null,
                'cpu_iowait' => $created?->cpu_iowait_percent,
                'cpu_steal' => $created?->cpu_steal_percent,
                'net_rx' => $created?->net_rx_kbps,
                'net_tx' => $created?->net_tx_kbps,
                'disk_read' => $created?->disk_read_kbps,
                'disk_write' => $created?->disk_write_kbps,
            ];
            $this->checkAlerts($server, $metricValues, $notifications, $digest, $created);
        } catch (\Throwable $e) {
            Log::warning("Metrics collection failed for server #{$server->id}: {$e->getMessage()}");
            $this->warn("  [FAIL] #{$server->id} {$server->name}: {$e->getMessage()}");
            try {
                $this->alertServerUnreachable($server, $e->getMessage(), $digest);
            } catch (\Throwable $alertError) {
                // Never let unreachable-alert bookkeeping abort the whole schedule run.
                Log::error("Unreachable alert handling failed for server #{$server->id}: {$alertError->getMessage()}");
                $this->error("  [alert-fail] #{$server->id}: {$alertError->getMessage()}");
            }
        }
    }

    /**
     * Critical alert when SSH/metrics collection fails (server unreachable / can't be reached).
     *
     * Requires several consecutive failures before the first email, then at most once per
     * the owner's cooldown window while still down. Streak + notify claim are atomic so
     * overlapping collectors cannot spam a mail every minute.
     */
    private function alertServerUnreachable(Server $server, string $reason, AlertEmailDigest $digest): void
    {
        if ($server->maintenance_until && $server->maintenance_until->isFuture()) {
            return;
        }

        $owner = $server->user;
        if (! $owner) {
            return;
        }

        $failThreshold = 3;
        $cooldownMinutes = max(60, min(10080, (int) ($owner->unreachable_alert_cooldown_minutes ?? 360)));

        // Atomic capped streak bump (avoids stale counters + PostgreSQL smallint overflow).
        Server::query()
            ->whereKey($server->id)
            ->where('metrics_fail_streak', '<', self::METRICS_FAIL_STREAK_MAX)
            ->increment('metrics_fail_streak');
        $server->refresh();
        $streak = min(self::METRICS_FAIL_STREAK_MAX, (int) $server->metrics_fail_streak);

        if ($streak < $failThreshold) {
            $this->line("  [skip] #{$server->id} unreachable streak {$streak}/{$failThreshold} — not notifying yet");

            return;
        }

        // Atomic claim: only one process may send inside the cooldown window.
        $claimed = Server::query()
            ->whereKey($server->id)
            ->where(function ($q) use ($cooldownMinutes) {
                $q->whereNull('unreachable_notified_at')
                    ->orWhere('unreachable_notified_at', '<=', now()->subMinutes($cooldownMinutes));
            })
            ->update(['unreachable_notified_at' => now()]);

        if ($claimed === 0) {
            $this->line('  [skip] #'.$server->id.' unreachable cooldown active — not notifying again yet');

            return;
        }

        $server->unreachable_notified_at = now();

        // Keep legacy cache keys in sync for any UI that still reads them.
        Cache::put("server:unreachable:notify:{$server->id}", true, now()->addMinutes($cooldownMinutes));
        Cache::put("server:unreachable:{$server->id}", true, now()->addHours(6));

        $reminderLabel = $this->unreachableCooldownLabel($cooldownMinutes);
        $title = "Cannot reach {$server->name}";
        $plain = "sshship could not connect to {$server->name} ({$server->host}:{$server->port}) to collect metrics.\n\n"
            ."Reason: {$reason}\n\n"
            ."This failed {$streak} times in a row. You will get at most one reminder every {$reminderLabel} while it stays down.\n\n"
            .'Check SSH access, firewall rules, and that the server is online.';
        $link = url('/servers/'.($server->public_id ?: $server->id));

        \App\Models\AuditLog::record('server.unreachable', $server, [
            'reason' => $reason,
            'severity' => 'critical',
            'via' => 'metrics_collector',
            'fail_streak' => $streak,
            'cooldown_minutes' => $cooldownMinutes,
        ], $owner);

        app(OnCallAlertRouter::class)->deliverCritical(
            $server->team_id ? (int) $server->team_id : null,
            $owner,
            OnCallEscalation::SOURCE_SERVER_UNREACHABLE,
            (int) $server->id,
            $title,
            $plain,
            $link,
            $title,
            "{$title}\n{$plain}",
            "server.unreachable.{$server->id}",
            $server,
            $digest,
        );

        $this->warn("  [CRITICAL] Unreachable alert sent for {$server->name}");
    }

    private function unreachableCooldownLabel(int $minutes): string
    {
        if ($minutes % 1440 === 0) {
            $days = intdiv($minutes, 1440);

            return $days === 1 ? 'day' : "{$days} days";
        }
        if ($minutes % 60 === 0) {
            $hours = intdiv($minutes, 60);

            return $hours === 1 ? 'hour' : "{$hours} hours";
        }

        return "{$minutes} minutes";
    }

    private function checkAlerts(
        Server $server,
        array $values,
        NotificationService $notifications,
        AlertEmailDigest $digest,
        ?ServerMetric $latestMetric = null,
    ): void {
        if ($server->maintenance_until && $server->maintenance_until->isFuture()) {
            return;
        }

        // Infrastructure health checks (container restarts / failed services)
        $this->checkInfraHealth($server, $digest);
        $this->checkSystemdWatches($server, $digest);
        $this->checkDowntimeRisk($server, $digest, $latestMetric);

        foreach ($server->alertRules->where('enabled', true) as $rule) {
            if ($rule->snoozed_until && $rule->snoozed_until->isFuture()) {
                continue;
            }

            $evaluation = $this->evaluateRule($server, $rule);
            $rule->forceFill([
                'last_value' => $evaluation['last_value'],
                'last_evaluated_at' => now(),
            ])->save();

            // Recovery
            if (! $evaluation['breached'] && $rule->last_state === 'alerting') {
                $rule->update(['last_state' => 'ok']);
                if ($rule->notify_recovery) {
                    $owner = $server->user;
                    $metricLabel = $this->metricDisplayName($rule->metric);
                    $current = is_numeric($evaluation['last_value'])
                        ? round((float) $evaluation['last_value'], 1).'%'
                        : null;
                    $subject = "{$metricLabel} is back to normal on {$server->name}";
                    $plain = $current !== null
                        ? "{$metricLabel} is now at {$current}. The earlier alert on {$server->name} ({$server->host}) has cleared."
                        : "{$metricLabel} on {$server->name} ({$server->host}) is back within your limit. The earlier alert has cleared.";
                    $link = url('/servers/'.($server->public_id ?: $server->id));

                    \App\Models\AuditLog::record('server.alert_recovered', $server, [
                        'metric' => $rule->metric,
                        'operator' => $rule->operator,
                        'threshold' => $rule->threshold,
                        'value' => $evaluation['last_value'],
                        'via' => 'metrics_collector',
                    ], $owner);

                    if ($owner) {
                        InAppNotification::notify(
                            $owner->id,
                            'alert',
                            $subject,
                            $plain,
                            $link
                        );
                    }

                    if ($rule->notify_email && $owner && app(AlertChannels::class)->wantsEmail($owner, $server)) {
                        $digest->queue(
                            $owner->id,
                            (string) app(AlertChannels::class)->alertEmail($owner, $server),
                            $server->name,
                            'recovery',
                            [$plain],
                        );
                    }
                    if ($owner) {
                        app(AlertChannels::class)->notifyChat(
                            $owner,
                            "{$subject}\n{$plain}",
                            $server,
                            "server.alert_recovered.{$rule->id}",
                            [
                                'title' => $subject,
                                'body' => $plain,
                                'severity' => 'recovery',
                                'link' => $link,
                                'fields' => [
                                    'Metric' => $metricLabel,
                                    'Current' => $current,
                                    'Rule' => $rule->label(),
                                ],
                            ],
                        );
                    }
                    if ($rule->notify_slack) {
                        $slackUrl = $server->projects()->whereNotNull('notify_slack_url')->value('notify_slack_url');
                        if ($slackUrl && $owner && ! app(AlertChannels::class)->wantsSlack($owner, $server)) {
                            app(AlertChannels::class)->postSlack(
                                $slackUrl,
                                "{$subject}\n{$plain}",
                                "server.alert_recovered.{$rule->id}",
                                [
                                    'title' => $subject,
                                    'body' => $plain,
                                    'severity' => 'recovery',
                                    'server' => $server->name,
                                    'host' => $server->host,
                                    'link' => $link,
                                    'fields' => [
                                        'Metric' => $metricLabel,
                                        'Current' => $current,
                                        'Rule' => $rule->label(),
                                    ],
                                ],
                            );
                        }
                    }
                    if ($rule->notify_discord) {
                        $discordUrl = $server->projects()->whereNotNull('notify_discord_url')->value('notify_discord_url');
                        if ($discordUrl && $owner && ! app(AlertChannels::class)->wantsDiscord($owner, $server)) {
                            app(AlertChannels::class)->postDiscord(
                                $discordUrl,
                                "{$subject}\n{$plain}\n{$link}",
                                "server.alert_recovered.{$rule->id}",
                            );
                        }
                    }
                }
                continue;
            }

            if (! $evaluation['breached'] || ! $rule->isCooledDown()) {
                continue;
            }

            $isCritical = in_array($rule->metric, ['cpu', 'ram', 'disk'], true)
                && $rule->operator === 'gt'
                && (float) ($rule->threshold_value ?? $rule->threshold) >= 90;

            $metricLabel = $this->metricDisplayName($rule->metric);
            $current = round((float) $evaluation['last_value'], 1);
            $threshold = is_numeric($rule->threshold_value) ? (float) $rule->threshold_value : (float) $rule->threshold;
            $direction = $rule->operator === 'gt' ? 'above' : 'below';
            $unit = $rule->threshold_unit ?: '%';
            $subject = $isCritical
                ? "{$metricLabel} is critically high on {$server->name}"
                : "{$metricLabel} crossed your limit on {$server->name}";
            if (($rule->kind ?: 'threshold') === 'rate_of_change') {
                $subject = "{$metricLabel} changed too fast on {$server->name}";
            }
            $plain = "{$metricLabel} is at {$current}{$unit} on {$server->name} ({$server->host}). "
                ."Your alert fires when it goes {$direction} {$threshold}{$unit}"
                .(($rule->kind ?: 'threshold') === 'rate_of_change' ? ' over the watched window' : '')
                .'.';
            $link = url('/servers/'.($server->public_id ?: $server->id));

            // Reuse NotificationService with server owner settings
            $owner = $server->user;
            \App\Models\AuditLog::record('server.alert_triggered', $server, [
                'metric' => $rule->metric,
                'operator' => $rule->operator,
                'threshold' => $rule->threshold,
                'value' => round((float) $evaluation['last_value'], 2),
                'kind' => $rule->kind,
                'window_minutes' => $rule->window_minutes,
                'breach_count' => $rule->breach_count,
                'severity' => $isCritical ? 'critical' : 'warning',
                'via' => 'metrics_collector',
            ], $owner);

            if ($owner) {
                InAppNotification::notify(
                    $owner->id,
                    $isCritical ? 'critical' : 'alert',
                    $subject,
                    $plain,
                    $link
                );
            }

            if ($rule->notify_email && $owner && app(AlertChannels::class)->wantsEmail($owner, $server)) {
                // Host CPU/RAM/disk join the account digest so multi-server
                // accounts are not flooded with one email per server.
                // Unreachable / uptime / health downs stay immediate via sendCritical elsewhere.
                $digest->queue(
                    $owner->id,
                    (string) app(AlertChannels::class)->alertEmail($owner, $server),
                    $server->name,
                    $isCritical ? 'critical_metric' : 'metric',
                    [$plain],
                );
            }
            if ($owner) {
                app(AlertChannels::class)->notifyChat(
                    $owner,
                    "{$subject}\n{$plain}",
                    $server,
                    "server.alert.{$rule->id}",
                    [
                        'title' => $subject,
                        'body' => $plain,
                        'severity' => $isCritical ? 'critical' : 'warning',
                        'link' => $link,
                        'fields' => [
                            'Metric' => $metricLabel,
                            'Current' => "{$current}{$unit}",
                            'Limit' => "{$direction} {$threshold}{$unit}",
                            'Rule' => $rule->label(),
                        ],
                    ],
                );
            }
            if ($rule->notify_slack) {
                $slackUrl = $server->projects()->whereNotNull('notify_slack_url')->value('notify_slack_url');
                if ($slackUrl && $owner && ! app(AlertChannels::class)->wantsSlack($owner, $server)) {
                    app(AlertChannels::class)->postSlack(
                        $slackUrl,
                        "{$subject}\n{$plain}",
                        "server.alert.{$rule->id}",
                        [
                            'title' => $subject,
                            'body' => $plain,
                            'severity' => $isCritical ? 'critical' : 'warning',
                            'server' => $server->name,
                            'host' => $server->host,
                            'link' => $link,
                            'fields' => [
                                'Metric' => $metricLabel,
                                'Current' => "{$current}{$unit}",
                                'Limit' => "{$direction} {$threshold}{$unit}",
                                'Rule' => $rule->label(),
                            ],
                        ],
                    );
                }
            }
            if ($rule->notify_discord) {
                $discordUrl = $server->projects()->whereNotNull('notify_discord_url')->value('notify_discord_url');
                if ($discordUrl && $owner && ! app(AlertChannels::class)->wantsDiscord($owner, $server)) {
                    app(AlertChannels::class)->postDiscord(
                        $discordUrl,
                        "{$subject}\n{$plain}\n{$link}",
                        "server.alert.{$rule->id}",
                    );
                }
            }

            $rule->update([
                'last_alerted_at' => now(),
                'last_state' => 'alerting',
            ]);
            $this->warn("  [ALERT] {$rule->label()} on {$server->name} (value: ".round((float) $evaluation['last_value'], 1)."%)");
        }
    }

    private function checkInfraHealth(Server $server, AlertEmailDigest $digest): void
    {
        $owner = $server->user;
        $channels = app(AlertChannels::class);
        $ownerEmail = ($owner && $channels->wantsEmail($owner, $server))
            ? $channels->alertEmail($owner, $server)
            : null;

        if (! $owner || PlanLimits::for($owner)->cannot('docker_monitoring')) {
            return;
        }

        $ignoreDocker = $server->infraIgnoreDockerNames();
        $ignoreSystemd = $server->infraIgnoreSystemdUnits();

        $containerNotify = [];
        $serviceNotify = [];

        // Containers: restarting/exited
        try {
            $script = <<<'BASH'
set -euo pipefail
if ! command -v docker >/dev/null 2>&1; then exit 0; fi
docker ps -a --format '{{.Names}}|{{.State}}|{{.Status}}'
BASH;
            $res = app(\App\Services\Executor\ExecutorClient::class)->exec($server->executorSshPayload(), $script, 20);
            if (($res['ok'] ?? false) && is_string($res['output'] ?? null)) {
                foreach (preg_split("/\r?\n/", trim($res['output'])) as $line) {
                    $line = trim((string) $line);
                    if ($line === '') continue;
                    [$name, $state, $status] = array_pad(explode('|', $line, 3), 3, '');
                    if (in_array($name, $ignoreDocker, true)) {
                        continue;
                    }
                    if (in_array($state, ['restarting', 'exited', 'dead'], true)) {
                        $cooldownKey = "infra:container:{$server->id}:{$name}:{$state}";
                        $shouldNotify = ! Cache::has($cooldownKey);
                        if ($shouldNotify) {
                            Cache::put($cooldownKey, true, now()->addMinutes(30));
                        }

                        \App\Models\AuditLog::record('server.container_unhealthy', $server, [
                            'container' => $name,
                            'state' => $state,
                            'status' => $status,
                            'notified' => $shouldNotify,
                        ], $server->user);

                        if ($shouldNotify) {
                            $containerNotify[] = [
                                'name' => (string) $name,
                                'state' => (string) $state,
                                'status' => (string) $status,
                            ];
                        }
                    }
                }
            }
        } catch (\Throwable) {}

        // PM2: processes that left "online"
        $pm2Notify = [];
        try {
            $script = <<<'BASH'
set -euo pipefail
if ! command -v pm2 >/dev/null 2>&1; then exit 0; fi
pm2 jlist 2>/dev/null || echo '[]'
BASH;
            $res = app(\App\Services\Executor\ExecutorClient::class)->exec($server->executorSshPayload(), $script, 20);
            if (($res['ok'] ?? false) && is_string($res['output'] ?? null)) {
                $rows = json_decode(trim($res['output']), true);
                if (is_array($rows)) {
                    foreach ($rows as $row) {
                        if (! is_array($row)) {
                            continue;
                        }
                        $name = trim((string) ($row['name'] ?? ''));
                        if ($name === '') {
                            continue;
                        }
                        $env = is_array($row['pm2_env'] ?? null) ? $row['pm2_env'] : [];
                        $status = strtolower((string) ($env['status'] ?? ''));
                        if ($status === '' || $status === 'online') {
                            continue;
                        }
                        $cooldownKey = "infra:pm2:{$server->id}:{$name}:{$status}";
                        $shouldNotify = ! Cache::has($cooldownKey);
                        if ($shouldNotify) {
                            Cache::put($cooldownKey, true, now()->addMinutes(30));
                        }

                        \App\Models\AuditLog::record('server.pm2_unhealthy', $server, [
                            'process' => $name,
                            'status' => $status,
                            'notified' => $shouldNotify,
                        ], $server->user);

                        if ($shouldNotify) {
                            $pm2Notify[] = [
                                'name' => $name,
                                'status' => $status,
                            ];
                        }
                    }
                }
            }
        } catch (\Throwable) {
        }

        // systemd: failed services (secondary — kept quiet unless something is already failed)
        try {
            $script = <<<'BASH'
set -euo pipefail
if ! command -v systemctl >/dev/null 2>&1; then exit 0; fi
systemctl --no-pager --plain --state=failed --type=service | awk 'NF{print $1}' | grep '\.service$' || true
BASH;
            $res = app(\App\Services\Executor\ExecutorClient::class)->exec($server->executorSshPayload(), $script, 20);
            if (($res['ok'] ?? false) && is_string($res['output'] ?? null)) {
                foreach (preg_split("/\r?\n/", trim($res['output'])) as $unit) {
                    $unit = trim((string) $unit);
                    if ($unit === '') continue;
                    if (in_array($unit, $ignoreSystemd, true)) {
                        continue;
                    }
                    $cooldownKey = "infra:service_failed:{$server->id}:{$unit}";
                    $shouldNotify = ! Cache::has($cooldownKey);
                    if ($shouldNotify) {
                        Cache::put($cooldownKey, true, now()->addMinutes(60));
                    }

                    \App\Models\AuditLog::record('server.service_failed', $server, [
                        'unit' => $unit,
                        'notified' => $shouldNotify,
                    ], $server->user);

                    if ($shouldNotify) {
                        $serviceNotify[] = (string) $unit;
                    }
                }
            }
        } catch (\Throwable) {}

        // Group notifications to avoid email spam
        if (!empty($containerNotify)) {
            $title = "Docker containers need attention on {$server->name}";
            $lines = array_map(function (array $c): string {
                $status = trim($c['status'] ?? '');
                $suffix = $status !== '' ? " — {$status}" : '';
                return "- `{$c['name']}`: **{$c['state']}**{$suffix}";
            }, $containerNotify);
            $body = "These containers are not healthy:\n\n".implode("\n", $lines);
            $link = url('/servers/'.($server->public_id ?: $server->id));
            $plain = trim(str_replace(['**', '`'], '', $body));

            if ($owner) {
                InAppNotification::notify($owner->id, 'alert', $title, $plain, $link);
            }
            if ($owner && $ownerEmail) {
                $digest->queue($owner->id, $ownerEmail, $server->name, 'docker', $lines);
            }
            $channels->notifyChat($owner, "{$title}\n{$plain}", $server, "infra.docker.{$server->id}", [
                'title' => $title,
                'body' => $body,
                'severity' => 'warning',
                'link' => $link,
            ]);
        }

        if (! empty($pm2Notify)) {
            $title = "PM2 processes are not online on {$server->name}";
            $lines = array_map(function (array $p): string {
                return "- `{$p['name']}`: **{$p['status']}**";
            }, $pm2Notify);
            $body = "These PM2 processes stopped or crashed:\n\n".implode("\n", $lines);
            $link = url('/servers/'.($server->public_id ?: $server->id));
            $plain = trim(str_replace(['**', '`'], '', $body));

            if ($owner) {
                InAppNotification::notify($owner->id, 'alert', $title, $plain, $link);
            }
            if ($owner && $ownerEmail) {
                $digest->queue($owner->id, $ownerEmail, $server->name, 'pm2', $lines);
            }
            $channels->notifyChat($owner, "{$title}\n{$plain}", $server, "infra.pm2.{$server->id}", [
                'title' => $title,
                'body' => $body,
                'severity' => 'warning',
                'link' => $link,
            ]);
        }

        if (!empty($serviceNotify)) {
            $title = "systemd services failed on {$server->name}";
            $serviceNotify = array_values(array_unique($serviceNotify));
            sort($serviceNotify);
            $lines = array_map(fn (string $u) => "- `{$u}`: **failed**", $serviceNotify);
            $body = "These services are in a failed state:\n\n".implode("\n", $lines);
            $link = url('/servers/'.($server->public_id ?: $server->id));
            $plain = trim(str_replace(['**', '`'], '', $body));

            if ($owner) {
                InAppNotification::notify($owner->id, 'alert', $title, $plain, $link);
            }
            if ($owner && $ownerEmail) {
                $digest->queue($owner->id, $ownerEmail, $server->name, 'systemd', $lines);
            }
            $channels->notifyChat($owner, "{$title}\n{$plain}", $server, "infra.systemd.{$server->id}", [
                'title' => $title,
                'body' => $body,
                'severity' => 'warning',
                'link' => $link,
            ]);
        }
    }

    /**
     * Alert when a watched systemd unit is not ActiveState=active.
     * Cooldown reuses the account unreachable reminder interval (default 6h).
     */
    private function checkSystemdWatches(Server $server, AlertEmailDigest $digest): void
    {
        $owner = $server->user;
        if (! $owner || PlanLimits::for($owner)->cannot('docker_monitoring')) {
            return;
        }

        $watches = $server->relationLoaded('systemdWatches')
            ? $server->systemdWatches->where('enabled', true)->values()
            : $server->systemdWatches()->where('enabled', true)->get();

        if ($watches->isEmpty()) {
            return;
        }

        $units = $watches->pluck('unit')->filter()->unique()->values()->all();
        if ($units === []) {
            return;
        }

        $escaped = array_map(static fn (string $u) => escapeshellarg($u), $units);
        $list = implode(' ', $escaped);
        $script = <<<BASH
set -euo pipefail
if ! command -v systemctl >/dev/null 2>&1; then exit 0; fi
for u in {$list}; do
  state=\$(systemctl is-active "\$u" 2>/dev/null || true)
  [ -z "\$state" ] && state=unknown
  printf '%s=%s\\n' "\$u" "\$state"
done
BASH;

        $states = [];
        try {
            $res = app(\App\Services\Executor\ExecutorClient::class)->exec($server->executorSshPayload(), $script, 20);
            if (($res['ok'] ?? false) && is_string($res['output'] ?? null)) {
                foreach (preg_split("/\r?\n/", trim($res['output'])) as $line) {
                    $line = trim((string) $line);
                    if ($line === '' || ! str_contains($line, '=')) {
                        continue;
                    }
                    [$unit, $state] = array_pad(explode('=', $line, 2), 2, 'unknown');
                    $unit = trim((string) $unit);
                    $state = strtolower(trim((string) $state));
                    if ($unit !== '') {
                        $states[$unit] = $state !== '' ? $state : 'unknown';
                    }
                }
            }
        } catch (\Throwable) {
            return;
        }

        if ($states === []) {
            return;
        }

        $channels = app(AlertChannels::class);
        $cooldownMinutes = max(60, (int) ($owner->unreachable_alert_cooldown_minutes ?? 360));
        $link = url('/servers/'.($server->public_id ?: $server->id));

        foreach ($watches as $watch) {
            /** @var \App\Models\ServerSystemdWatch $watch */
            $state = $states[$watch->unit] ?? null;
            if ($state === null) {
                continue;
            }

            if ($state === 'active') {
                if ($watch->is_down) {
                    $watch->forceFill([
                        'is_down' => false,
                        'last_state' => 'active',
                        'last_alerted_at' => null,
                    ])->save();

                    $title = "{$watch->unit} is running again on {$server->name}";
                    $plain = "The service {$watch->unit} is active again on {$server->name}.";

                    InAppNotification::notify($owner->id, 'alert', $title, $plain, $link);
                    $digest->sendCritical(
                        $owner,
                        $title,
                        $title,
                        $plain,
                        $link,
                        $server,
                    );
                    $channels->notifyChat(
                        $owner,
                        "{$title}\n{$plain}",
                        $server,
                        "systemd.watch.recovery.{$server->id}.{$watch->unit}",
                        [
                            'title' => $title,
                            'body' => $plain,
                            'severity' => 'recovery',
                            'link' => $link,
                            'fields' => ['Service' => $watch->unit],
                        ],
                    );
                    $this->info("  [OK] {$watch->unit} recovered on {$server->name}");
                } elseif ($watch->last_state !== 'active') {
                    $watch->forceFill(['last_state' => 'active', 'is_down' => false])->save();
                }

                continue;
            }

            // Not active — claim alert inside cooldown window.
            $claimed = \App\Models\ServerSystemdWatch::query()
                ->whereKey($watch->id)
                ->where('enabled', true)
                ->where(function ($q) use ($cooldownMinutes) {
                    $q->whereNull('last_alerted_at')
                        ->orWhere('last_alerted_at', '<=', now()->subMinutes($cooldownMinutes));
                })
                ->update([
                    'is_down' => true,
                    'last_state' => $state,
                    'last_alerted_at' => now(),
                ]);

            if ($claimed === 0) {
                if (! $watch->is_down || $watch->last_state !== $state) {
                    $watch->forceFill(['is_down' => true, 'last_state' => $state])->save();
                }
                $this->line("  [skip] #{$server->id} watch {$watch->unit} cooldown active");

                continue;
            }

            $watch->is_down = true;
            $watch->last_state = $state;
            $watch->last_alerted_at = now();

            $reminderLabel = $this->unreachableCooldownLabel($cooldownMinutes);
            $title = "{$watch->unit} stopped on {$server->name}";
            $plain = "The service {$watch->unit} is {$state} on {$server->name}. It should be active.\n\n"
                ."You will get at most one reminder every {$reminderLabel} while it stays down.\n\n"
                .'Check the service on the server, then confirm it is running again.';

            \App\Models\AuditLog::record('server.systemd_watch_down', $server, [
                'unit' => $watch->unit,
                'state' => $state,
                'cooldown_minutes' => $cooldownMinutes,
            ], $owner);

            InAppNotification::notify($owner->id, 'critical', $title, $plain, $link);
            $digest->sendCritical(
                $owner,
                $title,
                $title,
                $plain,
                $link,
                $server,
            );
            $channels->notifyChat(
                $owner,
                "{$title}\n{$plain}",
                $server,
                "systemd.watch.{$server->id}.{$watch->unit}",
                [
                    'title' => $title,
                    'body' => $plain,
                    'severity' => 'critical',
                    'link' => $link,
                    'fields' => [
                        'Service' => $watch->unit,
                        'State' => $state,
                    ],
                ],
            );
            $this->warn("  [CRITICAL] {$watch->unit} is {$state} on {$server->name}");
        }
    }

    private function checkDowntimeRisk(Server $server, AlertEmailDigest $digest, ?ServerMetric $latestMetric = null): void
    {
        $owner = $server->user;
        if (! $owner || PlanLimits::for($owner)->cannot('downtime_risk')) {
            return;
        }

        $m = $latestMetric ?? $server->latestMetric;
        $eval = app(DowntimeRiskService::class)->evaluate($m);

        /** @var ServerDowntimeRisk $row */
        $row = ServerDowntimeRisk::query()->firstOrCreate(['server_id' => $server->id], [
            'score' => 0,
            'level' => 'ok',
        ]);

        $row->forceFill([
            'score' => (int) $eval['score'],
            'level' => (string) $eval['level'],
            'reasons' => $eval['reasons'],
            'last_computed_at' => now(),
        ])->save();

        if (($eval['level'] ?? 'ok') === 'ok') {
            return;
        }

        // Notify at most once per 60 minutes per server (and always when level escalates).
        $cooldownKey = "downtime:risk:last:{$server->id}";
        $cooldown = Cache::has($cooldownKey);

        $escalated = $row->last_notified_level && $row->last_notified_level !== $row->level;
        $shouldNotify = (! $cooldown) || $escalated;

        if (! $shouldNotify) {
            return;
        }

        Cache::put($cooldownKey, true, now()->addMinutes(60));

        $title = "{$server->name} may go down soon";
        $lines = array_slice($eval['reasons'] ?? [], 0, 8);
        $score = (int) $eval['score'];
        $body = "sshship saw warning signs on this server:\n\n- ".implode("\n- ", $lines)."\n\nRisk score: {$score}/100.";
        $plain = trim(str_replace(['**', '`'], '', $body));
        $link = url('/servers/'.($server->public_id ?: $server->id));

        InAppNotification::notify($owner->id, 'alert', $title, $plain, $link);

        $channels = app(AlertChannels::class);
        if ($channels->wantsEmail($owner, $server) && $lines !== []) {
            $digest->queue($owner->id, (string) $channels->alertEmail($owner, $server), $server->name, 'downtime_risk', $lines);
        }
        $channels->notifyChat($owner, "{$title}\n{$plain}", $server, "downtime_risk.{$server->id}", [
            'title' => $title,
            'body' => $body,
            'severity' => 'warning',
            'link' => $link,
            'fields' => ['Risk score' => "{$score}/100"],
        ]);

        $row->forceFill([
            'last_notified_at' => now(),
            'last_notified_level' => $row->level,
        ])->save();
    }

    private function metricDisplayName(string $metric): string
    {
        return match (strtolower($metric)) {
            'cpu' => 'CPU',
            'ram', 'memory' => 'Memory',
            'disk' => 'Disk',
            'swap' => 'Swap',
            'load' => 'Load average',
            default => strtoupper($metric),
        };
    }

    /**
     * @return array{breached:bool,last_value:?float}
     */
    private function evaluateRule(Server $server, ServerAlertRule $rule): array
    {
        $kind = $rule->kind ?: 'threshold';

        $window = max(1, (int) ($rule->window_minutes ?: 1));
        $need   = max(1, (int) ($rule->breach_count ?: 1));
        $need   = min($need, $window);

        // 1 sample per minute; fetch the last N rows.
        $samples = ServerMetric::query()
            ->where('server_id', $server->id)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->limit(max($window, (int) ($rule->roc_minutes ?: 0) * 2))
            ->get();

        if ($samples->isEmpty()) {
            return ['breached' => false, 'last_value' => null];
        }

        $pctFor = function (ServerMetric $m) use ($rule): float {
            return match ($rule->metric) {
                'cpu' => (float) ($m->cpu_percent ?? 0),
                'ram' => $m->ramPercent(),
                'disk' => $m->diskPercent(),
                default => 0.0,
            };
        };

        $latestValue = $pctFor($samples->first());

        if ($kind === 'rate_of_change') {
            $mins = max(2, (int) ($rule->roc_minutes ?: $window));
            $needRows = $mins * 2;
            if ($samples->count() < $needRows) {
                return ['breached' => false, 'last_value' => $latestValue];
            }

            $current = $samples->take($mins)->map($pctFor)->avg();
            $previous = $samples->slice($mins, $mins)->map($pctFor)->avg();
            $delta = (float) ($current - $previous);

            $threshold = (float) ($rule->roc_threshold ?? $rule->threshold);
            $breached = $rule->operator === 'gt'
                ? $delta > $threshold
                : $delta < (-1 * $threshold);

            return ['breached' => $breached, 'last_value' => $latestValue];
        }

        $windowSamples = $samples->take($window)->map($pctFor)->values();
        $breaches = $windowSamples->filter(fn ($v) => $rule->checkValue((float) $v))->count();

        return ['breached' => $breaches >= $need, 'last_value' => $latestValue];
    }

    private function parseFilesystemsB64(?string $b64): ?array
    {
        $b64 = is_string($b64) ? trim($b64) : '';
        if ($b64 === '') {
            return null;
        }
        $raw = base64_decode($b64, true);
        if ($raw === false) {
            return null;
        }
        $rows = [];
        foreach (preg_split("/\r?\n/", trim($raw)) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = preg_split('/\s+/', $line);
            if (!is_array($parts) || count($parts) < 6) {
                continue;
            }
            [$fs, $size, $used, $avail, $usePct, $mount] = array_slice($parts, 0, 6);
            $row = [
                'fs' => $fs,
                'size_gb' => (float) str_replace('G', '', $size),
                'used_gb' => (float) str_replace('G', '', $used),
                'avail_gb' => (float) str_replace('G', '', $avail),
                'use_percent' => (float) str_replace('%', '', $usePct),
                'mount' => $mount,
            ];
            if (! app(DiskGrowthService::class)->isTrackableMount($row)) {
                continue;
            }
            $rows[] = $row;
        }
        return $rows ?: null;
    }

    private function parseTopB64(?string $b64): ?array
    {
        $b64 = is_string($b64) ? trim($b64) : '';
        if ($b64 === '') {
            return null;
        }
        $raw = base64_decode($b64, true);
        if ($raw === false) {
            return null;
        }

        $lines = array_values(array_filter(array_map('trim', preg_split("/\r?\n/", trim($raw)) ?: [])));
        if (count($lines) <= 1) {
            return null;
        }
        // skip header
        $rows = [];
        foreach (array_slice($lines, 1) as $line) {
            $parts = preg_split('/\s+/', $line);
            if (!is_array($parts) || count($parts) < 4) {
                continue;
            }
            [$pid, $comm, $cpu, $mem] = array_slice($parts, 0, 4);
            $rows[] = [
                'pid' => (int) $pid,
                'comm' => (string) $comm,
                'cpu' => (float) $cpu,
                'mem' => (float) $mem,
            ];
        }
        return $rows ?: null;
    }

    private function parseFailedServicesB64(?string $b64): ?array
    {
        $b64 = is_string($b64) ? trim($b64) : '';
        if ($b64 === '') {
            return null;
        }
        $raw = base64_decode($b64, true);
        if ($raw === false) {
            return null;
        }
        $lines = array_values(array_filter(array_map('trim', preg_split("/\r?\n/", trim($raw)) ?: [])));
        if ($lines === []) {
            return null;
        }
        $units = [];
        foreach ($lines as $line) {
            if (!str_contains($line, '.service')) {
                continue;
            }
            $parts = preg_split('/\s+/', $line);
            if (is_array($parts) && isset($parts[0]) && str_ends_with($parts[0], '.service')) {
                $units[] = $parts[0];
            }
        }
        return $units ?: null;
    }
}
