@extends('layouts.app')
@section('title', 'Admin – Executor settings')

@section('content')
<div class="w-full max-w-3xl space-y-6">

    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Executor settings</h1>
            <p class="mt-1 text-sm text-slate-400">
                Control how the Laravel control plane calls the Go executor. Changes update <code class="text-slate-300">.env</code>.
            </p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="text-xs text-slate-500 hover:text-slate-300 transition-colors shrink-0">← Admin dashboard</a>
    </div>

    @if (session('status'))
        <div class="rounded-xl border border-emerald-500/20 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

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

    <form method="POST" action="{{ route('admin.executor-settings.update') }}" class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 space-y-5">
        @csrf

        <div>
            <label class="block text-xs font-medium text-slate-300">Executor URL</label>
            <p class="mt-1 text-xs text-slate-500">Laravel will call <code class="text-slate-400">/deploy</code>, <code class="text-slate-400">/exec</code>, etc. under this base URL.</p>
            <input name="executor_url" value="{{ old('executor_url', $executorUrl) }}"
                   class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200 placeholder:text-slate-600 focus:outline-none focus:ring-2 focus:ring-emerald-500/30"
                   placeholder="http://127.0.0.1:9090" />
        </div>

        <div class="flex items-start gap-3">
            <input type="checkbox" name="exec_enabled" value="1" {{ old('exec_enabled', $execEnabled) ? 'checked' : '' }}
                   class="mt-1 h-4 w-4 rounded border-slate-700 bg-slate-950/60 text-emerald-500 focus:ring-emerald-500/30" />
            <div>
                <label class="text-sm font-medium text-slate-200">Enable executor <code class="text-slate-300">POST /exec</code></label>
                <p class="mt-1 text-xs text-slate-500">
                    When disabled, metrics collection and other features that run remote commands over SSH will not work.
                    Deployments still use <code class="text-slate-400">POST /deploy</code>.
                </p>
            </div>
        </div>

        <div>
            <label class="block text-xs font-medium text-slate-300">Executor shared secret</label>
            <p class="mt-1 text-xs text-slate-500">
                Stored in <code class="text-slate-400">EXECUTOR_SHARED_SECRET</code>. Current: {{ $sharedSecretSet ? 'set' : 'not set' }}.
                Leave blank to keep the current value.
            </p>
            <input name="shared_secret" value=""
                   class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200 placeholder:text-slate-600 focus:outline-none focus:ring-2 focus:ring-emerald-500/30"
                   placeholder="(leave blank to keep current)" />
        </div>

        <div>
            <label class="block text-xs font-medium text-slate-300">Executor API allowlist (Go executor)</label>
            <p class="mt-1 text-xs text-slate-500">
                Writes <code class="text-slate-400">EXECUTOR_ALLOWED_SOURCE_CIDRS</code> (for the Go executor). Use this to restrict who can call
                <code class="text-slate-400">/deploy</code>, <code class="text-slate-400">/exec</code>, <code class="text-slate-400">/ssh-test</code>, <code class="text-slate-400">/status</code>, <code class="text-slate-400">/logs</code>.
                Example: <code class="text-slate-400">127.0.0.1/32</code> or <code class="text-slate-400">10.0.2.15/32,10.0.2.16/32</code>.
            </p>
            <input name="allowed_source_cidrs" value="{{ old('allowed_source_cidrs', $allowedSourceCidrs) }}"
                   class="mt-2 w-full rounded-lg border border-slate-800 bg-slate-950/60 px-3 py-2 text-sm text-slate-200 placeholder:text-slate-600 focus:outline-none focus:ring-2 focus:ring-emerald-500/30"
                   placeholder="127.0.0.1/32" />
            <p class="mt-2 text-[11px] text-slate-500">
                Note: changing Go executor env vars requires restarting the executor service.
            </p>
        </div>

        <div class="flex items-center justify-end">
            <button type="submit"
                    class="rounded-lg bg-emerald-500/15 px-4 py-2 text-sm font-medium text-emerald-200 hover:bg-emerald-500/25 transition-colors">
                Save
            </button>
        </div>
    </form>

    <div class="rounded-xl border border-slate-800 bg-slate-900/40 p-4 text-xs text-slate-500 space-y-2">
        <p class="font-medium text-slate-400">Executor environment snippet (copy to Go service)</p>
        <pre class="rounded-lg bg-slate-950 border border-slate-800 p-3 text-slate-400 overflow-x-auto">EXECUTOR_EXEC_ENABLED={{ $execEnabled ? 'true' : 'false' }}
EXECUTOR_ALLOWED_SOURCE_CIDRS={{ $allowedSourceCidrs !== '' ? $allowedSourceCidrs : '127.0.0.1/32' }}</pre>
        <p>Also ensure the Go process binds safely via <code class="text-slate-400">EXECUTOR_ADDR</code> (loopback/private interface).</p>
    </div>

</div>
@endsection

