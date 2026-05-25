<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Server;
use App\Models\User;
use Illuminate\Support\Str;

class ProjectService
{
    /**
     * @return array{0: Project, 1: string|null}
     */
    public function create(User $user, Server $server, array $data): array
    {
        $plainWebhookSecret = null;
        if (($data['deployment_type'] ?? '') === Project::TYPE_GIT) {
            $plainWebhookSecret = Str::random(48);
        }

        $lbOn = (bool) ($data['load_balance_enabled'] ?? false);
        $lbEntry = null;
        if ($lbOn) {
            $lbEntry = (int) ($data['load_balance_entry_server_id'] ?? 0);
            if ($lbEntry <= 0) {
                $lbEntry = $server->id;
            }
        }

        $project = Project::query()->create([
            'user_id'         => $user->id,
            'team_id'         => $user->current_team_id,
            'server_id'       => $server->id,
            'name'            => $data['name'],
            'deployment_type' => $data['deployment_type'],
            'repo_url'        => $data['repo_url'] ?? null,
            'branch'          => $data['branch'] ?? null,
            'upload_path'     => null,
            'deploy_path'     => $data['deploy_path'],
            'build_commands'  => $data['build_commands'] ?? [],
            'git_deploy_key'  => $data['git_deploy_key'] ?? null,
            'git_http_token'  => $data['git_http_token'] ?? null,
            'webhook_secret'  => $plainWebhookSecret,
            'nginx_enabled'    => $data['nginx_enabled'] ?? false,
            'nginx_domain'     => $data['nginx_domain'] ?? null,
            'nginx_upstream_port' => isset($data['nginx_upstream_port']) ? max(1, min(65535, (int) $data['nginx_upstream_port'])) : null,
            'nginx_config'     => $data['nginx_config'] ?? null,
            'load_balance_enabled' => $lbOn,
            'load_balance_entry_server_id' => $lbEntry,
            'load_balance_backend_port' => isset($data['load_balance_backend_port']) ? max(1, min(65535, (int) $data['load_balance_backend_port'])) : 80,
            'load_balance_sticky' => (bool) ($data['load_balance_sticky'] ?? false),
            'health_check_url'  => $data['health_check_url'] ?? null,
            'ssl_enabled'       => $data['ssl_enabled'] ?? false,
            'ssl_email'         => $data['ssl_email'] ?? null,
            'notify_on_success' => $data['notify_on_success'] ?? false,
            'notify_on_failure' => $data['notify_on_failure'] ?? true,
            'notify_email'      => $data['notify_email'] ?? null,
            'notify_slack_url'  => $data['notify_slack_url'] ?? null,
            'notify_discord_url'=> $data['notify_discord_url'] ?? null,
            'restart_command'   => $data['restart_command'] ?? null,
            'zero_downtime'     => $data['zero_downtime'] ?? false,
            'keep_releases'     => $data['keep_releases'] ?? 5,
        ]);

        $this->syncAdditionalServers($user, $project, $data['additional_server_ids'] ?? []);

        return [$project, $plainWebhookSecret];
    }

    public function update(Project $project, array $data): Project
    {
        // Don't accidentally wipe deploy_path when editing a project.
        // Some forms/clients can submit an empty string; treat that as "keep existing".
        if (array_key_exists('deploy_path', $data) && is_string($data['deploy_path']) && trim($data['deploy_path']) === '') {
            unset($data['deploy_path']);
        }

        $project->fill([
            'name'            => $data['name'] ?? $project->name,
            'deployment_type' => $data['deployment_type'] ?? $project->deployment_type,
            'repo_url'        => array_key_exists('repo_url', $data) ? $data['repo_url'] : $project->repo_url,
            'branch'          => array_key_exists('branch', $data) ? $data['branch'] : $project->branch,
            'deploy_path'     => array_key_exists('deploy_path', $data) ? $data['deploy_path'] : $project->deploy_path,
            'build_commands'  => $data['build_commands'] ?? $project->build_commands,
            'nginx_enabled'    => array_key_exists('nginx_enabled', $data) ? $data['nginx_enabled'] : $project->nginx_enabled,
            'nginx_domain'     => array_key_exists('nginx_domain', $data) ? $data['nginx_domain'] : $project->nginx_domain,
            'nginx_upstream_port' => array_key_exists('nginx_upstream_port', $data) ? max(1, min(65535, (int) $data['nginx_upstream_port'])) : $project->nginx_upstream_port,
            'nginx_config'     => array_key_exists('nginx_config', $data) ? $data['nginx_config'] : $project->nginx_config,
            'load_balance_enabled' => array_key_exists('load_balance_enabled', $data) ? (bool) $data['load_balance_enabled'] : $project->load_balance_enabled,
            'load_balance_entry_server_id' => array_key_exists('load_balance_entry_server_id', $data) ? $data['load_balance_entry_server_id'] : $project->load_balance_entry_server_id,
            'load_balance_backend_port' => array_key_exists('load_balance_backend_port', $data) ? max(1, min(65535, (int) $data['load_balance_backend_port'])) : $project->load_balance_backend_port,
            'load_balance_sticky' => array_key_exists('load_balance_sticky', $data) ? (bool) $data['load_balance_sticky'] : $project->load_balance_sticky,
            'health_check_url'  => array_key_exists('health_check_url', $data) ? $data['health_check_url'] : $project->health_check_url,
            'ssl_enabled'       => array_key_exists('ssl_enabled', $data) ? $data['ssl_enabled'] : $project->ssl_enabled,
            'ssl_email'         => array_key_exists('ssl_email', $data) ? $data['ssl_email'] : $project->ssl_email,
            'notify_on_success' => array_key_exists('notify_on_success', $data) ? $data['notify_on_success'] : $project->notify_on_success,
            'notify_on_failure' => array_key_exists('notify_on_failure', $data) ? $data['notify_on_failure'] : $project->notify_on_failure,
            'notify_email'      => array_key_exists('notify_email', $data) ? $data['notify_email'] : $project->notify_email,
            'notify_slack_url'  => array_key_exists('notify_slack_url', $data) ? $data['notify_slack_url'] : $project->notify_slack_url,
            'notify_discord_url'=> array_key_exists('notify_discord_url', $data) ? $data['notify_discord_url'] : $project->notify_discord_url,
            'restart_command'   => array_key_exists('restart_command', $data) ? $data['restart_command'] : $project->restart_command,
            'zero_downtime'     => array_key_exists('zero_downtime', $data) ? $data['zero_downtime'] : $project->zero_downtime,
            'keep_releases'     => array_key_exists('keep_releases', $data) ? $data['keep_releases'] : $project->keep_releases,
        ]);

        if (array_key_exists('git_deploy_key', $data)) {
            $project->git_deploy_key = $data['git_deploy_key'];
        }
        if (array_key_exists('git_http_token', $data)) {
            $project->git_http_token = $data['git_http_token'];
        }

        if (! $project->load_balance_enabled) {
            $project->load_balance_entry_server_id = null;
        } elseif (! $project->load_balance_entry_server_id) {
            $project->load_balance_entry_server_id = $project->server_id;
        }

        $project->save();

        return $project;
    }

    /**
     * @param  array<int, mixed>  $additionalServerIds
     */
    public function syncAdditionalServers(User $user, Project $project, array $additionalServerIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $additionalServerIds))));
        $ids = array_values(array_diff($ids, [$project->server_id]));

        if ($ids === []) {
            $project->servers()->sync([]);

            return;
        }

        $allowedIds = TeamAccess::for($user)
            ->constrainServers(Server::query())
            ->whereIn('id', $ids)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $syncData = array_fill_keys($allowedIds, ['is_primary' => false]);
        $project->servers()->sync($syncData);
    }
}
