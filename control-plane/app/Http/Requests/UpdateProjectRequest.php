<?php

namespace App\Http\Requests;

use App\Rules\DomainNames;
use App\Models\Project;
use App\Rules\PublicEndpoint;
use App\Rules\SafeShellCommand;
use App\Rules\SshPrivateKey;
use App\Rules\WebhookUrl;
use App\Services\PlanLimits;
use App\Services\TeamAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('nginx_domain')) {
            $this->merge(['nginx_domain' => DomainNames::normalize($this->input('nginx_domain'))]);
        }
        if ($this->has('build_commands') && is_string($this->build_commands)) {
            $lines = array_values(array_filter(
                array_map('trim', explode("\n", $this->build_commands)),
                fn (string $l) => $l !== '',
            ));
            $this->merge(['build_commands' => $lines]);
        }

        if ($this->has('nginx_enabled')) {
            $this->merge(['nginx_enabled' => $this->boolean('nginx_enabled')]);
        }
        if ($this->has('ssl_enabled')) {
            $this->merge(['ssl_enabled' => $this->boolean('ssl_enabled')]);
        }
        $this->merge(['notify_on_success' => $this->boolean('notify_on_success')]);
        $this->merge(['notify_on_failure' => $this->boolean('notify_on_failure')]);
        $this->merge(['zero_downtime'     => $this->boolean('zero_downtime')]);
        if ($this->has('load_balance_enabled')) {
            $this->merge(['load_balance_enabled' => $this->boolean('load_balance_enabled')]);
        }
        if ($this->has('load_balance_sticky')) {
            $this->merge(['load_balance_sticky' => $this->boolean('load_balance_sticky')]);
        }

        if ($this->has('clear_git_deploy_key')) {
            $this->merge(['clear_git_deploy_key' => $this->boolean('clear_git_deploy_key')]);
        }
        if ($this->has('clear_git_http_token')) {
            $this->merge(['clear_git_http_token' => $this->boolean('clear_git_http_token')]);
        }
    }

    /**
     * @return list<int>
     */
    protected function attachedServerIds(): array
    {
        /** @var Project $project */
        $project = $this->route('project');
        $primary = (int) ($this->input('server_id') ?? $project->server_id);
        $additionalInput = $this->input('additional_server_ids');
        if (is_array($additionalInput)) {
            $extra = array_values(array_diff(
                array_filter(array_map('intval', $additionalInput)),
                [$primary],
            ));
        } else {
            $extra = $project->servers()->pluck('servers.id')->all();
        }

        return array_values(array_unique(array_merge([$primary], $extra)));
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if (! $this->boolean('load_balance_enabled')) {
                return;
            }
            $limits = PlanLimits::for($this->user());
            if ($limits->cannot('multi_server')) {
                $validator->errors()->add('load_balance_enabled', $limits->upgradeMessage('multi_server'));

                return;
            }
            $nginxOn = $this->has('nginx_enabled')
                ? $this->boolean('nginx_enabled')
                : $this->route('project')->nginx_enabled;
            if (! $nginxOn) {
                $validator->errors()->add('load_balance_enabled', 'Enable NGINX for this project when using load balancing.');

                return;
            }
            $ids = $this->attachedServerIds();
            if (count($ids) < 2) {
                $validator->errors()->add('load_balance_enabled', 'Add at least two servers (primary + one additional) to use load balancing.');

                return;
            }
            $entry = (int) ($this->input('load_balance_entry_server_id') ?: ($this->input('server_id') ?? $this->route('project')->server_id));
            if (! in_array($entry, $ids, true)) {
                $validator->errors()->add('load_balance_entry_server_id', 'The load balancer must be one of this project’s servers.');

                return;
            }
            $backends = array_values(array_filter($ids, fn (int $id) => $id !== $entry));
            if ($backends === []) {
                $validator->errors()->add('load_balance_enabled', 'You need at least one backend server besides the load balancer.');
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name'            => ['sometimes', 'string', 'max:255'],
            'deployment_type' => ['sometimes', Rule::in([Project::TYPE_GIT, Project::TYPE_UPLOAD, Project::TYPE_DOCKER])],
            'repo_url'        => ['sometimes', 'nullable', 'string', 'max:2048', Rule::requiredIf(function () {
                $type = $this->input('deployment_type') ?? $this->route('project')?->deployment_type;

                return in_array($type, [Project::TYPE_GIT, Project::TYPE_DOCKER], true);
            })],
            'branch'          => ['sometimes', 'nullable', 'string', 'max:255', Rule::requiredIf(function () {
                $type = $this->input('deployment_type') ?? $this->route('project')?->deployment_type;

                return in_array($type, [Project::TYPE_GIT, Project::TYPE_DOCKER], true);
            })],
            'deploy_path'     => ['sometimes', 'string', 'max:2048'],
            'build_commands'  => ['sometimes', 'array'],
            'build_commands.*'=> ['string', 'max:8192', new SafeShellCommand],
            'additional_server_ids' => ['sometimes', 'array', 'max:20'],
            'additional_server_ids.*' => [
                'integer',
                Rule::exists('servers', 'id')->where(
                    fn ($q) => TeamAccess::for($this->user())->constrainServers($q)
                ),
            ],
            'git_deploy_key'  => ['sometimes', 'nullable', 'string', new SshPrivateKey],
            'clear_git_deploy_key' => ['sometimes', 'boolean'],
            'git_http_token'  => ['sometimes', 'nullable', 'string'],
            'clear_git_http_token' => ['sometimes', 'boolean'],
            'nginx_enabled'    => ['sometimes', 'boolean'],
            'nginx_domain'     => ['sometimes', 'nullable', 'string', 'max:255', new DomainNames()],
            'nginx_upstream_port' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:65535'],
            'nginx_config'     => ['sometimes', 'nullable', 'string'],
            'health_check_url'  => ['sometimes', 'nullable', 'url', 'max:2048', new PublicEndpoint()],
            'ssl_enabled'       => ['sometimes', 'boolean'],
            'ssl_email'         => ['sometimes', 'nullable', 'email', 'max:255'],
            'notify_on_success' => ['sometimes', 'boolean'],
            'notify_on_failure' => ['sometimes', 'boolean'],
            'notify_email'      => ['sometimes', 'nullable', 'email', 'max:255'],
            'notify_slack_url'  => ['sometimes', 'nullable', 'url', 'max:2048', new WebhookUrl('slack')],
            'notify_discord_url'=> ['sometimes', 'nullable', 'url', 'max:2048', new WebhookUrl('discord')],
            'restart_command'   => ['sometimes', 'nullable', 'string', 'max:1024', new SafeShellCommand],
            'zero_downtime'     => ['sometimes', 'boolean', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! $value) {
                    return;
                }
                $type = $this->input('deployment_type') ?? $this->route('project')?->deployment_type;
                if ($type === Project::TYPE_DOCKER) {
                    $fail('Zero-downtime deploy is not supported for Docker Compose projects.');
                }
            }],
            'keep_releases'     => ['sometimes', 'integer', 'min:2', 'max:20'],
            'load_balance_enabled' => ['sometimes', 'boolean'],
            'load_balance_entry_server_id' => [
                'nullable',
                'integer',
                Rule::exists('servers', 'id')->where(
                    fn ($q) => TeamAccess::for($this->user())->constrainServers($q)
                ),
            ],
            'load_balance_backend_port' => ['sometimes', 'integer', 'min:1', 'max:65535'],
            'load_balance_sticky' => ['sometimes', 'boolean'],
        ];
    }
}
