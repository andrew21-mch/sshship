@extends('layouts.app')
@section('title', 'New Storage Server')

@section('breadcrumb')
    <a href="{{ route('storage.index') }}" class="text-sm text-slate-500 hover:text-slate-300">Object Storage</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <span class="text-sm text-slate-400">New storage server</span>
@endsection

@section('content')
<div class="w-full max-w-2xl space-y-6">

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Set up a storage server</h1>
        <p class="mt-1 text-sm text-slate-400">StackPilot will install <span class="text-slate-300">MinIO</span> on your server — giving you a private S3-compatible object storage endpoint you can use from any code or tool.</p>
    </div>

    @if ($errors->any())
        <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300 space-y-1">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    @if ($servers->isEmpty())
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-8 text-center">
            <p class="text-slate-400 font-medium">No servers registered yet</p>
            <p class="text-xs text-slate-600 mt-1">Add a server first, then come back to set it up as a storage server.</p>
            <a href="{{ route('servers.create') }}"
               class="mt-4 inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Add a server
            </a>
        </div>
    @else
        <form method="POST" action="{{ route('storage.store') }}" class="space-y-5 rounded-xl border border-slate-800 bg-slate-900/60 p-6">
            @csrf

            <div class="space-y-1.5">
                <label class="text-xs font-medium text-slate-300">Name</label>
                <input name="name" type="text" required value="{{ old('name') }}"
                       placeholder="My Storage Server"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                <p class="text-[11px] text-slate-600">A friendly label so you can identify this storage service.</p>
            </div>

            <div class="space-y-1.5">
                <label class="text-xs font-medium text-slate-300">Server</label>
                <select name="server_id" required
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 appearance-none">
                    <option value="">— pick a server —</option>
                    @foreach ($servers as $server)
                        <option value="{{ $server->id }}" {{ old('server_id') == $server->id ? 'selected' : '' }}>
                            {{ $server->name }} ({{ $server->host }})
                        </option>
                    @endforeach
                </select>
                <p class="text-[11px] text-slate-600">MinIO will be installed on this server. It must be accessible via SSH.</p>
            </div>

            <div class="grid sm:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">S3 API port</label>
                    <input name="port" type="number" required value="{{ old('port', 9000) }}" min="1" max="65535"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 transition">
                    <p class="text-[11px] text-slate-600">The port your code will connect to (default: 9000).</p>
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300">Web console port</label>
                    <input name="console_port" type="number" required value="{{ old('console_port', 9001) }}" min="1" max="65535"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 transition">
                    <p class="text-[11px] text-slate-600">MinIO's browser console (default: 9001).</p>
                </div>
            </div>

            <div class="space-y-1.5">
                <label class="text-xs font-medium text-slate-300">Data directory</label>
                <input name="data_path" type="text" required value="{{ old('data_path', '/var/lib/minio') }}"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm font-mono text-slate-50 outline-none focus:border-emerald-500 transition">
                <p class="text-[11px] text-slate-600">Path on the server where object data will be stored. Make sure the volume has enough space.</p>
            </div>

            {{-- Info box --}}
            <div class="rounded-lg border border-slate-800 bg-slate-950/60 p-4 space-y-2 text-xs text-slate-400">
                <p class="font-semibold text-slate-300">What happens next</p>
                <ul class="space-y-1 list-disc list-inside">
                    <li>StackPilot generates a unique access key + secret key for this service.</li>
                    <li>A provisioning job SSHs into your server, downloads MinIO, and installs it as a systemd service.</li>
                    <li>Once active, you'll see your endpoint URL and credentials — ready to paste into any S3 SDK.</li>
                    <li>You can open port {{ old('port', 9000) }} in your firewall to allow external access, or keep it private and use an SSH tunnel.</li>
                </ul>
            </div>

            <div class="flex items-center gap-3 pt-1">
                <button type="submit"
                        class="rounded-lg bg-emerald-500 px-5 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                    Install MinIO & provision
                </button>
                <a href="{{ route('storage.index') }}" class="text-sm text-slate-400 hover:text-slate-200">Cancel</a>
            </div>
        </form>
    @endif

</div>
@endsection
