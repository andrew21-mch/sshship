<?php

namespace App\Console\Commands;

use App\Mail\SimpleAlertMail;
use App\Models\InAppNotification;
use App\Models\Project;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CheckProjectHealth extends Command
{
    protected $signature   = 'projects:health-check';
    protected $description = 'Ping health-check URLs for all projects and update their status.';

    public function handle(): int
    {
        $projects = Project::query()
            ->with('user')
            ->whereNotNull('health_check_url')
            ->where('health_check_url', '!=', '')
            ->get();

        if ($projects->isEmpty()) {
            $this->line('No projects with health-check URLs.');

            return self::SUCCESS;
        }

        foreach ($projects as $project) {
            $this->checkProject($project);
        }

        $this->info("Checked {$projects->count()} project(s).");

        return self::SUCCESS;
    }

    private function checkProject(Project $project): void
    {
        $previous = $project->health_check_status;

        try {
            $response = Http::timeout(10)
                ->withoutVerifying()
                ->get($project->health_check_url);

            $status = $response->successful() ? Project::HEALTH_UP : Project::HEALTH_DOWN;
            $detail = $response->successful()
                ? null
                : 'HTTP '.$response->status();
        } catch (\Throwable $e) {
            $status = Project::HEALTH_DOWN;
            $detail = $e->getMessage();
            Log::warning("Health check failed for project #{$project->id}: {$e->getMessage()}");
        }

        $project->update([
            'health_check_status'     => $status,
            'health_check_checked_at' => now(),
        ]);

        $this->line("  #{$project->id} {$project->name}: {$status}");

        if ($status === Project::HEALTH_DOWN && $previous !== Project::HEALTH_DOWN) {
            $this->notifyProjectHealth($project, down: true, detail: $detail);
        } elseif ($status === Project::HEALTH_UP && $previous === Project::HEALTH_DOWN) {
            $this->notifyProjectHealth($project, down: false, detail: null);
        }
    }

    private function notifyProjectHealth(Project $project, bool $down, ?string $detail): void
    {
        $owner = $project->user;
        if (! $owner) {
            return;
        }

        $cooldownKey = 'project:health:notify:'.$project->id.':'.($down ? 'down' : 'up');
        if (Cache::has($cooldownKey)) {
            return;
        }
        Cache::put($cooldownKey, true, now()->addMinutes(30));

        $title = $down
            ? "Health check failed: {$project->name}"
            : "Health check recovered: {$project->name}";
        $body = $down
            ? "Project **{$project->name}** health URL is failing.\n\nURL: {$project->health_check_url}"
                .($detail ? "\nDetail: {$detail}" : '')
            : "Project **{$project->name}** health URL is responding again.\n\nURL: {$project->health_check_url}";
        $plain = trim(str_replace(['**', '`'], '', $body));
        $link = url("/projects/{$project->id}");

        InAppNotification::notify(
            $owner->id,
            $down ? 'critical' : 'alert',
            $title,
            $plain,
            $link
        );

        if ($owner->alertEmail()) {
            try {
                Mail::to($owner->alertEmail())->send(new SimpleAlertMail(
                    subjectLine: ($down ? '🚨 ' : '✅ ').$title,
                    title: $title,
                    body: $plain,
                    link: $link,
                    recipientName: $owner->name ?? null,
                ));
            } catch (\Throwable $e) {
                Log::warning("Project health email failed for project #{$project->id}: {$e->getMessage()}");
            }
        }

        if ($project->notify_slack_url) {
            try {
                Http::timeout(5)->post($project->notify_slack_url, ['text' => ($down ? '🚨 ' : '✅ ').$title."\n".$plain]);
            } catch (\Throwable) {
            }
        }
        if ($project->notify_discord_url) {
            try {
                Http::timeout(5)->post($project->notify_discord_url, ['content' => ($down ? '🚨 ' : '✅ ').$title."\n".$plain]);
            } catch (\Throwable) {
            }
        }
    }
}
