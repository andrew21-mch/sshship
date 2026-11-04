<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\InAppNotification;
use App\Models\LogAlertRule;
use App\Services\AlertEmailDigest;
use App\Services\Executor\ExecutorClient;
use App\Services\PlanLimits;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class ScanLogAlerts extends Command
{
    protected $signature = 'logs:scan-alerts';
    protected $description = 'Scan Docker, PM2, and systemd logs for alert patterns.';

    public function handle(ExecutorClient $executor, AlertEmailDigest $digest): int
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\LogAlertRule> $rules */
        $rules = LogAlertRule::query()
            ->where('enabled', true)
            ->with(['server.group', 'user'])
            ->get();

        foreach ($rules as $rule) {
            $server = $rule->server;
            $user = $rule->user;
            if (! $server || ! $user) {
                continue;
            }
            if (PlanLimits::for($user)->cannot('docker_monitoring')) {
                continue;
            }
            if (! $rule->isCooledDown()) {
                continue;
            }
            if ($server->maintenance_until && $server->maintenance_until->isFuture()) {
                continue;
            }

            $window = max(1, (int) $rule->window_minutes);
            $threshold = max(1, (int) $rule->threshold_count);

            $count = $this->countMatches($executor, $server->executorSshPayload(), $rule, $window);
            if ($count < $threshold) {
                continue;
            }

            $title = "Log pattern matched on {$server->name}";
            $plain = "Found {$count} match".($count === 1 ? '' : 'es')
                ." for “{$rule->pattern}” in ".strtoupper((string) $rule->source)
                ." {$rule->target} over the last {$window} minute".($window === 1 ? '' : 's').'.';
            $link = url('/servers/'.($server->public_id ?: $server->id));
            $slackMeta = [
                'title' => $title,
                'body' => $plain,
                'severity' => 'warning',
                'link' => $link,
                'fields' => [
                    'Source' => strtoupper((string) $rule->source),
                    'Target' => (string) $rule->target,
                    'Pattern' => (string) $rule->pattern,
                    'Matches' => "{$count} in {$window}m",
                ],
            ];

            AuditLog::record('server.log_alert_triggered', $server, [
                'source' => $rule->source,
                'target' => $rule->target,
                'pattern' => $rule->pattern,
                'count' => $count,
                'window_minutes' => $window,
                'rule_id' => $rule->id,
            ], $user);

            InAppNotification::notify($user->id, 'alert', $title, $plain, $link);

            $channels = app(\App\Services\AlertChannels::class);
            if ($rule->notify_email && $channels->wantsEmail($user, $server)) {
                $digest->queue($user->id, (string) $channels->alertEmail($user, $server), $server->name, 'log', [$plain]);
            }
            $channels->notifyChat($user, "{$title}\n{$plain}", $server, "log_alert.{$rule->id}", $slackMeta);

            if ($rule->notify_slack && ! $channels->wantsSlack($user, $server)) {
                $slackUrl = $server->projects()->whereNotNull('notify_slack_url')->value('notify_slack_url');
                if ($slackUrl) {
                    $channels->postSlack($slackUrl, "{$title}\n{$plain}", "log_alert.{$rule->id}", array_merge($slackMeta, [
                        'server' => $server->name,
                        'host' => $server->host,
                    ]));
                }
            }
            if ($rule->notify_discord && ! $channels->wantsDiscord($user, $server)) {
                $discordUrl = $server->projects()->whereNotNull('notify_discord_url')->value('notify_discord_url');
                if ($discordUrl) {
                    $channels->postDiscord($discordUrl, "{$title}\n{$plain}\n{$link}", "log_alert.{$rule->id}");
                }
            }

            $rule->update(['last_alerted_at' => now()]);
            $this->warn("[ALERT] {$body}");
        }

        $digest->flush();

        return self::SUCCESS;
    }

    private function countMatches(ExecutorClient $executor, array $ssh, LogAlertRule $rule, int $windowMinutes): int
    {
        $pattern = trim((string) $rule->pattern);
        if ($pattern === '') {
            return 0;
        }

        // Use fixed-string grep (-F) and case-insensitive (-i). Count matches with wc -l.
        if ($rule->source === LogAlertRule::SOURCE_DOCKER) {
            $script =
                "set -euo pipefail\n".
                "if ! command -v docker >/dev/null 2>&1; then echo 0; exit 0; fi\n".
                "docker logs --since ".escapeshellarg("{$windowMinutes}m")." ".escapeshellarg($rule->target)." 2>&1 | grep -F -i ".escapeshellarg($pattern)." | wc -l\n";

            $res = $executor->exec($ssh, $script, 30);
            return (int) trim((string) ($res['output'] ?? '0'));
        }

        if ($rule->source === LogAlertRule::SOURCE_SYSTEMD) {
            $script =
                "set -euo pipefail\n".
                "if ! command -v journalctl >/dev/null 2>&1; then echo 0; exit 0; fi\n".
                "journalctl -u ".escapeshellarg($rule->target)." --since ".escapeshellarg("{$windowMinutes} minutes ago")." --no-pager 2>&1 | grep -F -i ".escapeshellarg($pattern)." | wc -l\n";

            $res = $executor->exec($ssh, $script, 30);
            return (int) trim((string) ($res['output'] ?? '0'));
        }

        if ($rule->source === LogAlertRule::SOURCE_PM2) {
            $lines = min(5000, max(200, $windowMinutes * 80));
            $script =
                "set -euo pipefail\n".
                "if ! command -v pm2 >/dev/null 2>&1; then echo 0; exit 0; fi\n".
                "pm2 logs ".escapeshellarg($rule->target)." --lines ".((int) $lines)." --nostream --raw 2>&1 | grep -F -i ".escapeshellarg($pattern)." | wc -l\n";

            $res = $executor->exec($ssh, $script, 30);
            return (int) trim((string) ($res['output'] ?? '0'));
        }

        return 0;
    }
}

