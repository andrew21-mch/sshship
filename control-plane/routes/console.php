<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('projects:health-check')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('uptime:check')->everyMinute()->withoutOverlapping(5);
Schedule::command('servers:collect-metrics')->everyMinute()->withoutOverlapping(10);
Schedule::command('on-call:escalate')->everyMinute()->withoutOverlapping(5);
Schedule::command('logs:scan-alerts')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('servers:metrics-rollup')->hourly();
Schedule::command('servers:prune-metrics')->hourly()->withoutOverlapping(30);
Schedule::command('reports:weekly')->weeklyOn(1, '08:00');
Schedule::command('cron-jobs:run')->everyMinute();
Schedule::command('ssl:check')->daily();
Schedule::command('db-backups:run')->everyMinute();

// Billing: FX cache + payment reconciliation (all gateways)
Schedule::command('billing:fx-refresh')->everySixHours();
Schedule::command('billing:reconcile')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('billing:grace-enforce')->dailyAt('03:10');
Schedule::command('previews:prune')->hourly()->withoutOverlapping(30);
Schedule::command('deployments:fail-stale')->everyTenMinutes()->withoutOverlapping(10);
Schedule::command('billing:renewal-reminders')->hourly()->between('7:00', '19:00')->withoutOverlapping(30);
Schedule::command('ssl:scan-servers')->dailyAt('04:20');
