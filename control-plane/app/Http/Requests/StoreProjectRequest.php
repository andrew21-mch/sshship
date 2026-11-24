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

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Accept build_commands as a newline-separated textarea string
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

        $this->merge(['nginx_enabled'      => $this->boolean('nginx_enabled')]);
        $this->merge(['ssl_enabled'        => $this->boolean('ssl_enabled')]);
        $this->merge(['notify_on_success'  => $this->boolean('notify_on_success')]);
        $this->merge(['notify_on_failure'  => $this->boolean('notify_on_failure')]);
        $this->merge(['zero_downtime'      => $this->boolean('zero_downtime')]);
        $this->merge(['load_balance_enabled' => $this->boolean('load_balance_enabled')]);
        $this->merge(['load_balance_sticky' => $this->boolean('load_balance_sticky')]);
    }

    /**
     * @return list<int>
     */
    protected function attachedServerIds(): array
    {
        $primary = (int) $this->input('server_id');
        $extra = array_values(array_diff(
            array_map('intval', $this->input('additional_server_ids', [])),
            [$primary],
        ));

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
            if (! $this->boolean('nginx_enabled')) {
                $validator->errors()->add('load_balance_enabled', 'Enable NGINX when using load balancing.');

                return;
            }
            $ids = $this->attachedServerIds();
            if (count($ids) < 2) {
                $validator->errors()->add('load_balance_enabled', 'Select at least two servers (primary + one additional) for load balancing.');

                return;
            }
            $entry = (int) ($this->input('load_balance_entry_server_id') ?: $this->input('server_id'));
            if (! in_array($entry, $ids, true)) {
                $validator->errors()->add('load_balance_entry_server_id', 'The load balancer must be one of the selected servers.');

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
            'server_id'       => [
                'required',
                'integer',
                Rule::exists('servers', 'id')->where(
                    fn ($q) => TeamAccess::for($this->user())->constrainServers($q)
                ),
            ],
            'name'            => ['required', 'string', 'max:255'],
            'deployment_type' => ['required', Rule::in([Project::TYPE_GIT, Project::TYPE_UPLOAD, Project::TYPE_DOCKER])],
            'repo_url'        => ['nullable', 'string', 'max:2048', Rule::requiredIf(fn () => in_array($this->input('deployment_type'), [Project::TYPE_GIT, Project::TYPE_DOCKER], true))],
            'branch'          => ['nullable', 'string', 'max:255', Rule::requiredIf(fn () => in_array($this->input('deployment_type'), [Project::TYPE_GIT, Project::TYPE_DOCKER], true))],
            'deploy_path'     => ['required', 'string', 'max:2048'],
            'build_commands'  => ['sometimes', 'array', 'max:50'],
            'build_commands.*'=> ['string', 'max:8192', new SafeShellCommand],
            'additional_server_ids' => ['sometimes', 'array', 'max:20'],
            'additional_server_ids.*' => [
                'integer',
                Rule::exists('servers', 'id')->where(
                    fn ($q) => TeamAccess::for($this->user())->constrainServers($q)
                ),
            ],
            'git_deploy_key'  => ['nullable', 'string', new SshPrivateKey],
            'git_http_token'  => ['nullable', 'string'],
            'nginx_enabled'    => ['sometimes', 'boolean'],
            'nginx_domain'     => ['required_if:nginx_enabled,true', 'nullable', 'string', 'max:255', new DomainNames()],
            'nginx_upstream_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'nginx_config'     => ['nullable', 'string'],
            'health_check_url'  => ['nullable', 'url', 'max:2048', new PublicEndpoint()],
            'ssl_enabled'       => ['sometimes', 'boolean'],
            'ssl_email'         => ['required_if:ssl_enabled,true', 'nullable', 'email', 'max:255'],
            'notify_on_success' => ['sometimes', 'boolean'],
            'notify_on_failure' => ['sometimes', 'boolean'],
            'notify_email'      => ['nullable', 'email', 'max:255'],
            'notify_slack_url'  => ['nullable', 'url', 'max:2048', new WebhookUrl('slack')],
            'notify_discord_url'=> ['nullable', 'url', 'max:2048', new WebhookUrl('discord')],
            'restart_command'   => ['nullable', 'string', 'max:1024', new SafeShellCommand],
            'zero_downtime'     => ['sometimes', 'boolean', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value && $this->input('deployment_type') === Project::TYPE_DOCKER) {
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
