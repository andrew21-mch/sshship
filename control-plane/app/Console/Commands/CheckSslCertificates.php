<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\ServerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CheckSslCertificates extends Command
{
    protected $signature   = 'ssl:check {--project= : Check a specific project ID}';
    protected $description = 'Check SSL certificate expiry for all projects with SSL enabled.';

    public function handle(ServerService $serverService): int
    {
        $query = Project::query()->where('ssl_enabled', true)->whereNotNull('nginx_domain')->with('server');

        if ($id = $this->option('project')) {
            $query->where('id', $id);
        }

        $projects = $query->get();

        foreach ($projects as $project) {
            if (! $project->server || ! $project->nginx_domain) {
                continue;
            }

            // First certificate hostname only; values are shell-quoted (never trust stored strings).
            $domain = app(\App\Services\Ssl\SslSetupService::class)->certificateNames($project)[0] ?? null;
            if (! $domain) {
                continue;
            }

            // Run openssl check on the server to avoid firewall issues
            $hostArg = escapeshellarg($domain.':443');
            $sniArg = escapeshellarg($domain);
            $script = "timeout 10 openssl s_client -connect {$hostArg} -servername {$sniArg} </dev/null 2>/dev/null | openssl x509 -noout -enddate 2>/dev/null | sed 's/notAfter=//'";

            try {
                $result = $serverService->execScript($project->server, $script);
                $output = trim($result['output'] ?? '');

                if ($result['ok'] && $output) {
                    $expiresAt = \Carbon\Carbon::parse($output);
                    $project->update([
                        'ssl_expires_at' => $expiresAt,
                        'ssl_checked_at' => now(),
                    ]);
                    $this->line("  [ok] {$domain} expires {$expiresAt->toDateString()} ({$project->sslDaysRemaining()}d)");
                } else {
                    $project->update(['ssl_checked_at' => now()]);
                    $this->warn("  [?] {$domain} — could not retrieve cert: ".($result['message'] ?? 'no output'));
                }
            } catch (\Throwable $e) {
                Log::warning("SSL check failed for project #{$project->id}: {$e->getMessage()}");
                $this->warn("  [FAIL] #{$project->id}: {$e->getMessage()}");
            }
        }

        $this->info('SSL check complete for '.$projects->count().' project(s).');
        return self::SUCCESS;
    }
}
