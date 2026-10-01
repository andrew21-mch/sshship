<?php

namespace App\Http\Requests;

use App\Rules\SshPrivateKey;
use Illuminate\Foundation\Http\FormRequest;

class UpdateServerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'host' => ['sometimes', 'string', 'max:255'],
            'port' => ['sometimes', 'integer', 'min:1', 'max:65535'],
            'ssh_user' => ['sometimes', 'string', 'max:255'],
            'ssh_private_key' => ['sometimes', 'nullable', 'string', new SshPrivateKey],
            'ssh_known_hosts' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'infra_ignore_docker' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'infra_ignore_systemd' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'server_group_id' => ['sometimes', 'nullable'],
            'server_group_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'provider' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}
