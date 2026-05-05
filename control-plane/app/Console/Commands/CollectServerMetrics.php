<?php

namespace App\Console\Commands;

use App\Models\Server;
use App\Models\ServerAlertRule;
use App\Models\ServerMetric;
use App\Models\InAppNotification;
use App\Services\Executor\ExecutorClient;
use App\Services\NotificationService;
use App\Services\PlanLimits;
use App\Services\DowntimeRiskService;
use App\Models\ServerDowntimeRisk;
use App\Mail\InfraDigestMail;
use App\Mail\SimpleAlertMail;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class CollectServerMetrics extends Command
{
    protected $signature   = 'servers:collect-metrics {--server= : Collect for a specific server ID only}';
    protected $description = 'SSH into every server via the executor and collect CPU, RAM, disk metrics.';

    /**
     * Accumulates infra alerts (docker/systemd) for one email per account.
     *
     * @var array<int, array{email:string, items: array<int, array{server:string, kind:string, lines: array<int, string>}>}>
     */
    private array $infraEmailDigestByUserId = [];

    private const SCRIPT = <<<'BASH'
set -euo pipefail

# CPU — delta between two /proc/stat samples 1 second apart (actual current usage + iowait + steal)
get_cpu_stat() { awk '/^cpu /{print $2" "$3" "$4" "$5" "$6" "$7" "$8; exit}' /proc/stat; }
S1=$(get_cpu_stat)
sleep 1
S2=$(get_cpu_stat)
CPU_OUT=$(awk -v s1="$S1" -v s2="$S2" 'BEGIN{
    n=split(s1,a," "); split(s2,b," ")
    dt=0; for(i=1;i<=n;i++) dt+=(b[i]-a[i])
    di=b[4]-a[4]   # idle
    dw=b[5]-a[5]   # iowait
    ds=b[7]-a[7]   # steal
    if(dt<=0) { printf "0.0"; exit }
    cpu=(1-(di/dt))*100
    iw=(dw/dt)*100
    st=(ds/dt)*100
    printf "%.1f %.1f %.1f", cpu, iw, st
}')
CPU=$(echo "$CPU_OUT" | awk '{print $1}')
CPU_IOWAIT=$(echo "$CPU_OUT" | awk '{print $2}')
CPU_STEAL=$(echo "$CPU_OUT" | awk '{print $3}')

# RAM — "used" = total - free - buffers - cache (actual application usage)
RAM_USED=$(free -m | awk '/^Mem:/{print $3}')
RAM_TOTAL=$(free -m | awk '/^Mem:/{print $2}')

# Swap
SWAP_USED=$(free -m | awk '/^Swap:/{print $3}')
SWAP_TOTAL=$(free -m | awk '/^Swap:/{print $2}')

# Disk / in GB (use 1G blocks for fractional precision)
DISK_USED=$(df --output=used -BG / | tail -1 | tr -d 'G ')
DISK_TOTAL=$(df --output=size -BG / | tail -1 | tr -d 'G ')

# Root inode usage percent
INODE_USED_PCT=$(df -i / | awk 'NR==2{gsub("%","",$5); print $5}')

# Load averages
LOAD=$(awk '{print $1" "$2" "$3}' /proc/loadavg)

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

# sectors are typically 512 bytes → KB/s = sectors*512/dt/1024 = sectors/2/dt
DISK_READ_KBPS=$(awk -v cur="$DISK_R_SECT" -v prev="${DISK_R_SECT_PREV:-0}" -v dt="$DT" 'BEGIN{printf "%.1f", (cur-prev)/dt/2}')
DISK_WRITE_KBPS=$(awk -v cur="$DISK_W_SECT" -v prev="${DISK_W_SECT_PREV:-0}" -v dt="$DT" 'BEGIN{printf "%.1f", (cur-prev)/dt/2}')

cat > "$PREV" <<EOF
TS=$NOW
NET_RX_BYTES_PREV=$NET_RX_BYTES
NET_TX_BYTES_PREV=$NET_TX_BYTES
DISK_R_SECT_PREV=$DISK_R_SECT
DISK_W_SECT_PREV=$DISK_W_SECT
EOF

echo "CPU=$CPU"
echo "CPU_IOWAIT=$CPU_IOWAIT"
echo "CPU_STEAL=$CPU_STEAL"
echo "RAM_USED=$RAM_USED"
echo "RAM_TOTAL=$RAM_TOTAL"
echo "SWAP_USED=$SWAP_USED"
echo "SWAP_TOTAL=$SWAP_TOTAL"
echo "DISK_USED=$DISK_USED"
echo "DISK_TOTAL=$DISK_TOTAL"
echo "INODE_USED_PCT=$INODE_USED_PCT"
echo "LOAD=$LOAD"
echo "NET_RX_KBPS=$NET_RX_KBPS"
echo "NET_TX_KBPS=$NET_TX_KBPS"
echo "DISK_READ_KBPS=$DISK_READ_KBPS"
echo "DISK_WRITE_KBPS=$DISK_WRITE_KBPS"

# Structured extras (base64 so we can keep them single-line)
FS_B64=$(df -P -BG -x tmpfs -x devtmpfs | tail -n +2 | base64 -w0 || true)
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

    public function handle(ExecutorClient $client, NotificationService $notifications): int
    {
        $this->infraEmailDigestByUserId = [];

        $query = Server::query()->with('alertRules');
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
            $this->collectFor($server, $client, $notifications);
        }

        $this->flushInfraEmailDigests();

        // Keep only 24 h of raw 1-min samples (rollups keep longer history)
        ServerMetric::where('recorded_at', '<', now()->subDay())->delete();

        $this->info("Done. Collected metrics for {$servers->count()} server(s).");
        return self::SUCCESS;
    }

    private function collectFor(Server $server, ExecutorClient $client, NotificationService $notifications): void
    {
        try {
            $result = $client->exec($server->executorSshPayload(), self::SCRIPT);

            if (! $result['ok']) {
                throw new \RuntimeException($result['message'] ?? 'exec failed');
            }

            $data = [];
            foreach (explode("\n", trim($result['output'])) as $line) {
                if (! str_contains($line, '=')) {
                    continue;
                }
                [$key, $val] = array_pad(explode('=', $line, 2), 2, '');
                $data[trim($key)] = trim($val);
            }

            ServerMetric::create([
                'server_id'     => $server->id,
                'cpu_percent'   => is_numeric($data['CPU']        ?? null) ? (float) $data['CPU']        : null,
                'cpu_iowait_percent' => is_numeric($data['CPU_IOWAIT'] ?? null) ? (float) $data['CPU_IOWAIT'] : null,
                'cpu_steal_percent'  => is_numeric($data['CPU_STEAL']  ?? null) ? (float) $data['CPU_STEAL']  : null,
                'ram_used_mb'   => is_numeric($data['RAM_USED']   ?? null) ? (float) $data['RAM_USED']   : null,
                'ram_total_mb'  => is_numeric($data['RAM_TOTAL']  ?? null) ? (float) $data['RAM_TOTAL']  : null,
                'swap_used_mb'  => is_numeric($data['SWAP_USED']  ?? null) ? (float) $data['SWAP_USED']  : null,
                'swap_total_mb' => is_numeric($data['SWAP_TOTAL'] ?? null) ? (float) $data['SWAP_TOTAL'] : null,
                'disk_used_gb'  => is_numeric($data['DISK_USED']  ?? null) ? (float) $data['DISK_USED']  : null,
                'disk_total_gb' => is_numeric($data['DISK_TOTAL'] ?? null) ? (float) $data['DISK_TOTAL'] : null,
                'inode_used_percent' => is_numeric($data['INODE_USED_PCT'] ?? null) ? (float) $data['INODE_USED_PCT'] : null,
                'load_avg'      => $data['LOAD'] ?? null,
                'net_rx_kbps'   => is_numeric($data['NET_RX_KBPS'] ?? null) ? (float) $data['NET_RX_KBPS'] : null,
                'net_tx_kbps'   => is_numeric($data['NET_TX_KBPS'] ?? null) ? (float) $data['NET_TX_KBPS'] : null,
                'disk_read_kbps'  => is_numeric($data['DISK_READ_KBPS'] ?? null) ? (float) $data['DISK_READ_KBPS'] : null,
                'disk_write_kbps' => is_numeric($data['DISK_WRITE_KBPS'] ?? null) ? (float) $data['DISK_WRITE_KBPS'] : null,
                'filesystems'   => $this->parseFilesystemsB64($data['FS_B64'] ?? null),
                'top_processes' => $this->parseTopB64($data['TOP_B64'] ?? null),
                'failed_services' => $this->parseFailedServicesB64($data['FAILED_B64'] ?? null),
                'recorded_at'   => now(),
            ]);

            $created = ServerMetric::query()->where('server_id', $server->id)->latest('id')->first();

            $this->line("  [ok] #{$server->id} {$server->name}  — CPU: ".($data['CPU'] ?? '?').'%  RAM: '.($data['RAM_USED'] ?? '?').'MB');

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
            $this->checkAlerts($server, $metricValues, $notifications);
        } catch (\Throwable $e) {
            Log::warning("Metrics collection failed for server #{$server->id}: {$e->getMessage()}");
            $this->warn("  [FAIL] #{$server->id} {$server->name}: {$e->getMessage()}");
        }
    }

    private function checkAlerts(Server $server, array $values, NotificationService $notifications): void
    {
        if ($server->maintenance_until && $server->maintenance_until->isFuture()) {
            return;
        }

        // Infrastructure health checks (container restarts / failed services)
        $this->checkInfraHealth($server);
        $this->checkDowntimeRisk($server);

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
                    \App\Models\AuditLog::record('server.alert_recovered', $server, [
                        'metric' => $rule->metric,
                        'operator' => $rule->operator,
                        'threshold' => $rule->threshold,
                        'value' => $evaluation['last_value'],
                        'via' => 'metrics_collector',
                    ], $owner);
                }
                continue;
            }

            if (! $evaluation['breached'] || ! $rule->isCooledDown()) {
                continue;
            }

            $subject = "⚠ Alert: {$server->name} — {$rule->label()}";
            $body    = "Server **{$server->name}** ({$server->host}) triggered alert: {$rule->label()} (current: ".round((float) $evaluation['last_value'], 1)."%)";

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
                'via' => 'metrics_collector',
            ], $owner);
            if ($rule->notify_email && $owner?->email) {
                try {
                    Mail::to($owner->email)->send(new SimpleAlertMail(
                        subjectLine: $subject,
                        title: $subject,
                        body: trim(str_replace(['**', '`'], '', $body)),
                        link: url("/servers/{$server->id}"),
                        recipientName: $owner->name ?? null,
                    ));
                } catch (\Throwable) {}
            }
            if ($rule->notify_slack) {
                $slackUrl = $owner?->servers()->where('id', $server->id)->first()?->pivot ?? null;
                // Use project-level Slack URL from any project on this server
                $slackUrl = $server->projects()->whereNotNull('notify_slack_url')->value('notify_slack_url');
                if ($slackUrl) {
                    try {
                        \Illuminate\Support\Facades\Http::post($slackUrl, ['text' => $subject."\n".$body]);
                    } catch (\Throwable) {}
                }
            }
            if ($rule->notify_discord) {
                $discordUrl = $server->projects()->whereNotNull('notify_discord_url')->value('notify_discord_url');
                if ($discordUrl) {
                    try {
                        \Illuminate\Support\Facades\Http::post($discordUrl, ['content' => $subject."\n".$body]);
                    } catch (\Throwable) {}
                }
            }

            $rule->update([
                'last_alerted_at' => now(),
                'last_state' => 'alerting',
            ]);
            $this->warn("  [ALERT] {$rule->label()} on {$server->name} (value: ".round((float) $evaluation['last_value'], 1)."%)");
        }
    }

    private function checkInfraHealth(Server $server): void
    {
        $owner = $server->user;
        $ownerEmail = $owner?->email;
        $slackUrl = $server->projects()->whereNotNull('notify_slack_url')->value('notify_slack_url');
        $discordUrl = $server->projects()->whereNotNull('notify_discord_url')->value('notify_discord_url');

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

        // systemd: failed services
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
            $title = "Docker containers unhealthy on {$server->name}";
            $lines = array_map(function (array $c): string {
                $status = trim($c['status'] ?? '');
                $suffix = $status !== '' ? " — {$status}" : '';
                return "- `{$c['name']}`: **{$c['state']}**{$suffix}";
            }, $containerNotify);
            $body = "The following containers look unhealthy:\n\n".implode("\n", $lines);

            if ($owner) {
                InAppNotification::notify($owner->id, 'alert', $title, $body, url("/servers/{$server->id}"));
            }
            if ($owner && $ownerEmail) {
                $this->queueInfraEmailLineItems($owner->id, $ownerEmail, $server->name, 'docker', $lines);
            }
            if ($slackUrl) {
                try { Http::timeout(5)->post($slackUrl, ['text' => "⚠ {$title}\n{$body}"]); } catch (\Throwable) {}
            }
            if ($discordUrl) {
                try { Http::timeout(5)->post($discordUrl, ['content' => "⚠ {$title}\n{$body}"]); } catch (\Throwable) {}
            }
        }

        if (!empty($serviceNotify)) {
            $title = "systemd services failed on {$server->name}";
            $serviceNotify = array_values(array_unique($serviceNotify));
            sort($serviceNotify);
            $lines = array_map(fn (string $u) => "- `{$u}`: **failed**", $serviceNotify);
            $body = "The following services are in failed state:\n\n".implode("\n", $lines);

            if ($owner) {
                InAppNotification::notify($owner->id, 'alert', $title, $body, url("/servers/{$server->id}"));
            }
            if ($owner && $ownerEmail) {
                $this->queueInfraEmailLineItems($owner->id, $ownerEmail, $server->name, 'systemd', $lines);
            }
            if ($slackUrl) {
                try { Http::timeout(5)->post($slackUrl, ['text' => "⚠ {$title}\n{$body}"]); } catch (\Throwable) {}
            }
            if ($discordUrl) {
                try { Http::timeout(5)->post($discordUrl, ['content' => "⚠ {$title}\n{$body}"]); } catch (\Throwable) {}
            }
        }
    }

    private function checkDowntimeRisk(Server $server): void
    {
        $owner = $server->user;
        if (! $owner || PlanLimits::for($owner)->cannot('downtime_risk')) {
            return;
        }

        $m = $server->latestMetric()->first();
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

        $title = "Downtime risk: {$server->name}";
        $lines = array_slice($eval['reasons'] ?? [], 0, 8);
        $body = "Signals indicate this server may be at risk soon:\n\n- ".implode("\n- ", $lines)."\n\nScore: ".((int) $eval['score'])."/100";

        InAppNotification::notify($owner->id, 'alert', $title, $body, url("/servers/{$server->id}"));

        // Reuse infra email digest (respects user throttle settings).
        $ownerEmail = $owner->email;
        if (is_string($ownerEmail) && $ownerEmail !== '' && $lines !== []) {
            $this->queueInfraEmailLineItems($owner->id, $ownerEmail, $server->name, 'downtime_risk', $lines);
        }

        // Optional: Slack/Discord if configured on any project on this server
        $slackUrl = $server->projects()->whereNotNull('notify_slack_url')->value('notify_slack_url');
        $discordUrl = $server->projects()->whereNotNull('notify_discord_url')->value('notify_discord_url');
        if ($slackUrl) {
            try { Http::timeout(5)->post($slackUrl, ['text' => "⚠ {$title}\n{$body}"]); } catch (\Throwable) {}
        }
        if ($discordUrl) {
            try { Http::timeout(5)->post($discordUrl, ['content' => "⚠ {$title}\n{$body}"]); } catch (\Throwable) {}
        }

        $row->forceFill([
            'last_notified_at' => now(),
            'last_notified_level' => $row->level,
        ])->save();
    }

    private function queueInfraEmailLineItems(int $userId, string $email, string $serverName, string $kind, array $lines): void
    {
        if ($lines === []) {
            return;
        }

        if (! isset($this->infraEmailDigestByUserId[$userId])) {
            $this->infraEmailDigestByUserId[$userId] = [
                'email' => $email,
                'items' => [],
            ];
        }

        $this->infraEmailDigestByUserId[$userId]['items'][] = [
            'server' => $serverName,
            'kind' => $kind,
            'lines' => array_values($lines),
        ];
    }

    private function flushInfraEmailDigests(): void
    {
        foreach ($this->infraEmailDigestByUserId as $userId => $payload) {
            $email = (string) ($payload['email'] ?? '');
            $items = $payload['items'] ?? [];
            if ($email === '' || $items === []) {
                continue;
            }

            $user = User::query()->find((int) $userId);
            if (! $user) {
                continue;
            }
            if (! ($user->infra_email_enabled ?? true)) {
                continue;
            }

            $minMinutes = (int) ($user->infra_email_digest_minutes ?? 30);
            $minMinutes = max(1, min(1440, $minMinutes));

            $throttleKey = "infra:digest:last_sent:user:{$userId}";
            $last = Cache::get($throttleKey);
            if (is_string($last) && $last !== '') {
                try {
                    $lastAt = Carbon::parse($last);
                    if ($lastAt->diffInMinutes(now()) < $minMinutes) {
                        continue;
                    }
                } catch (\Throwable) {
                    // ignore parse failures; treat as not throttled
                }
            }

            try {
                Mail::to($email)->send(new InfraDigestMail(now()->toDateTimeString(), $items, $user->name ?? null));
                Cache::forever($throttleKey, now()->toIso8601String());
            } catch (\Throwable $e) {
                Log::warning('infra digest email failed', ['user_id' => $userId, 'email' => $email, 'error' => $e->getMessage()]);
            }
        }

        $this->infraEmailDigestByUserId = [];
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
            ->latest('recorded_at')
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
            $rows[] = [
                'fs' => $fs,
                'size_gb' => (float) str_replace('G', '', $size),
                'used_gb' => (float) str_replace('G', '', $used),
                'avail_gb' => (float) str_replace('G', '', $avail),
                'use_percent' => (float) str_replace('%', '', $usePct),
                'mount' => $mount,
            ];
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
