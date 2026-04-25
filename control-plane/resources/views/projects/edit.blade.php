@extends('layouts.app')

@section('title', 'Edit – '.$project->name)
@section('description', 'Update configuration for project '.$project->name.' on StackPilot.')

@section('breadcrumb')
    <a href="{{ route('projects.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Projects</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <a href="{{ route('projects.show', $project) }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">{{ $project->name }}</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">Edit</span>
@endsection

@section('content')
<div class="w-full max-w-none space-y-6">

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Edit project</h1>
        <p class="mt-1 text-sm text-slate-400">Updating <span class="text-slate-200">{{ $project->name }}</span>.</p>
    </div>

    <form method="POST" action="{{ route('projects.update', $project) }}" class="space-y-5">
        @csrf
        @method('PUT')

        {{-- General --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">General</h2>

            <div class="grid md:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="name">Project name</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $project->name) }}" required
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('name')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="server_id">Primary server</label>
                    <select id="server_id" name="server_id" required
                            class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition appearance-none">
                        @foreach ($servers as $server)
                            <option value="{{ $server->id }}" @selected(old('server_id', $project->server_id) == $server->id)>
                                {{ $server->name }} ({{ $server->host }})
                            </option>
                        @endforeach
                    </select>
                    @error('server_id')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>

            {{-- Multi-server (additional) --}}
            @php $additionalServerIds = $project->servers()->wherePivot('is_primary', false)->pluck('servers.id')->toArray(); @endphp
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300">Additional servers <span class="text-slate-600">(optional — multi-server deploy)</span></label>
                <p class="text-[11px] text-slate-500 mb-2">Every deployment will also run on these servers in parallel.</p>
                <div class="grid sm:grid-cols-2 gap-2">
                    @foreach ($servers as $server)
                        @if ($server->id != old('server_id', $project->server_id))
                        <label class="flex items-center gap-2.5 rounded-lg border border-slate-800 bg-slate-900/50 px-3 py-2 cursor-pointer hover:border-slate-700 transition-colors">
                            <input type="checkbox" name="additional_server_ids[]" value="{{ $server->id }}"
                                   @checked(in_array($server->id, old('additional_server_ids', $additionalServerIds)))
                                   class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500">
                            <div class="min-w-0">
                                <p class="text-xs font-medium text-slate-300 truncate">{{ $server->name }}</p>
                                <p class="text-[10px] text-slate-600 truncate">{{ $server->host }}</p>
                            </div>
                        </label>
                        @endif
                    @endforeach
                    @if ($servers->count() <= 1)
                        <p class="text-xs text-slate-600 col-span-2">No other servers available. <a href="{{ route('servers.create') }}" class="text-indigo-400 hover:text-indigo-300">Add more servers</a> to enable multi-server deploys.</p>
                    @endif
                </div>
            </div>

            @include('projects.partials.load-balancing', ['servers' => $servers, 'limits' => $limits, 'project' => $project])

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="deploy_path">Deploy path on server</label>
                <input id="deploy_path" name="deploy_path" type="text" value="{{ old('deploy_path', $project->deploy_path) }}" required
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                @error('deploy_path')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        {{-- Source --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Source</h2>
                @php
                    $srcBadge = match ($project->deployment_type) {
                        \App\Models\Project::TYPE_GIT => 'border-sky-500/30 bg-sky-500/10 text-sky-300',
                        \App\Models\Project::TYPE_DOCKER => 'border-cyan-500/30 bg-cyan-500/10 text-cyan-300',
                        default => 'border-violet-500/30 bg-violet-500/10 text-violet-300',
                    };
                @endphp
                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium {{ $srcBadge }}">
                    {{ strtoupper($project->deployment_type) }}
                </span>
            </div>

            <input type="hidden" name="deployment_type" value="{{ $project->deployment_type }}">

            @if (in_array($project->deployment_type, [\App\Models\Project::TYPE_GIT, \App\Models\Project::TYPE_DOCKER], true))
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="repo_url">Repository URL</label>
                    <input id="repo_url" name="repo_url" type="text" value="{{ old('repo_url', $project->repo_url) }}"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('repo_url')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="grid md:grid-cols-2 gap-4">
                    <div class="space-y-1.5">
                        <label class="block text-xs font-medium text-slate-300" for="branch">Branch</label>
                        <input id="branch" name="branch" type="text" value="{{ old('branch', $project->branch) }}"
                               class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                        @error('branch')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                    </div>
                    <div class="space-y-1.5">
                        <label class="block text-xs font-medium text-slate-300" for="git_deploy_key">
                            SSH deploy key <span class="text-slate-600 font-normal">(paste to replace)</span>
                        </label>
                        <textarea id="git_deploy_key" name="git_deploy_key" rows="3"
                                  placeholder="-----BEGIN OPENSSH PRIVATE KEY-----..."
                                  class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-xs text-slate-200 placeholder-slate-700 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition resize-none">{{ old('git_deploy_key') }}</textarea>
                        <label class="mt-2 inline-flex items-center gap-2 text-xs text-slate-400">
                            <input type="checkbox" name="clear_git_deploy_key" value="1" @checked(old('clear_git_deploy_key'))
                                   class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-red-500">
                            Clear existing deploy key
                        </label>
                        @error('git_deploy_key')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="git_http_token">
                        Git HTTPS token (PAT) <span class="text-slate-600 font-normal">(optional — used when repo URL is https://)</span>
                    </label>
                    <input id="git_http_token" name="git_http_token" type="password" value="{{ old('git_http_token') }}"
                           placeholder="Leave blank to keep existing"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-700 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    <label class="mt-2 inline-flex items-center gap-2 text-xs text-slate-400">
                        <input type="checkbox" name="clear_git_http_token" value="1" @checked(old('clear_git_http_token'))
                               class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-red-500">
                        Clear existing HTTPS token
                    </label>
                    @error('git_http_token')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            @endif
        </div>

        {{-- Build pipeline --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-4">
            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Build pipeline</h2>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="build_commands">Build commands</label>
                <textarea id="build_commands" name="build_commands" rows="6"
                          placeholder="One command per line"
                          class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-xs text-slate-200 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition resize-none">{{ old('build_commands', implode("\n", $project->build_commands ?? [])) }}</textarea>
                <p class="text-[11px] text-slate-500">One command per line. Each runs under <code class="text-slate-400">set -euo pipefail</code>.</p>
                @if ($project->deployment_type === \App\Models\Project::TYPE_DOCKER)
                    <p class="text-[11px] text-cyan-500/90 leading-relaxed border border-cyan-500/20 rounded-lg px-3 py-2 bg-cyan-500/5 mt-2">
                        <strong class="text-cyan-400">Docker Compose:</strong> after these commands, deploy runs <code class="text-slate-400">docker compose up --build -d</code> (image build + start). The executor will bootstrap Docker via apt or <code class="text-slate-400">get.docker.com</code> when Compose is missing, if the SSH user is root or has passwordless sudo.
                    </p>
                @endif
                @error('build_commands')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        {{-- NGINX --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">NGINX</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Automatically write and reload an NGINX vhost after every deploy.</p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" id="nginx_enabled" name="nginx_enabled" value="1"
                           @checked(old('nginx_enabled', $project->nginx_enabled))
                           class="sr-only peer">
                    <div class="w-9 h-5 bg-slate-700 rounded-full peer peer-checked:bg-emerald-500 transition-colors after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-4"></div>
                    <span class="ml-2 text-xs text-slate-400 peer-checked:text-emerald-400 transition-colors">Enable</span>
                </label>
            </div>

            <div id="nginx-fields" class="space-y-4">
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="nginx_domain">Domain / IP</label>
                    <input id="nginx_domain" name="nginx_domain" type="text"
                           value="{{ old('nginx_domain', $project->nginx_domain) }}"
                           placeholder="example.com  or  203.0.113.10"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    <p class="text-[11px] text-slate-500">Used as <code class="text-slate-400">server_name</code> in the NGINX config.</p>
                    @error('nginx_domain')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>

                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="nginx_upstream_port">
                        Upstream port <span class="text-slate-600 font-normal">(Node/Next only)</span>
                    </label>
                    <div class="flex items-center gap-2">
                        <input id="nginx_upstream_port" name="nginx_upstream_port" type="number" min="1" max="65535"
                               value="{{ old('nginx_upstream_port', $project->nginx_upstream_port ?? 3000) }}"
                               placeholder="3000"
                               class="w-32 rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                        <button type="button" id="suggest-port-btn"
                                class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-xs text-slate-300 hover:bg-slate-700 transition-colors">
                            Suggest free port
                        </button>
                    </div>
                    <p class="text-[11px] text-slate-500">
                        If you have multiple Node apps on one server, give each one a different port, and make sure your app listens on the same <code class="text-slate-400">PORT</code>.
                    </p>
                    @error('nginx_upstream_port')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>

                <div class="space-y-1.5">
                    <div class="flex items-center justify-between">
                        <label class="block text-xs font-medium text-slate-300" for="nginx_config">
                            NGINX config <span class="text-slate-600 font-normal">(optional — auto-generated if blank)</span>
                        </label>
                        <button type="button" id="nginx-preview-btn"
                                class="text-[11px] text-emerald-400 hover:text-emerald-300 transition-colors">
                            Preview auto-config
                        </button>
                    </div>
                    <textarea id="nginx_config" name="nginx_config" rows="12"
                              placeholder="Leave blank to use the auto-generated config."
                              class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-xs text-slate-200 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition resize-none">{{ old('nginx_config', $project->nginx_config) }}</textarea>
                    <p class="text-[11px] text-slate-500">
                        Written to <code class="text-slate-400">/etc/nginx/sites-available/&lt;domain&gt;</code>, symlinked, tested, and nginx reloaded.
                    </p>
                    @error('nginx_config')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        {{-- Health Check --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-4">
            <div>
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Health check</h2>
                <p class="text-[11px] text-slate-500 mt-0.5">Pinged after every deploy and every 5 minutes.</p>
            </div>
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="health_check_url">URL <span class="text-slate-600 font-normal">(optional)</span></label>
                <input id="health_check_url" name="health_check_url" type="url"
                       value="{{ old('health_check_url', $project->health_check_url) }}"
                       placeholder="https://example.com/health"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                @error('health_check_url')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        {{-- SSL --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">SSL / HTTPS</h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Certbot runs after NGINX setup. Requires NGINX to be enabled.</p>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" id="ssl_enabled" name="ssl_enabled" value="1"
                           @checked(old('ssl_enabled', $project->ssl_enabled)) class="sr-only peer">
                    <div class="w-9 h-5 bg-slate-700 rounded-full peer peer-checked:bg-sky-500 transition-colors after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-4"></div>
                    <span class="ml-2 text-xs text-slate-400 peer-checked:text-sky-400 transition-colors">Enable</span>
                </label>
            </div>
            <div id="ssl-fields" class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="ssl_email">Email for Let's Encrypt <span class="text-slate-600 font-normal">(optional)</span></label>
                <input id="ssl_email" name="ssl_email" type="email"
                       value="{{ old('ssl_email', $project->ssl_email) }}"
                       placeholder="admin@example.com"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                @error('ssl_email')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>
        </div>

        {{-- Notifications --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Notifications</h2>

            <div class="grid md:grid-cols-2 gap-4">
                <label class="flex items-center gap-2.5 cursor-pointer">
                    <input type="checkbox" name="notify_on_success" value="1"
                           @checked(old('notify_on_success', $project->notify_on_success))
                           class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500 focus:ring-emerald-500/50">
                    <span class="text-sm text-slate-300">Notify on success</span>
                </label>
                <label class="flex items-center gap-2.5 cursor-pointer">
                    <input type="checkbox" name="notify_on_failure" value="1"
                           @checked(old('notify_on_failure', $project->notify_on_failure ?? true))
                           class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500 focus:ring-emerald-500/50">
                    <span class="text-sm text-slate-300">Notify on failure</span>
                </label>
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="notify_email">Email <span class="text-slate-600 font-normal">(optional)</span></label>
                <input id="notify_email" name="notify_email" type="email" value="{{ old('notify_email', $project->notify_email) }}"
                       placeholder="ops@example.com"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
            </div>

            <div class="grid md:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="notify_slack_url">Slack webhook URL</label>
                    <input id="notify_slack_url" name="notify_slack_url" type="url" value="{{ old('notify_slack_url', $project->notify_slack_url) }}"
                           placeholder="https://hooks.slack.com/services/…"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                </div>
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="notify_discord_url">Discord webhook URL</label>
                    <input id="notify_discord_url" name="notify_discord_url" type="url" value="{{ old('notify_discord_url', $project->notify_discord_url) }}"
                           placeholder="https://discord.com/api/webhooks/…"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                </div>
            </div>
        </div>

        {{-- Process restart --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-3">
            <div>
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Process restart</h2>
                <p class="text-xs text-slate-500 mt-0.5">Command to run after deployment (e.g. <code class="text-slate-400">systemctl restart myapp</code> or <code class="text-slate-400">pm2 reload myapp</code>). Non-fatal on failure.</p>
            </div>
            <input id="restart_command" name="restart_command" type="text" value="{{ old('restart_command', $project->restart_command) }}"
                   placeholder="systemctl restart myapp"
                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition font-mono">
        </div>

        {{-- Zero-downtime --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
            <div>
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Zero-downtime deploys</h2>
                <p class="text-xs text-slate-500 mt-0.5">Uses a <code class="text-slate-400">releases/</code> folder strategy with an atomic <code class="text-slate-400">current</code> symlink swap. Old releases are pruned automatically.</p>
            </div>
            <label class="flex items-center gap-2.5 cursor-pointer">
                <input type="checkbox" name="zero_downtime" value="1"
                       @checked(old('zero_downtime', $project->zero_downtime))
                       class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500 focus:ring-emerald-500/50">
                <span class="text-sm text-slate-300">Enable zero-downtime deploys</span>
            </label>
            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="keep_releases">Releases to keep</label>
                <input id="keep_releases" name="keep_releases" type="number" min="2" max="20"
                       value="{{ old('keep_releases', $project->keep_releases ?? 5) }}"
                       class="w-24 rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
            </div>
        </div>

        <div class="flex items-center gap-3">
            <button type="submit"
                    class="rounded-lg bg-emerald-500 px-5 py-2.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Save changes
            </button>
            <a href="{{ route('projects.show', $project) }}"
               class="text-sm text-slate-400 hover:text-slate-200 transition-colors">
                Cancel
            </a>
        </div>
    </form>
</div>

<script>
(function () {
    const SUGGEST_PORT_URL = @json(route('servers.suggest-port', $project->server));

    async function suggestFreePort() {
        const portEl = document.getElementById('nginx_upstream_port');
        if (!portEl) return;
        const btn = document.getElementById('suggest-port-btn');
        if (btn) { btn.disabled = true; btn.textContent = 'Checking…'; }
        try {
            const r = await fetch(SUGGEST_PORT_URL + '?start=3000&step=10', { headers: { 'Accept': 'application/json' }});
            const j = await r.json();
            if (!r.ok || !j.ok) throw new Error(j.message || 'Failed to check ports.');
            portEl.value = String(j.port || 3000);
            portEl.dispatchEvent(new Event('change'));
        } catch (e) {
            alert(e.message || 'Failed to suggest a port.');
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = 'Suggest free port'; }
        }
    }

    document.getElementById('suggest-port-btn')?.addEventListener('click', suggestFreePort);

    const nginxToggle = document.getElementById('nginx_enabled');
    const nginxFields = document.getElementById('nginx-fields');
    function toggleNginx() {
        nginxFields.style.display = nginxToggle.checked ? '' : 'none';
    }
    nginxToggle.addEventListener('change', toggleNginx);
    toggleNginx();

    const sslToggle = document.getElementById('ssl_enabled');
    const sslFields = document.getElementById('ssl-fields');
    function toggleSsl() { sslFields.style.display = sslToggle.checked ? '' : 'none'; }
    sslToggle.addEventListener('change', toggleSsl);
    toggleSsl();

    document.getElementById('nginx-preview-btn').addEventListener('click', function () {
        const domain = document.getElementById('nginx_domain').value.trim() || 'example.com';
        const deployPath = document.getElementById('deploy_path').value.trim() || '/opt/deploys/my-app';
        const upstreamPort = (document.getElementById('nginx_upstream_port')?.value || '3000').trim();
        const build = (document.getElementById('build_commands')?.value || '').toLowerCase();
        const restart = (document.getElementById('restart_command')?.value || '').toLowerCase();
        const looksLikeNode = build.includes('npm ') || build.includes('pnpm ') || build.includes('yarn ') || restart.includes('pm2') || restart.includes('node ');

        let cfg = '';
        if (looksLikeNode) {
            cfg = `server {\n    listen 80;\n    server_name ${domain};\n\n    location / {\n        proxy_pass http://127.0.0.1:${upstreamPort};\n        proxy_http_version 1.1;\n        proxy_set_header Upgrade $http_upgrade;\n        proxy_set_header Connection $connection_upgrade;\n        proxy_set_header Host $host;\n        proxy_set_header X-Real-IP $remote_addr;\n        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;\n        proxy_set_header X-Forwarded-Proto $scheme;\n        proxy_cache_bypass $http_upgrade;\n    }\n\n    access_log /var/log/nginx/${domain}-access.log;\n    error_log  /var/log/nginx/${domain}-error.log;\n}`;
            cfg = `map $http_upgrade $connection_upgrade {\n    default upgrade;\n    '' close;\n}\n\n` + cfg;
        } else {
            cfg = `server {\n    listen 80;\n    server_name ${domain};\n\n    root ${deployPath};\n    index index.html index.htm;\n\n    location / {\n        try_files $uri $uri/ =404;\n    }\n\n    access_log /var/log/nginx/${domain}-access.log;\n    error_log  /var/log/nginx/${domain}-error.log;\n}`;
        }
        const ta = document.getElementById('nginx_config');
        if (!ta.value.trim()) {
            ta.value = cfg;
        } else if (confirm('Replace current config with the auto-generated preview?')) {
            ta.value = cfg;
        }
    });
})();
</script>
@endsection
