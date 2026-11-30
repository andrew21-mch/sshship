<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\Deployment;
use App\Models\InAppNotification;
use App\Models\PreviewEnvironment;
use App\Models\Project;
use App\Services\DeploymentService;
use App\Services\Executor\ExecutorClient;
use App\Services\LogSanitizer;
use App\Services\NotificationService;
use App\Services\Openclaw\OpenclawClient;
use App\Services\PlanLimits;
use App\Services\ServerNginxDiscoveryService;
use App\Support\Openclaw;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExecuteDeploymentJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3660;

    /**
     * Two deploys to the same project + server never run at once; the second waits its turn.
     * Released attempts are bounded by retryUntil() rather than $tries.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        $deployment = Deployment::query()->find($this->deploymentId);
        if (! $deployment) {
            return [];
        }

        // Previews lock on the preview itself: they never block (or wait for) production deploys,
        // and share the lock with DestroyPreviewJob so teardown never races a running deploy.
        $key = $deployment->preview_environment_id
            ? 'preview:'.$deployment->preview_environment_id
            : 'deploy:'.$deployment->project_id.':'.($deployment->server_id ?? 0);

        return [
            (new WithoutOverlapping($key))
                ->releaseAfter(15)
                ->expireAfter($this->timeout + 60),
        ];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(3);
    }

    public function __construct(
        public int $deploymentId,
        public bool $createDeployPathIfMissing = true,
    ) {}

    public function handle(
        DeploymentService $deployments,
        ExecutorClient $executor,
        NotificationService $notifications,
        OpenclawClient $openclaw,
        ServerNginxDiscoveryService $nginxDiscovery,
    ): void {
        // Atomic claim: only the worker that flips queued → running proceeds. A redelivered copy of this
        // job (queue retry_after is shorter than a long deploy) or a duplicate dispatch exits here.
        $claimed = Deployment::query()
            ->whereKey($this->deploymentId)
            ->where('status', Deployment::STATUS_QUEUED)
            ->update([
                'status'        => Deployment::STATUS_RUNNING,
                'started_at'    => now(),
                'log'           => null,
                'error_message' => null,
            ]);
        if ($claimed === 0) {
            return;
        }

        $deployment = Deployment::query()->with('project')->find($this->deploymentId);
        if (! $deployment) {
            return;
        }

        $preview = $deployment->preview_environment_id
            ? PreviewEnvironment::query()->find($deployment->preview_environment_id)
            : null;
        if ($preview) {
            // Closed while waiting in the queue, or superseded by a newer push: don't deploy.
            if (! $preview->isActive() || $preview->status === PreviewEnvironment::STATUS_DESTROYING
                || ($preview->last_deployment_id && $preview->last_deployment_id !== $deployment->id)) {
                $deployment->update([
                    'status'        => Deployment::STATUS_FAILED,
                    'completed_at'  => now(),
                    'error_message' => 'Skipped: the preview was closed or a newer commit was pushed.',
                ]);

                return;
            }
            $preview->forceFill(['status' => PreviewEnvironment::STATUS_DEPLOYING])->save();
            PostPreviewCommentJob::dispatch($preview->id);
        }

        // Check deployment quota (Free plan: 50/month)
        $project = $deployment->project;
        if ($project && $project->user) {
            $limits = PlanLimits::forProject($project);
            if (! $limits->canDeploy()) {
                $deployment->update([
                    'status'        => Deployment::STATUS_FAILED,
                    'started_at'    => now(),
                    'completed_at'  => now(),
                    'error_message' => "Monthly deployment limit reached on the {$limits->planLabel()} plan. Upgrade to deploy more.",
                ]);
                $deployment->refresh();
                AuditLog::record('deploy.blocked_quota', $deployment, [
                    'plan' => $limits->planLabel(),
                ]);

                return;
            }
            $limits->incrementDeployCount();
        }

        AuditLog::record('deploy.started', $deployment, [
            'project' => $deployment->project?->name,
        ]);

        if (Openclaw::enabled()) {
            try {
                $openclaw->sendEvent('deployment.started', [
                    'deployment_id' => $deployment->id,
                    'project_id' => $deployment->project_id,
                    'project_name' => $deployment->project?->name,
                    'status' => $deployment->status,
                ]);
            } catch (\Throwable $e) {
                // Non-fatal integration
            }
        }

        try {
            $payload = $deployments->buildPayload($deployment, $this->createDeployPathIfMissing);
            $result  = $executor->deploy($payload);

            $status = $result['status'] ?? 'failed';
            $rawLog = is_string($result['logs'] ?? '') ? ($result['logs'] ?? '') : json_encode($result, JSON_THROW_ON_ERROR);
            $jobId  = $result['job_id'] ?? null;
            $sha    = $result['sha'] ?? null;

            // Scrub env var values and common secret patterns from stored logs
            $envValues = LogSanitizer::envVarValues($deployment->project?->envVars ?? []);
            if ($preview && $deployment->project) {
                $envValues = array_values(array_unique(array_merge(
                    $envValues,
                    array_values(array_filter(
                        $deployment->project->previewEnvOverrides(),
                        fn ($v) => is_string($v) && strlen($v) >= 6,
                    )),
                )));
            }
            $logs = LogSanitizer::sanitize($rawLog, $envValues);

            $deployment->update([
                'executor_job_id' => is_string($jobId) ? $jobId : null,
                'log'             => $logs,
                'status'          => $status === 'success' ? Deployment::STATUS_SUCCESS : Deployment::STATUS_FAILED,
                'error_message'   => $status === 'success' ? null : ($result['error'] ?? 'Deployment failed.'),
                'completed_at'    => now(),
                'deployed_sha'    => is_string($sha) && $sha !== '' ? $sha : null,
            ]);

            $deployment->refresh();

            AuditLog::record(
                $status === 'success' ? 'deploy.success' : 'deploy.failed',
                $deployment,
                ['sha' => $sha, 'duration' => $deployment->duration()],
            );

            if (Openclaw::enabled()) {
                try {
                    $openclaw->sendEvent($status === 'success' ? 'deployment.succeeded' : 'deployment.failed', [
                        'deployment_id' => $deployment->id,
                        'project_id' => $deployment->project_id,
                        'project_name' => $deployment->project?->name,
                        'status' => $deployment->status,
                        'error_message' => $deployment->error_message,
                    ]);
                } catch (\Throwable $e) {
                    // Non-fatal integration
                }
            }

            if ($preview) {
                $this->finishPreview($preview, $deployment);

                return;
            }

            if ($status === 'success') {
                $this->runHealthCheck($deployment->project);
                $this->refreshProjectNginxConfigFromServer($deployment, $nginxDiscovery);
            }

            $notifications->notifyDeployment($deployment);

            // In-app notification
            $projectName = $deployment->project?->name ?? 'Unknown project';
            $userId      = $deployment->project?->user_id;
            if ($userId) {
                if ($status === 'success') {
                    InAppNotification::notify($userId, 'deploy.success',
                        "Deploy succeeded: {$projectName}",
                        "Deployment completed successfully.",
                        "/deployments/{$deployment->id}"
                    );
                } else {
                    InAppNotification::notify($userId, 'deploy.failed',
                        "Deploy failed: {$projectName}",
                        $result['error'] ?? 'See deployment logs for details.',
                        "/deployments/{$deployment->id}"
                    );
                }
            }

        } catch (Throwable $e) {
            Log::error('Deployment failed', [
                'deployment_id' => $this->deploymentId,
                'exception'     => $e->getMessage(),
            ]);

            $deployment->update([
                'status'        => Deployment::STATUS_FAILED,
                'error_message' => $e->getMessage(),
                'log'           => $deployment->log,
                'completed_at'  => now(),
            ]);

            $deployment->refresh();
            AuditLog::record('deploy.failed', $deployment, ['error' => $e->getMessage()]);
            if ($preview) {
                $this->finishPreview($preview, $deployment);
            } else {
                $notifications->notifyDeployment($deployment);
            }

            if (Openclaw::enabled()) {
                try {
                    $openclaw->sendEvent('deployment.failed', [
                        'deployment_id' => $deployment->id,
                        'project_id' => $deployment->project_id,
                        'project_name' => $deployment->project?->name,
                        'status' => $deployment->status,
                        'error_message' => $deployment->error_message,
                    ]);
                } catch (\Throwable $e) {
                    // Non-fatal integration
                }
            }

            throw $e;
        }
    }

    /** Previews report on the pull request and the Previews page instead of Slack/email. */
    private function finishPreview(PreviewEnvironment $preview, Deployment $deployment): void
    {
        $preview->refresh();
        if ($preview->status === PreviewEnvironment::STATUS_DEPLOYING) {
            $ok = $deployment->status === Deployment::STATUS_SUCCESS;
            $preview->forceFill([
                'status'           => $ok ? PreviewEnvironment::STATUS_READY : PreviewEnvironment::STATUS_FAILED,
                'error_message'    => $ok ? null : $deployment->error_message,
                'last_activity_at' => now(),
            ])->save();
        }
        PostPreviewCommentJob::dispatch($preview->id);
    }

    private function runHealthCheck(Project $project): void
    {
        if (empty($project->health_check_url)) {
            return;
        }
        sleep(3);
        try {
            $response = Http::timeout(15)->withoutVerifying()->get($project->health_check_url);
            $status   = $response->successful() ? Project::HEALTH_UP : Project::HEALTH_DOWN;
        } catch (Throwable $e) {
            $status = Project::HEALTH_DOWN;
        }
        $project->update([
            'health_check_status'     => $status,
            'health_check_checked_at' => now(),
        ]);
    }

    private function refreshProjectNginxConfigFromServer(Deployment $deployment, ServerNginxDiscoveryService $nginxDiscovery): void
    {
        $project = $deployment->project;
        $server = $deployment->server;
        if (! $project || ! $server) {
            return;
        }
        if (! $project->nginx_enabled || ! is_string($project->nginx_domain) || trim($project->nginx_domain) === '') {
            return;
        }

        // Only auto-sync when the user left nginx_config blank (meaning: "use what's on the server / auto").
        $dbCfg = is_string($project->nginx_config) ? trim($project->nginx_config) : '';
        if ($dbCfg !== '') {
            return;
        }

        $res = $nginxDiscovery->fetchSiteConfig($server, (string) $project->nginx_domain, 25);
        if (! ($res['ok'] ?? false) || ! is_string($res['content'] ?? null)) {
            return;
        }

        $content = trim((string) $res['content']);
        if ($content === '') {
            return;
        }

        $project->forceFill([
            'nginx_config' => $content,
        ])->save();
    }
}
