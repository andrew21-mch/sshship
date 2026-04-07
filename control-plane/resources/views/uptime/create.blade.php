@extends('layouts.app')

@section('title', 'New uptime check')

@section('content')
<div class="max-w-2xl space-y-6">
    <div>
        <h1 class="text-2xl font-semibold text-slate-100">New uptime check</h1>
        <p class="mt-1 text-sm text-slate-400">Create an HTTP or TCP check. Incidents open after consecutive failures.</p>
    </div>

    @if ($errors->any())
        <div class="rounded-xl border border-amber-500/20 bg-amber-500/10 px-4 py-3 text-sm text-amber-200">
            <p class="font-medium">Fix the following:</p>
            <ul class="mt-2 list-disc pl-5 space-y-1 text-amber-100/90">
                @foreach ($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('uptime.store') }}" class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-5">
        @csrf

        <div>
            <label class="block text-xs font-medium text-slate-300">Name</label>
            <input name="name" value="{{ old('name') }}" class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" placeholder="Homepage check" />
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-300">Type</label>
                <select name="type" class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200">
                    <option value="http" @selected(old('type', $type)==='http')>HTTP</option>
                    <option value="tcp" @selected(old('type', $type)==='tcp')>TCP</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-300">Attach to server (optional)</label>
                <select name="server_id" class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200">
                    <option value="">—</option>
                    @foreach($servers as $s)
                        <option value="{{ $s->id }}" @selected((int) old('server_id', $serverId)===$s->id)>
                            {{ $s->name }} ({{ $s->host }}:{{ $s->port }})
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="rounded-lg border border-slate-800 bg-slate-950/40 p-4 space-y-4">
            <div>
                <label class="block text-xs font-medium text-slate-300">HTTP URL</label>
                <input name="url" value="{{ old('url') }}" class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200 font-mono" placeholder="https://example.com/health" />
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-300">Expected status</label>
                    <input name="expected_status" value="{{ old('expected_status', 200) }}" class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" />
                </div>
            </div>

            <div class="border-t border-slate-800 pt-4">
                <label class="block text-xs font-medium text-slate-300">TCP host</label>
                <input name="host" value="{{ old('host') }}" class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200 font-mono" placeholder="1.2.3.4" />
                <div class="mt-3">
                    <label class="block text-xs font-medium text-slate-300">TCP port</label>
                    <input name="port" value="{{ old('port') }}" class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" placeholder="443" />
                </div>
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-300">Interval (seconds)</label>
                <input name="interval_seconds" value="{{ old('interval_seconds', 60) }}" class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" />
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-300">Timeout (seconds)</label>
                <input name="timeout_seconds" value="{{ old('timeout_seconds', 10) }}" class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" />
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-300">Failure threshold</label>
                <input name="failure_threshold" value="{{ old('failure_threshold', 3) }}" class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" />
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-300">Recovery threshold</label>
                <input name="recovery_threshold" value="{{ old('recovery_threshold', 1) }}" class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200" />
            </div>
        </div>

        <div class="flex items-center gap-3">
            <button type="submit" class="rounded-lg bg-emerald-500/15 px-4 py-2 text-sm font-medium text-emerald-200 hover:bg-emerald-500/25 transition-colors">
                Create check
            </button>
            <a href="{{ route('uptime.index') }}" class="text-sm text-slate-400 hover:text-slate-200">Cancel</a>
        </div>
    </form>
</div>
@endsection

