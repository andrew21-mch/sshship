@extends('layouts.app')

@section('title', 'Migration #'.$migration->id)
@section('description', 'Migration logs and status.')

@section('content')
<div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 py-10">
    <div class="mb-6 flex items-start justify-between gap-4">
        <div>
            <a href="{{ route('projects.show', $project) }}" class="text-sm text-slate-400 hover:text-slate-200">← Back to project</a>
            <h1 class="mt-2 text-2xl font-bold text-slate-50">Migration #{{ $migration->id }}</h1>
            <p class="mt-2 text-sm text-slate-400">
                Source: <span class="text-slate-200">{{ $migration->sourceServer?->name ?? '—' }}</span>
                → Target: <span class="text-slate-200">{{ $migration->targetServer?->name ?? '—' }}</span>
            </p>
            <p class="mt-2 text-sm">
                <a href="{{ route('migrations.index', $project) }}" class="text-indigo-400 hover:text-indigo-300">View all migrations</a>
            </p>
        </div>

        <div class="text-right">
            @php
                $badge = match($migration->status) {
                    'success' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
                    'failed'  => 'bg-red-500/15 text-red-300 border-red-500/30',
                    'running' => 'bg-sky-500/15 text-sky-300 border-sky-500/30',
                    default   => 'bg-slate-800 text-slate-300 border-slate-700',
                };
            @endphp
            <div class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs {{ $badge }}">
                <span class="h-1.5 w-1.5 rounded-full bg-current opacity-80"></span>
                {{ ucfirst($migration->status) }}
            </div>
            <div class="mt-2 text-xs text-slate-500">
                @if ($migration->started_at) Started {{ $migration->started_at->diffForHumans() }} @endif
                @if ($migration->completed_at) · Finished {{ $migration->completed_at->diffForHumans() }} @endif
            </div>
        </div>
    </div>

    @if ($migration->error_message)
        <div class="mb-6 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-200">
            {{ $migration->error_message }}
        </div>
    @endif

    <div class="rounded-2xl border border-slate-800 bg-slate-950/40 overflow-hidden">
        <div class="flex items-center justify-between border-b border-slate-800 px-4 py-3">
            <div class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Logs</div>
            <div class="text-xs text-slate-500">
                This run does not delete anything from the source server.
            </div>
        </div>
        <pre id="migration-log" class="p-4 text-xs font-mono text-slate-200 leading-relaxed whitespace-pre-wrap overflow-x-auto">{{ $migration->log ?? '' }}</pre>
    </div>

    <div class="mt-6 rounded-2xl border border-slate-800 bg-slate-950/40 overflow-hidden">
        <div class="flex items-center justify-between border-b border-slate-800 px-4 py-3">
            <div class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Environment (.env)</div>
            <div class="text-xs text-slate-500">
                Copy/paste into the target app’s <span class="font-mono">.env</span>
            </div>
        </div>
        <div class="p-4 space-y-3">
            <div class="flex items-center justify-end gap-2">
                <button type="button" id="copy-env-btn"
                        class="rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs text-slate-200 hover:border-slate-600">
                    Copy .env
                </button>
            </div>
            <textarea id="env-text" rows="10" readonly
                      class="w-full rounded-xl border border-slate-800 bg-slate-950 px-3 py-2.5 text-xs font-mono text-slate-200 leading-relaxed resize-none">{{ $dotEnv ?? '' }}</textarea>

            @if (!empty($dotEnvDbBlock))
                <div class="text-xs text-slate-500">DB settings used for this migration:</div>
                <textarea rows="7" readonly
                          class="w-full rounded-xl border border-slate-800 bg-slate-950 px-3 py-2.5 text-xs font-mono text-slate-200 leading-relaxed resize-none">{{ $dotEnvDbBlock }}</textarea>
            @endif
        </div>
    </div>
</div>

<script>
    (function () {
        const btn = document.getElementById('copy-env-btn');
        const ta = document.getElementById('env-text');
        if (!btn || !ta) return;

        btn.addEventListener('click', async () => {
            const text = ta.value || '';
            try {
                await navigator.clipboard.writeText(text);
                btn.textContent = 'Copied';
                setTimeout(() => btn.textContent = 'Copy .env', 1200);
            } catch (e) {
                ta.focus();
                ta.select();
                document.execCommand('copy');
                btn.textContent = 'Copied';
                setTimeout(() => btn.textContent = 'Copy .env', 1200);
            }
        });
    })();
</script>
@endsection

