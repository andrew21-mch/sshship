<?php

namespace App\Console\Commands;

use App\Models\InAppNotification;
use App\Models\Project;
use App\Services\AlertEmailDigest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CheckProjectHealth extends Command
{
    protected $signature   = 'projects:health-check';
    protected $description = 'Ping health-check URLs for all projects and update their status.';

    public function handle(AlertEmailDigest $digest): int
    {
        $projects = Project::query()
            ->with(['user', 'server.group'])
            ->whereNotNull('health_check_url')
            ->where('health_check_url', '!=', '')
            ->get();

        if ($projects->isEmpty()) {
            $this->line('No projects with health-check URLs.');

            return self::SUCCESS;
        }

        foreach ($projects as $project) {
            $this->checkProject($project, $digest);
        }

        $digest->flush();

        $this->info("Checked {$projects->count()} project(s).");

        return self::SUCCESS;
    }

    private function checkProject(Project $project, AlertEmailDigest $digest): void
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
            $this->notifyProjectHealth($project, down: true, detail: $detail, digest: $digest);
        } elseif ($status === Project::HEALTH_UP && $previous === Project::HEALTH_DOWN) {
            $this->notifyProjectHealth($project, down: false, detail: null, digest: $digest);
        }
    }

    private function notifyProjectHealth(Project $project, bool $down, ?string $detail, AlertEmailDigest $digest): void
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
        $serverLabel = $project->server?->name ?: $project->name;

        InAppNotification::notify(
            $owner->id,
            $down ? 'critical' : 'alert',
            $title,
            $plain,
            $link
        );

        $channels = app(\App\Services\AlertChannels::class);
        $server = $project->server;
        if ($channels->wantsEmail($owner, $server)) {
            if ($down) {
                $digest->sendCritical($owner, '🚨 '.$title, $title, $plain, $link, $server);
            } else {
                $digest->queue($owner->id, (string) $channels->alertEmail($owner, $server), $serverLabel, 'health', [$plain]);
            }
        }

        $channels->notifyChat($owner, ($down ? '🚨 ' : '✅ ').$title."\n".$plain, $server, "health.{$project->id}");

        if (! $channels->wantsSlack($owner, $server) && $project->notify_slack_url) {
            $channels->postSlack($project->notify_slack_url, ($down ? '🚨 ' : '✅ ').$title."\n".$plain, "health.{$project->id}");
        }
        if (! $channels->wantsDiscord($owner, $server) && $project->notify_discord_url) {
            $channels->postDiscord($project->notify_discord_url, ($down ? '🚨 ' : '✅ ').$title."\n".$plain, "health.{$project->id}");
        }
    }
}
