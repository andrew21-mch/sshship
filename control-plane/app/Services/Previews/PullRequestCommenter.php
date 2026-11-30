<?php

namespace App\Services\Previews;

use App\Models\PreviewEnvironment;
use App\Models\Project;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Keeps one status comment per preview on the pull/merge request, editing it as the preview changes.
 * Uses the project's Git HTTPS token; without one (or for an unrecognised host) it does nothing.
 */
class PullRequestCommenter
{
    public const MARKER = '<!-- sshship-preview -->';

    public function sync(PreviewEnvironment $preview): void
    {
        $preview->loadMissing('project', 'lastDeployment');
        $project = $preview->project;
        $token = trim((string) $project->git_http_token);
        if ($token === '') {
            return;
        }

        $repo = self::parseRepo((string) $project->repo_url);
        if ($repo === null) {
            return;
        }

        $body = $this->body($preview);

        try {
            $id = $preview->provider === PreviewEnvironment::PROVIDER_GITLAB
                ? $this->gitlab($repo, $token, $preview, $body)
                : $this->github($repo, $token, $preview, $body);
        } catch (\Throwable $e) {
            Log::warning('Preview comment failed', ['preview_id' => $preview->id, 'error' => $e->getMessage()]);

            return;
        }

        if ($id !== null && $id !== $preview->comment_id) {
            $preview->forceFill(['comment_id' => $id])->saveQuietly();
        }
    }

    /** One-off note when the plan's preview limit stops a new preview. */
    public function limitReached(Project $project, PullRequestEvent $event, int $max): void
    {
        $token = trim((string) $project->git_http_token);
        $repo = self::parseRepo((string) $project->repo_url);
        if ($token === '' || $repo === null) {
            return;
        }
        $preview = new PreviewEnvironment(['provider' => $event->provider, 'pr_number' => $event->number]);
        $body = self::MARKER."\n**Preview not started** — this project already has {$max} active preview"
            .($max === 1 ? '' : 's').". Close a pull request or raise the limit on your plan.";
        try {
            $event->provider === PreviewEnvironment::PROVIDER_GITLAB
                ? $this->gitlab($repo, $token, $preview, $body)
                : $this->github($repo, $token, $preview, $body);
        } catch (\Throwable $e) {
            Log::warning('Preview limit comment failed', ['project_id' => $project->id, 'error' => $e->getMessage()]);
        }
    }

    public function body(PreviewEnvironment $preview): string
    {
        $status = match ($preview->status) {
            PreviewEnvironment::STATUS_QUEUED, PreviewEnvironment::STATUS_DEPLOYING => 'Deploying…',
            PreviewEnvironment::STATUS_READY => 'Ready',
            PreviewEnvironment::STATUS_FAILED => 'Failed',
            PreviewEnvironment::STATUS_DESTROYING => 'Removing…',
            PreviewEnvironment::STATUS_DESTROYED => 'Removed',
            default => ucfirst((string) $preview->status),
        };
        $sha = $preview->head_sha ? substr($preview->head_sha, 0, 7) : '—';
        $url = $preview->url();

        $rows = ["| Status | **{$status}** |", "| Commit | `{$sha}` |"];
        if ($url && $preview->status !== PreviewEnvironment::STATUS_DESTROYED) {
            $rows[] = "| Preview | {$url} |";
        }
        if ($preview->last_deployment_id) {
            $rows[] = '| Logs | '.url('/deployments/'.$preview->last_deployment_id).' |';
        }
        if ($preview->status === PreviewEnvironment::STATUS_FAILED && $preview->error_message) {
            $rows[] = '| Error | '.str_replace(["\n", '|'], [' ', '\\|'], mb_substr($preview->error_message, 0, 200)).' |';
        }

        return self::MARKER."\n### Preview environment\n\n| | |\n|---|---|\n".implode("\n", $rows)
            ."\n\n<sub>Deployed by sshship · removed automatically when this request is closed.</sub>";
    }

    /**
     * @return array{host: string, path: string}|null  path = "owner/repo" (GitLab: may include subgroups)
     */
    public static function parseRepo(string $url): ?array
    {
        $url = trim($url);
        if (preg_match('#^git@([^:]+):(.+?)(?:\.git)?/?$#', $url, $m) === 1) {
            return ['host' => strtolower($m[1]), 'path' => $m[2]];
        }
        if (preg_match('#^(?:https?|ssh)://(?:[^@/]+@)?([^/:]+)(?::\d+)?/(.+?)(?:\.git)?/?$#', $url, $m) === 1) {
            return ['host' => strtolower($m[1]), 'path' => $m[2]];
        }

        return null;
    }

    /** @param array{host: string, path: string} $repo */
    private function github(array $repo, string $token, PreviewEnvironment $preview, string $body): ?string
    {
        $api = $repo['host'] === 'github.com' ? 'https://api.github.com' : 'https://'.$repo['host'].'/api/v3';
        $http = Http::withToken($token)->acceptJson()->timeout(10)
            ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28']);

        if ($preview->comment_id) {
            $res = $http->patch("{$api}/repos/{$repo['path']}/issues/comments/{$preview->comment_id}", ['body' => $body]);
            if ($res->successful()) {
                return $preview->comment_id;
            }
        }
        $res = $http->post("{$api}/repos/{$repo['path']}/issues/{$preview->pr_number}/comments", ['body' => $body]);

        return $res->successful() ? (string) $res->json('id') : null;
    }

    /** @param array{host: string, path: string} $repo */
    private function gitlab(array $repo, string $token, PreviewEnvironment $preview, string $body): ?string
    {
        $api = 'https://'.$repo['host'].'/api/v4/projects/'.rawurlencode($repo['path']);
        $http = Http::withHeaders(['PRIVATE-TOKEN' => $token])->acceptJson()->timeout(10);

        if ($preview->comment_id) {
            $res = $http->put("{$api}/merge_requests/{$preview->pr_number}/notes/{$preview->comment_id}", ['body' => $body]);
            if ($res->successful()) {
                return $preview->comment_id;
            }
        }
        $res = $http->post("{$api}/merge_requests/{$preview->pr_number}/notes", ['body' => $body]);

        return $res->successful() ? (string) $res->json('id') : null;
    }
}
