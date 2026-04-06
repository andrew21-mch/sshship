<?php

namespace App\Console\Commands;

use App\Models\Server;
use App\Models\ServerAlertRule;
use App\Models\ServerMetric;
use App\Services\Executor\ExecutorClient;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CollectServerMetrics extends Command
{
    protected $signature   = 'servers:collect-metrics {--server= : Collect for a specific server ID only}';
    protected $description = 'SSH into every server via the executor and collect CPU, RAM, disk metrics.';

    private const SCRIPT = <<<'BASH'
set -euo pipefail

# CPU — delta between two /proc/stat samples 1 second apart (actual current usage)
get_cpu_stat() { awk '/^cpu /{print $2" "$3" "$4" "$5" "$6" "$7" "$8; exit}' /proc/stat; }
S1=$(get_cpu_stat)
sleep 1
S2=$(get_cpu_stat)
CPU=$(awk -v s1="$S1" -v s2="$S2" 'BEGIN{
    n=split(s1,a," "); split(s2,b," ")
    dt=0; for(i=1;i<=n;i++) dt+=(b[i]-a[i])
    di=b[4]-a[4]
    if(dt<=0) { printf "0.0"; exit }
    printf "%.1f", (1-(di/dt))*100
}')

# RAM — "used" = total - free - buffers - cache (actual application usage)
RAM_USED=$(free -m | awk '/^Mem:/{print $3}')
RAM_TOTAL=$(free -m | awk '/^Mem:/{print $2}')

# Disk / in GB (use 1G blocks for fractional precision)
DISK_USED=$(df --output=used -BG / | tail -1 | tr -d 'G ')
DISK_TOTAL=$(df --output=size -BG / | tail -1 | tr -d 'G ')

# Load averages
LOAD=$(awk '{print $1" "$2" "$3}' /proc/loadavg)

echo "CPU=$CPU"
echo "RAM_USED=$RAM_USED"
echo "RAM_TOTAL=$RAM_TOTAL"
echo "DISK_USED=$DISK_USED"
echo "DISK_TOTAL=$DISK_TOTAL"
echo "LOAD=$LOAD"
BASH;

    public function handle(ExecutorClient $client, NotificationService $notifications): int
    {
        $query = Server::query()->with('alertRules');
        if ($id = $this->option('server')) {
            $query->where('id', $id);
        }

        $servers = $query->get();

        if ($servers->isEmpty()) {
            $this->line('No servers found.');
            return self::SUCCESS;
        }

        foreach ($servers as $server) {
            $this->collectFor($server, $client, $notifications);
        }

        // Keep only 24 h of data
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
                'ram_used_mb'   => is_numeric($data['RAM_USED']   ?? null) ? (float) $data['RAM_USED']   : null,
                'ram_total_mb'  => is_numeric($data['RAM_TOTAL']  ?? null) ? (float) $data['RAM_TOTAL']  : null,
                'disk_used_gb'  => is_numeric($data['DISK_USED']  ?? null) ? (float) $data['DISK_USED']  : null,
                'disk_total_gb' => is_numeric($data['DISK_TOTAL'] ?? null) ? (float) $data['DISK_TOTAL'] : null,
                'load_avg'      => $data['LOAD'] ?? null,
                'recorded_at'   => now(),
            ]);

            $this->line("  [ok] #{$server->id} {$server->name}  — CPU: ".($data['CPU'] ?? '?').'%  RAM: '.($data['RAM_USED'] ?? '?').'MB');

            // Check alert rules
            $metricValues = [
                'cpu'  => is_numeric($data['CPU'] ?? null) ? (float) $data['CPU'] : null,
                'ram'  => ($metric = ServerMetric::latest('recorded_at')->where('server_id', $server->id)->first()) ? $metric->ramPercent() : null,
                'disk' => $metric ? $metric->diskPercent() : null,
            ];
            $this->checkAlerts($server, $metricValues, $notifications);
        } catch (\Throwable $e) {
            Log::warning("Metrics collection failed for server #{$server->id}: {$e->getMessage()}");
            $this->warn("  [FAIL] #{$server->id} {$server->name}: {$e->getMessage()}");
        }
    }

    private function checkAlerts(Server $server, array $values, NotificationService $notifications): void
    {
        foreach ($server->alertRules->where('enabled', true) as $rule) {
            $value = $values[$rule->metric] ?? null;
            if ($value === null) {
                continue;
            }
            if (! $rule->checkValue($value) || ! $rule->isCooledDown()) {
                continue;
            }

            $subject = "⚠ Alert: {$server->name} — {$rule->label()}";
            $body    = "Server **{$server->name}** ({$server->host}) triggered alert: {$rule->label()} (current: ".round($value, 1)."%)";

            // Reuse NotificationService with server owner settings
            $owner = $server->user;
            if ($rule->notify_email && $owner?->email) {
                try {
                    \Illuminate\Support\Facades\Mail::raw($body, fn ($m) => $m->to($owner->email)->subject($subject));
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

            $rule->update(['last_alerted_at' => now()]);
            $this->warn("  [ALERT] {$rule->label()} on {$server->name} (value: ".round($value, 1)."%)");
        }
    }
}
