<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use App\Rules\NoUrlInName;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class ReportRegistrationAbuseCandidates extends Command
{
    protected $signature = 'users:registration-abuse-report
                            {--from= : Inclusive account creation date/time}
                            {--to= : Exclusive account creation date/time}';

    protected $description = 'Dry-run report of unverified accounts with URL-like names in a selected time range.';

    public function handle(): int
    {
        if (! $this->option('from') || ! $this->option('to')) {
            $this->components->error('Both --from and --to are required. This command only reports; it never deletes accounts.');

            return self::FAILURE;
        }

        try {
            $from = CarbonImmutable::parse((string) $this->option('from'));
            $to = CarbonImmutable::parse((string) $this->option('to'));
        } catch (\Throwable) {
            $this->components->error('The supplied date range could not be parsed.');

            return self::FAILURE;
        }

        if ($to->lessThanOrEqualTo($from)) {
            $this->components->error('--to must be later than --from.');

            return self::FAILURE;
        }

        $rows = [];
        User::query()
            ->whereNull('email_verified_at')
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->withCount(['servers', 'projects', 'tokens'])
            ->orderBy('id')
            ->chunkById(200, function ($users) use (&$rows): void {
                foreach ($users as $user) {
                    if (! NoUrlInName::containsUrl($user->name)) {
                        continue;
                    }

                    $auditLogs = AuditLog::query()->where('user_id', $user->id)->count();
                    $rows[] = [
                        $user->id,
                        $user->created_at?->toDateTimeString(),
                        $user->email,
                        $user->name,
                        $user->servers_count,
                        $user->projects_count,
                        $user->tokens_count,
                        $auditLogs,
                        'Manual review required',
                    ];
                }
            });

        $this->table(
            ['ID', 'Created', 'Email', 'Name', 'Servers', 'Projects', 'API tokens', 'Audit rows', 'Disposition'],
            $rows
        );
        $this->info(count($rows).' candidate(s) reported. No accounts or related records were changed.');

        return self::SUCCESS;
    }
}
