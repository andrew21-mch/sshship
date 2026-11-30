<?php

namespace App\Services;

use App\DataTransferObjects\DeployPayload;
use App\Jobs\ExecuteDeploymentJob;
use App\Models\AuditLog;
use App\Models\Deployment;
use App\Models\PreviewEnvironment;
use App\Models\Project;
use App\Models\ProjectEnvironment;
use App\Models\Server;
use App\Models\User;
use App\Services\Executor\ExecutorClient;
use App\Services\Previews\PreviewService;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;

class DeploymentService
{
    public function queueDeploy(
        User $user,
        Project $project,
        string $trigger = 'dashboard',
        bool $createDeployPathIfMissing = true,
        ?ProjectEnvironment $environment = null,
    ): Deployment {
        // Workspace developers/admins may deploy, not only the project creator.
        if (! TeamAccess::for($user)->canDeployProject($project)) {
            throw new RuntimeException('Forbidden.');
        }
        if ($environment && $environment->project_id !== $project->id) {
            throw new RuntimeException('Environment does not belong to this project.');
        }

        return $this->queueDeployInternal($project, null, $trigger, $user, $createDeployPathIfMissing, $environment);
    }

    public function queueRollback(User $user, Project $project, Deployment $target): Deployment
    {
        if (! TeamAccess::for($user)->canDeployProject($project)) {
            throw new RuntimeException('Forbidden.');
        }
        if ($target->project_id !== $project->id) {
            throw new RuntimeException('Deployment does not belong to this project.');
        }
        if (! $target->deployed_sha) {
            throw new RuntimeException('This deployment has no recorded SHA. Cannot roll back.');
        }
        if ($target->preview_environment_id) {
            // A preview ran unmerged pull-request code; it must never become production.
            throw new RuntimeException('Preview deployments cannot be used as a rollback target.');
        }

        return $this->queueDeployInternal($project, $target, 'rollback', $user, true);
    }

    public function queueDeployFromWebhook(Project $project, string $trigger = 'webhook'): Deployment
    {
        return $this->queueDeployInternal($project, null, $trigger);
    }

    private function queueDeployInternal(
        Project $project,
        ?Deployment $rollbackTarget = null,
        string $trigger = 'unknown',
        ?User $actor = null,
        bool $createDeployPathIfMissing = true,
        ?ProjectEnvironment $environment = null,
    ): Deployment {
        if ($project->deployment_type === Project::TYPE_GIT
            || $project->deployment_type === Project::TYPE_DOCKER) {
            if (empty($project->repo_url) || empty($project->branch)) {
                throw new RuntimeException('Git and Docker projects require repo_url and branch.');
            }
        }

        if ($project->deployment_type === Project::TYPE_UPLOAD) {
            if (empty($project->upload_path)) {
                throw new RuntimeException('Upload projects require an artifact. Upload a .zip first.');
            }
        }

        // An environment with its own server deploys only there; otherwise the project's servers.
        $servers = $environment?->server_id
            ? Server::query()->whereKey($environment->server_id)->get()
            : $project->deployServers();
        if ($servers->isEmpty()) {
            throw new RuntimeException('No server is attached to this project.');
        }

        if ($project->load_balance_enabled && ! $environment?->server_id) {
            $limits = PlanLimits::forProject($project);
            if ($limits->cannot('multi_server')) {
                throw new RuntimeException($limits->upgradeMessage('multi_server').' Turn off load balancing in project settings or upgrade to deploy.');
            }
            if ($servers->count() < 2) {
                throw new RuntimeException('Load balancing requires at least two servers attached to this project.');
            }
            $entryId = (int) ($project->load_balance_entry_server_id ?: $project->server_id);
            $backends = $servers->filter(fn (Server $s) => $s->id !== $entryId);
            if ($backends->isEmpty()) {
                throw new RuntimeException('Load balancing needs at least one backend server besides the load balancer. Pick a different load balancer or add more servers.');
            }
            if (! $project->nginx_enabled) {
                throw new RuntimeException('Turn on NGINX for this project when load balancing is enabled.');
            }
        }

        // Group ID links all per-server deployments from one trigger
        $groupId = (string) Str::uuid();

        // Primary deployment = first server (returned to caller for redirect)
        $primary = null;
        foreach ($servers as $server) {
            $deployment = Deployment::query()->create([
                'project_id'         => $project->id,
                'server_id'          => $server->id,
                'deployment_group_id'=> $groupId,
                'status'             => Deployment::STATUS_QUEUED,
                'is_rollback'        => $rollbackTarget !== null,
                'rolled_back_to_id'  => $rollbackTarget?->id,
                // Stored so the queued job still knows which branch/path to use (it reloads the project).
                'project_environment_id' => $environment?->id,
            ]);

            ExecuteDeploymentJob::dispatch($deployment->id, $createDeployPathIfMissing);

            AuditLog::record('deploy.queued', $deployment, [
                'project'     => $project->name,
                'server_id'   => $server->id,
                'trigger'     => $trigger,
                'is_rollback' => $rollbackTarget !== null,
                'environment' => $environment?->name,
            ], $actor);

            $primary ??= $deployment;
        }

        return $primary;
    }

    /**
     * Log text for display: live from the executor while running, else the stored log.
     * With $offset, only the part after that byte offset is returned (incremental polling).
     *
     * @return array{chunk: string, length: int}
     */
    public function logFrom(Deployment $deployment, int $offset = 0): array
    {
        if ($deployment->status === Deployment::STATUS_RUNNING) {
            $live = app(ExecutorClient::class)->liveLog((int) $deployment->id, $offset);
            if ($live !== null) {
                return ['chunk' => $live['chunk'], 'length' => $live['length']];
            }
        }
        $log = (string) ($deployment->log ?? '');

        return [
            'chunk' => $offset > 0 ? (string) substr($log, min($offset, strlen($log))) : $log,
            'length' => strlen($log),
        ];
    }

    public function buildPayload(Deployment $deployment, bool $createDeployPathIfMissing = true): DeployPayload
    {
        $deployment->loadMissing('project.server');
        if ($deployment->preview_environment_id) {
            return $this->buildPreviewPayload($deployment);
        }
        $project = $deployment->project;
        // Use per-deployment server if set (multi-server), else fall back to project server
        $server  = $deployment->server_id
            ? Server::find($deployment->server_id)
            : $project->server;

        $fileUrl = null;
        if ($project->deployment_type === Project::TYPE_UPLOAD) {
            $fileUrl = URL::temporarySignedRoute(
                'executor.artifact',
                now()->addMinutes(30),
                ['project' => $project->id]
            );
        }

        $envVars = $project->envVars()->pluck('value', 'key')->toArray();

        // Rollback SHA comes from the deployment this one rolls back to
        $rollbackSha = null;
        if ($deployment->is_rollback && $deployment->rolled_back_to_id) {
            $rollbackSha = Deployment::find($deployment->rolled_back_to_id)?->deployed_sha;
        }

        $sshKnownHosts = null;
        $kh = $server->ssh_known_hosts;
        if (is_string($kh) && trim($kh) !== '') {
            $sshKnownHosts = trim($kh);
        }

        $nginxEnabled = (bool) $project->nginx_enabled;
        $nginxConfig = $project->nginx_config;
        $nginxDomain = $project->nginx_domain;
        $nginxAcmeWebroot = null;

        if ($nginxEnabled && $project->load_balance_enabled && $project->deployServers()->count() >= 2) {
            $entryId = (int) ($project->load_balance_entry_server_id ?: $project->server_id);
            $builder = app(LoadBalancerNginxBuilder::class);
            if ($server->id === $entryId) {
                if ($builder->backendServers($project, $server)->isEmpty()) {
                    $nginxEnabled = false;
                } else {
                    $nginxConfig = $builder->buildForEntryServer($project, $server);
                    if ($project->ssl_enabled) {
                        $nginxAcmeWebroot = LoadBalancerNginxBuilder::acmeWebroot();
                    }
                }
            } else {
                $nginxEnabled = false;
            }
        }

        $branch = $project->branch;
        $deployPath = $project->deploy_path;
        if ($deployment->project_environment_id) {
            $env = ProjectEnvironment::query()->find($deployment->project_environment_id);
            if ($env) {
                $branch = $env->branch ?: $branch;
                $deployPath = $env->deploy_path ?: $deployPath;
            }
        }

        return new DeployPayload(
            deploymentId:   (string) $deployment->id,
            host:           $server->host,
            port:           $server->port,
            sshUser:        $server->ssh_user,
            sshPrivateKey:  $server->ssh_private_key,
            type:           $project->deployment_type,
            deployPath:     $deployPath,
            commands:       $project->build_commands ?? [],
            projectName:    $project->name,
            envVars:        $envVars,
            repo:           $project->repo_url,
            branch:         $branch,
            gitDeployKey:   $project->git_deploy_key,
            gitHttpToken:   $project->git_http_token,
            fileUrl:        $fileUrl,
            nginxEnabled:   $nginxEnabled,
            nginxDomain:    $nginxDomain,
            nginxConfig:    $nginxConfig,
            sslEnabled:     (bool) $project->ssl_enabled,
            sslEmail:       $project->ssl_email,
            rollbackSha:    $rollbackSha,
            restartCommand: $project->restart_command,
            zeroDowntime:   (bool) $project->zero_downtime,
            keepReleases:   (int) ($project->keep_releases ?? 5),
            sshKnownHosts:  $sshKnownHosts,
            createDeployPathIfMissing: $createDeployPathIfMissing,
            nginxAcmeWebroot: $nginxAcmeWebroot,
        );
    }

    /**
     * A pull-request preview: its own branch, folder, port, env and vhost. Never zero-downtime,
     * never load-balanced, and never the production restart command.
     */
    private function buildPreviewPayload(Deployment $deployment): DeployPayload
    {
        $preview = PreviewEnvironment::query()->with('project')->findOrFail($deployment->preview_environment_id);
        $project = $preview->project;
        $server = Server::query()->findOrFail($deployment->server_id ?? $preview->server_id);
        $previews = app(PreviewService::class);

        $sshKnownHosts = is_string($server->ssh_known_hosts) && trim($server->ssh_known_hosts) !== ''
            ? trim($server->ssh_known_hosts)
            : null;

        return new DeployPayload(
            deploymentId:   (string) $deployment->id,
            host:           $server->host,
            port:           $server->port,
            sshUser:        $server->ssh_user,
            sshPrivateKey:  $server->ssh_private_key,
            type:           $project->deployment_type,
            deployPath:     $previews->previewsRoot($project),
            commands:       $previews->buildCommands($preview),
            projectName:    $preview->slug(),
            envVars:        $previews->envVars($preview),
            repo:           $project->repo_url,
            branch:         $preview->branch,
            gitDeployKey:   $project->git_deploy_key,
            gitHttpToken:   $project->git_http_token,
            nginxEnabled:   $preview->hostname !== null,
            nginxDomain:    $preview->hostname,
            nginxConfig:    $previews->nginxConfig($preview),
            sslEnabled:     (bool) $project->preview_https,
            sslEmail:       $project->ssl_email,
            restartCommand: $previews->startCommand($preview),
            zeroDowntime:   false,
            sshKnownHosts:  $sshKnownHosts,
            createDeployPathIfMissing: true,
        );
    }
}
