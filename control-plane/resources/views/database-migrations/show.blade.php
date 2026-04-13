@extends('layouts.app')

@section('title', 'DB Migration #'.$migration->id)
@section('description', 'Database migration logs and status.')

@section('content')
<div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 py-10">
    <div class="mb-6 flex items-start justify-between gap-4">
        <div>
            <a href="{{ route('db-migrations.index') }}" class="text-sm text-slate-400 hover:text-slate-200">← Back</a>
            <h1 class="mt-2 text-2xl font-bold text-slate-50">Database migration #{{ $migration->id }}</h1>
            <p class="mt-2 text-sm text-slate-400">
                {{ $migration->db_engine }}
                @if($migration->db_name) · <span class="text-slate-200">{{ $migration->db_name }}</span> @endif
            </p>
            <p class="mt-2 text-sm text-slate-400">
                Source: <span class="text-slate-200">{{ $migration->sourceServer?->name ?? '—' }}</span>
                → Target: <span class="text-slate-200">{{ $migration->targetServer?->name ?? '—' }}</span>
            </p>
        </div>

        <div class="text-right">
            <div class="inline-flex items-center gap-2 rounded-full border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs text-slate-200">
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

    @if (!empty($dotEnvDbBlock))
        <div class="mb-6 rounded-2xl border border-slate-800 bg-slate-950/40 overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-800 px-4 py-3">
                <div class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Credentials (.env)</div>
                <button type="button" id="copy-db-env"
                        class="text-xs text-indigo-400 hover:text-indigo-300">
                    Copy
                </button>
            </div>
            <div class="p-4">
                <textarea id="db-env-text" rows="6" readonly
                          class="w-full rounded-xl border border-slate-800 bg-slate-950 px-3 py-2 text-xs font-mono text-slate-200 leading-relaxed whitespace-pre-wrap outline-none">{{ trim($dotEnvDbBlock) }}</textarea>
                <p class="mt-2 text-xs text-slate-500">
                    Shown only after the migration succeeds. Paste into your app’s `.env` on the target.
                </p>
            </div>
        </div>
    @endif

    <div class="rounded-2xl border border-slate-800 bg-slate-950/40 overflow-hidden">
        <div class="flex items-center justify-between border-b border-slate-800 px-4 py-3">
            <div class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Logs</div>
            <div class="text-xs text-slate-500">This run does not delete anything from the source server.</div>
        </div>
        <pre class="p-4 text-xs font-mono text-slate-200 leading-relaxed whitespace-pre-wrap overflow-x-auto">{{ $migration->log ?? '' }}</pre>
    </div>
</div>

@if (!empty($dotEnvDbBlock))
<script>
    (function () {
        const btn = document.getElementById('copy-db-env');
        const ta = document.getElementById('db-env-text');
        if (!btn || !ta) return;
        btn.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(ta.value);
                btn.textContent = 'Copied';
                setTimeout(() => (btn.textContent = 'Copy'), 1200);
            } catch (e) {
                ta.focus();
                ta.select();
            }
        });
    })();
</script>
@endif
@endsection

