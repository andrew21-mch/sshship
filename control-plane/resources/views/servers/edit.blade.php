@extends('layouts.app')

@section('title', 'Edit – '.$server->name)
@section('description', 'Update SSH connection details for server '.$server->name.' in sshship.')

@section('breadcrumb')
    <a href="{{ route('servers.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Servers</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">Edit</span>
@endsection

@section('content')
<div class="max-w-2xl mx-auto space-y-6">

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Edit server</h1>
        <p class="mt-1 text-sm text-slate-400">Update connection details for <span class="text-slate-200">{{ $server->name }}</span>.</p>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6">
        <form method="POST" action="{{ route('servers.update', $server) }}" class="space-y-5">
            @csrf
            @method('PUT')

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="name">Server name</label>
                <input id="name" name="name" type="text" value="{{ old('name', $server->name) }}" required
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                @error('name')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>

            @include('partials.server-group-fields', [
                'server' => $server,
                'serverGroups' => $serverGroups ?? collect(),
                'selectClass' => 'w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition',
                'inputClass' => 'w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition',
            ])

            @include('partials.server-provider-field', [
                'selectedProvider' => old('provider', $server->provider ?: 'auto'),
                'inputClass' => 'w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition',
            ])

            <div class="grid md:grid-cols-3 gap-4">
                <div class="md:col-span-2 space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="host">Host / IP address</label>
                    <input id="host" name="host" type="text" value="{{ old('host', $server->host) }}" required
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                    @error('host')
                        <p class="text-xs text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="port">Port</label>
                    <input id="port" name="port" type="number" value="{{ old('port', $server->port) }}" min="1" max="65535"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                    @error('port')
                        <p class="text-xs text-red-400">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="ssh_user">SSH user</label>
                <input id="ssh_user" name="ssh_user" type="text" value="{{ old('ssh_user', $server->ssh_user) }}" required
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition">
                @error('ssh_user')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="ssh_private_key">SSH private key</label>
                <textarea id="ssh_private_key" name="ssh_private_key" rows="6"
                          placeholder="Leave blank to keep the current key."
                          class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-xs text-slate-200 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition resize-none">{{ old('ssh_private_key') }}</textarea>
                <p class="text-[11px] text-slate-500">
                    Leave blank to keep the existing encrypted key. Only fill this if you want to replace it.
                </p>
                @error('ssh_private_key')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="ssh_known_hosts">SSH host keys <span class="text-slate-500 font-normal">(optional)</span></label>
                <textarea id="ssh_known_hosts" name="ssh_known_hosts" rows="4"
                          placeholder="ssh-keyscan output; leave empty to clear pinning"
                          class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-xs text-slate-200 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition resize-none">{{ old('ssh_known_hosts', $server->ssh_known_hosts) }}</textarea>
                <p class="text-[11px] text-slate-500">
                    When set, connections require this host key. Clear the field and save to disable pinning.
                </p>
                @error('ssh_known_hosts')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>

            @if($limits->can('docker_monitoring'))
                @php
                    $ig = is_array($server->infra_health_ignore) ? $server->infra_health_ignore : [];
                    $dockerDefault = old('infra_ignore_docker', implode("\n", is_array($ig['docker'] ?? null) ? $ig['docker'] : []));
                    $systemdDefault = old('infra_ignore_systemd', implode("\n", is_array($ig['systemd'] ?? null) ? $ig['systemd'] : []));
                @endphp
                <div class="rounded-lg border border-slate-800 bg-slate-950/40 p-4 space-y-4">
                    <div>
                        <h2 class="text-xs font-semibold text-slate-200">Infra alert ignore list</h2>
                        <p class="mt-1 text-[11px] text-slate-500">
                            Suppress Docker container alerts for known noisy services (one name per line). Does not hide metrics.
                            systemd alerts only fire for units you explicitly watch; the list below only hides units from watch suggestions.
                        </p>
                    </div>
                    <div class="space-y-1.5">
                        <label class="block text-xs font-medium text-slate-300" for="infra_ignore_docker">Docker container names</label>
                        <textarea id="infra_ignore_docker" name="infra_ignore_docker" rows="4"
                                  placeholder="e.g. certbot&#10;some-sidecar"
                                  class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-xs text-slate-200 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition resize-none">{{ $dockerDefault }}</textarea>
                        @error('infra_ignore_docker')
                            <p class="text-xs text-red-400">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="space-y-1.5">
                        <label class="block text-xs font-medium text-slate-300" for="infra_ignore_systemd">systemd units (watch suggestions)</label>
                        <textarea id="infra_ignore_systemd" name="infra_ignore_systemd" rows="4"
                                  placeholder="e.g. nginx.service&#10;or nginx (suffix added automatically)"
                                  class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-xs text-slate-200 placeholder-slate-600 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition resize-none">{{ $systemdDefault }}</textarea>
                        @error('infra_ignore_systemd')
                            <p class="text-xs text-red-400">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            @endif

            <div class="flex items-center gap-3 pt-2 border-t border-slate-800">
                <button type="submit"
                        class="btn-primary">
                    Save changes
                </button>
                <a href="{{ route('servers.index') }}"
                   class="text-sm text-slate-400 hover:text-slate-200 transition-colors">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</div>
@endsection
