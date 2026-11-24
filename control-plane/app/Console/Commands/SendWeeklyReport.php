<?php

namespace App\Console\Commands;

use App\Mail\WeeklyReportMail;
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
        $until = now();

        /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\User> $users */
        $users = User::query()->whereNotNull('email')->get();

        foreach ($users as $user) {
            if (! ($user->weekly_report_email_enabled ?? true)) {
                continue;
            }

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

            $subject = "sshship weekly report — {$since->toDateString()} to {$until->toDateString()}";

            $report = [
                'range' => [
                    'since' => $since->toDayDateTimeString(),
                    'until' => $until->toDayDateTimeString(),
                ],
                'deployments' => [
                    'success' => (int) $deploySuccess,
                    'failed' => (int) $deployFailed,
                ],
                'monitoring' => [
                    'open_incidents' => (int) $openIncidents,
                    'alerts_triggered' => (int) $alertsTriggered,
                    'cpu_peak_hourly_max' => $cpuPeak !== null ? (float) $cpuPeak : null,
                ],
                'links' => [
                    'dashboard' => url('/dashboard'),
                ],
            ];

            try {
                $to = $user->alertEmail();
                if ($to) {
                    Mail::to($to)->locale($user->preferredLocale())->send(new WeeklyReportMail($subject, $report, $user->name));
                }
            } catch (\Throwable) {
                // non-fatal
            }
        }

        $this->info('Done.');
        return self::SUCCESS;
    }
}

