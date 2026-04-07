<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Server;
use App\Models\ServerMetricRollup;
use App\Models\UptimeIncident;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendWeeklyReport extends Command
{
    protected $signature = 'reports:weekly';
    protected $description = 'Email a weekly monitoring + deploy summary to users.';

    public function handle(): int
    {
        $since = now()->subDays(7);

        /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\User> $users */
        $users = User::query()->whereNotNull('email')->get();

        foreach ($users as $user) {
            $servers = Server::query()->where('user_id', $user->id)->pluck('id');
            if ($servers->isEmpty()) {
                continue;
            }

            $openIncidents = UptimeIncident::query()
                ->where('status', 'open')
                ->whereHas('check', fn ($q) => $q->where('user_id', $user->id))
                ->count();

            $alertsTriggered = AuditLog::query()
                ->where('user_id', $user->id)
                ->where('event', 'server.alert_triggered')
                ->where('created_at', '>=', $since)
                ->count();

            $deploySuccess = AuditLog::query()
                ->where('user_id', $user->id)
                ->where('event', 'deploy.success')
                ->where('created_at', '>=', $since)
                ->count();
            $deployFailed = AuditLog::query()
                ->where('user_id', $user->id)
                ->where('event', 'deploy.failed')
                ->where('created_at', '>=', $since)
                ->count();

            $cpuPeak = ServerMetricRollup::query()
                ->whereIn('server_id', $servers)
                ->where('granularity', 'hour')
                ->where('period_start', '>=', $since)
                ->max('cpu_max');

            $subject = "sshship weekly report — {$since->toDateString()} to ".now()->toDateString();
            $body = implode("\n", array_filter([
                "Weekly summary",
                "Range: {$since->toDayDateTimeString()} → ".now()->toDayDateTimeString(),
                "",
                "Deployments:",
                "- Success: {$deploySuccess}",
                "- Failed : {$deployFailed}",
                "",
                "Monitoring:",
                "- Open uptime incidents: {$openIncidents}",
                "- Alerts triggered     : {$alertsTriggered}",
                "- Peak CPU (hourly max): ".($cpuPeak !== null ? round((float) $cpuPeak, 1).'%' : 'n/a'),
                "",
                "Open dashboard: ".url('/dashboard'),
            ]));

            try {
                Mail::raw($body, fn ($m) => $m->to($user->email)->subject($subject));
            } catch (\Throwable) {
                // non-fatal
            }
        }

        $this->info('Done.');
        return self::SUCCESS;
    }
}

