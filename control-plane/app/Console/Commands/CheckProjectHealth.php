<?php

namespace App\Console\Commands;

use App\Models\OnCallEscalation;
use App\Models\Project;
use App\Services\AlertEmailDigest;
use App\Services\OnCall\OnCallAlertRouter;
use App\Services\OnCall\OnCallResolver;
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
        $server = $project->server;
        $teamId = $project->team_id ? (int) $project->team_id : null;
        $prefix = $down ? '🚨 ' : '✅ ';

        $router = app(OnCallAlertRouter::class);
        if ($down) {
            $router->deliverCritical(
                $teamId,
                $owner,
                OnCallEscalation::SOURCE_PROJECT_HEALTH,
                (int) $project->id,
                $title,
                $plain,
                $link,
                $prefix.$title,
                $prefix.$title."\n".$plain,
                "health.{$project->id}",
                $server,
                $digest,
            );
        } else {
            $router->deliverRecovery(
                $teamId,
                $owner,
                OnCallEscalation::SOURCE_PROJECT_HEALTH,
                (int) $project->id,
                $title,
                $plain,
                $link,
                $prefix.$title,
                $prefix.$title."\n".$plain,
                "health.{$project->id}.recovery",
                $server,
                $digest,
                $serverLabel,
                'health',
            );
        }

        $channels = app(\App\Services\AlertChannels::class);
        $assignee = app(OnCallResolver::class)->primary($teamId, $owner);
        if (! $channels->wantsSlack($assignee, $server) && $project->notify_slack_url) {
            $channels->postSlack($project->notify_slack_url, $prefix.$title."\n".$plain, "health.{$project->id}");
        }
        if (! $channels->wantsDiscord($assignee, $server) && $project->notify_discord_url) {
            $channels->postDiscord($project->notify_discord_url, $prefix.$title."\n".$plain, "health.{$project->id}");
        }
    }
}
