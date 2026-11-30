@extends('layouts.app')

@section('title', 'Add server')
@section('description', 'Connect a Linux VPS to sshship with SSH key authentication.')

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
        <h1 class="text-xl font-semibold text-slate-50">Add a server</h1>
        <p class="mt-1 text-sm text-slate-400">
            Connect any Linux VPS over SSH. We store the private key encrypted and only use it for your deploys and remote actions.
        </p>
    </div>

    <div class="panel p-5 space-y-4">
        <h2 class="text-sm font-semibold text-slate-200">Set up SSH in 3 steps</h2>
        <ol class="space-y-3 text-sm text-slate-400">
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-sky-500/15 text-xs font-semibold text-sky-300">1</span>
                <div class="min-w-0">
                    <p class="text-slate-300 font-medium">Create a key pair on your laptop</p>
                    <pre class="mt-1.5 overflow-x-auto rounded-lg border border-slate-800 bg-slate-950 px-3 py-2 font-mono text-[11px] text-slate-300">ssh-keygen -t ed25519 -f ~/.ssh/sshship_deploy -N ""</pre>
                </div>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-sky-500/15 text-xs font-semibold text-sky-300">2</span>
                <div class="min-w-0">
                    <p class="text-slate-300 font-medium">Install the public key on the VPS</p>
                    <p class="mt-1 text-xs leading-relaxed">Copy <code class="text-slate-400">~/.ssh/sshship_deploy.pub</code> into the server user’s <code class="text-slate-400">~/.ssh/authorized_keys</code> (often <code class="text-slate-400">root</code>, <code class="text-slate-400">ubuntu</code>, or <code class="text-slate-400">debian</code>).</p>
                </div>
            </li>
            <li class="flex gap-3">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-sky-500/15 text-xs font-semibold text-sky-300">3</span>
                <div class="min-w-0">
                    <p class="text-slate-300 font-medium">Paste the private key below, then Test SSH</p>
                    <p class="mt-1 text-xs leading-relaxed">After you save, we’ll take you to the server page so you can verify the connection. Stuck? See the <a href="{{ route('docs') }}#ssh-key" class="text-sky-400 hover:text-sky-300">SSH key docs</a>.</p>
                </div>
            </li>
        </ol>
    </div>

    <div class="panel p-6">
        <form method="POST" action="{{ route('servers.store') }}" class="space-y-5">
            @csrf

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="name">Server name</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" required
                       placeholder="e.g. Production EU"
                       class="field">
                @error('name')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>

            @include('partials.server-group-fields', ['serverGroups' => $serverGroups ?? collect()])

            @include('partials.server-provider-field', [
                'selectedProvider' => old('provider', 'auto'),
            ])

            <div class="grid md:grid-cols-3 gap-4">
                <div class="md:col-span-2 space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="host">Host / IP</label>
                    <input id="host" name="host" type="text" value="{{ old('host') }}" required
                           placeholder="203.0.113.10 or vps.example.com"
                           class="field">
                    @error('host')
                        <p class="text-xs text-red-400">{{ $message }}</p>
                    @enderror
                </div>
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="port">Port</label>
                    <input id="port" name="port" type="number" value="{{ old('port', 22) }}" min="1" max="65535"
                           class="field">
                    @error('port')
                        <p class="text-xs text-red-400">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="ssh_user">SSH user</label>
                <input id="ssh_user" name="ssh_user" type="text" value="{{ old('ssh_user', 'ubuntu') }}" required
                       placeholder="ubuntu, root, or debian"
                       class="field">
                <p class="text-[11px] text-slate-500">Use the account where you installed the public key. A dedicated deploy user is fine if you already have one.</p>
                @error('ssh_user')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="ssh_private_key">SSH private key</label>
                <textarea id="ssh_private_key" name="ssh_private_key" rows="8" required
                          placeholder="-----BEGIN OPENSSH PRIVATE KEY-----&#10;...&#10;-----END OPENSSH PRIVATE KEY-----"
                          class="field font-mono text-xs resize-none">{{ old('ssh_private_key') }}</textarea>
                <p class="text-[11px] text-slate-500">
                    OpenSSH private key only (no passphrase). Encrypted as soon as you save.
                </p>
                @error('ssh_private_key')
                    <p class="text-xs text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <details class="rounded-lg border border-slate-800 bg-slate-950/40 px-4 py-3">
                <summary class="cursor-pointer text-xs font-medium text-slate-300 select-none">
                    Optional: pin SSH host keys
                </summary>
                <div class="mt-3 space-y-1.5">
                    <label class="block text-xs font-medium text-slate-400" for="ssh_known_hosts">Host keys</label>
                    <textarea id="ssh_known_hosts" name="ssh_known_hosts" rows="3"
                              placeholder="ssh-keyscan -p 22 your.host.example"
                              class="field font-mono text-xs resize-none">{{ old('ssh_known_hosts') }}</textarea>
                    <p class="text-[11px] text-slate-500">
                        Paste <code class="text-slate-400">ssh-keyscan</code> output to verify the server identity on later connections. Safe to skip for now.
                    </p>
                    @error('ssh_known_hosts')
                        <p class="text-xs text-red-400">{{ $message }}</p>
                    @enderror
                </div>
            </details>

            <div class="flex items-center gap-3 pt-2 border-t border-slate-800">
                <button type="submit" class="btn-primary">
                    Save and continue
                </button>
                <a href="{{ route('servers.index') }}" class="btn-ghost">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</div>
@endsection
