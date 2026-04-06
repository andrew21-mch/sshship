@extends('layouts.app')

@section('title', 'Add server')
@section('description', 'Connect a new VPS server to StackPilot using SSH key-based authentication.')

@section('breadcrumb')
    <a href="{{ route('servers.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Servers</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">Add server</span>
@endsection

@section('content')
<div class="max-w-2xl mx-auto space-y-6">

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Add server</h1>
        <p class="mt-1 text-sm text-slate-400">
            Connect a VPS via SSH. Your private key is encrypted immediately on save.
        </p>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6">
        <form method="POST" action="{{ route('servers.store') }}" class="space-y-5">
            @csrf

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="name">Server name</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" required
                       placeholder="e.g. Production VPS"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                @error('name')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid md:grid-cols-3 gap-4">
                <div class="md:col-span-2 space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="host">Host / IP address</label>
                    <input id="host" name="host" type="text" value="{{ old('host') }}" required
                           placeholder="192.168.1.1 or example.com"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('host')
                        <p class="text-xs text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="port">Port</label>
                    <input id="port" name="port" type="number" value="{{ old('port', 22) }}" min="1" max="65535"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('port')
                        <p class="text-xs text-red-400">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="ssh_user">SSH user</label>
                <input id="ssh_user" name="ssh_user" type="text" value="{{ old('ssh_user', 'deploy') }}" required
                       placeholder="deploy"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                @error('ssh_user')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="ssh_private_key">SSH private key</label>
                <textarea id="ssh_private_key" name="ssh_private_key" rows="8" required
                          placeholder="-----BEGIN OPENSSH PRIVATE KEY-----&#10;...&#10;-----END OPENSSH PRIVATE KEY-----"
                          class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-xs text-slate-200 placeholder-slate-700 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition resize-none">{{ old('ssh_private_key') }}</textarea>
                <p class="text-[11px] text-slate-500">
                    Paste an OpenSSH private key. Password-protected keys are not supported. Stored encrypted immediately on save.
                </p>
                @error('ssh_private_key')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="ssh_known_hosts">SSH host keys <span class="text-slate-500 font-normal">(optional)</span></label>
                <textarea id="ssh_known_hosts" name="ssh_known_hosts" rows="4"
                          placeholder="Paste output of: ssh-keyscan -p 22 your.host.example"
                          class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 font-mono text-xs text-slate-200 placeholder-slate-700 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition resize-none">{{ old('ssh_known_hosts') }}</textarea>
                <p class="text-[11px] text-slate-500">
                    When set, deploys, terminal, and remote actions verify the server’s SSH host key (MITM protection). Leave empty to keep the previous permissive behavior. Use the same host (or IP) and port as above in <code class="text-slate-400">ssh-keyscan</code>.
                </p>
                @error('ssh_known_hosts')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center gap-3 pt-2 border-t border-slate-800">
                <button type="submit"
                        class="rounded-lg bg-emerald-500 px-5 py-2.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                    Save server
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
