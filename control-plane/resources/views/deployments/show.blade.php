@extends('layouts.app')

@section('title', 'Deployment #'.$deployment->id.' – '.$project->name)
@section('description', 'Deployment #'.$deployment->id.' for project '.$project->name.' managed by StackPilot.')

@section('breadcrumb')
    <a href="{{ route('projects.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Projects</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <a href="{{ route('projects.show', $project) }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">{{ $project->name }}</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">Deployment #{{ $deployment->id }}</span>
@endsection

@section('content')
<div class="w-full space-y-6"
     data-deployment-project="{{ $project->id }}"
     data-deployment-id="{{ $deployment->id }}">

    {{-- Header --}}
    <div class="flex flex-wrap items-center gap-3 justify-between">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">
                Deployment <span class="text-slate-400">#{{ $deployment->id }}</span>
                @if ($deployment->is_rollback)
                    <span class="ml-2 inline-flex items-center rounded-full border border-amber-500/40 bg-amber-500/10 px-2 py-0.5 text-[11px] font-medium text-amber-300">↩ rollback</span>
                @endif
            </h1>
            <p class="mt-0.5 text-sm text-slate-400">
                Project
                <a href="{{ route('projects.show', $project) }}" class="text-slate-200 hover:text-emerald-300 transition-colors">{{ $project->name }}</a>
            </p>
        </div>

        <div class="flex items-center gap-2">
            @php
                $statusClass = match($deployment->status) {
                    \App\Models\Deployment::STATUS_SUCCESS => 'border-emerald-500/40 bg-emerald-500/10 text-emerald-300',
                    \App\Models\Deployment::STATUS_FAILED  => 'border-red-500/40 bg-red-500/10 text-red-300',
                    \App\Models\Deployment::STATUS_RUNNING => 'border-sky-500/40 bg-sky-500/10 text-sky-300',
                    default => 'border-slate-600/40 bg-slate-700/20 text-slate-300',
                };
            @endphp
            <span id="status-badge" class="inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-medium {{ $statusClass }}">
                @if ($deployment->status === \App\Models\Deployment::STATUS_RUNNING)
                    <span class="h-1.5 w-1.5 rounded-full bg-sky-400 animate-pulse"></span>
                @endif
                <span>{{ ucfirst($deployment->status) }}</span>
            </span>

            {{-- Rollback button (only for git deploys that have a SHA) --}}
            @if ($deployment->status === \App\Models\Deployment::STATUS_SUCCESS && $deployment->deployed_sha && $project->deployment_type === 'git')
                <button type="button"
                        onclick="triggerRollback({{ $deployment->id }})"
                        id="rollback-btn"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-amber-600/60 bg-amber-500/10 px-3 py-1.5 text-xs font-medium text-amber-300 hover:bg-amber-500/20 transition-colors">
                    ↩ Rollback to this
                </button>
            @endif
        </div>
    </div>

    <div class="grid lg:grid-cols-3 gap-6">

        {{-- Left sidebar: meta --}}
        <div class="space-y-4">

            {{-- Timestamps --}}
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-4">Timeline</h2>
                <dl class="space-y-3 text-xs">
                    <div>
                        <dt class="text-slate-500 mb-0.5">Created</dt>
                        <dd class="text-slate-200">{{ $deployment->created_at->format('Y-m-d H:i:s') }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500 mb-0.5">Started</dt>
                        <dd class="text-slate-200">{{ $deployment->started_at?->format('Y-m-d H:i:s') ?? '–' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500 mb-0.5">Completed</dt>
                        <dd class="text-slate-200">{{ $deployment->completed_at?->format('Y-m-d H:i:s') ?? '–' }}</dd>
                    </div>
                    @if ($deployment->started_at && $deployment->completed_at)
                        <div>
                            <dt class="text-slate-500 mb-0.5">Duration</dt>
                            <dd class="text-slate-200">{{ $deployment->duration() }}</dd>
                        </div>
                    @endif
                    @if ($deployment->deployed_sha)
                        <div>
                            <dt class="text-slate-500 mb-0.5">Git SHA</dt>
                            <dd class="text-slate-200 font-mono">{{ substr($deployment->deployed_sha, 0, 7) }}
                                <span class="text-slate-500 text-[10px]">({{ $deployment->deployed_sha }})</span>
                            </dd>
                        </div>
                    @endif
                    @if ($deployment->rolledBackTo)
                        <div>
                            <dt class="text-slate-500 mb-0.5">Rolled back to</dt>
                            <dd>
                                <a href="{{ route('deployments.show', [$project->id, $deployment->rolledBackTo->id]) }}"
                                   class="text-amber-400 hover:text-amber-300 transition-colors">
                                    #{{ $deployment->rolledBackTo->id }}
                                    @if ($deployment->rolledBackTo->deployed_sha)
                                        ({{ substr($deployment->rolledBackTo->deployed_sha, 0, 7) }})
                                    @endif
                                </a>
                            </dd>
                        </div>
                    @endif
                </dl>
            </div>

            {{-- Error box --}}
            @if ($deployment->error_message)
                <div class="rounded-xl border border-red-500/30 bg-red-500/5 p-5">
                    <h2 class="text-xs font-semibold text-red-400 uppercase tracking-wider mb-3">Error</h2>
                    <p class="text-xs text-red-200 whitespace-pre-line leading-relaxed">{{ $deployment->error_message }}</p>
                </div>
            @endif

        </div>

        {{-- Right: logs --}}
        <div class="lg:col-span-2 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-semibold text-slate-200">Logs</h2>
                <button type="button"
                        data-copy-logs
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-2.5 py-1.5 text-[11px] text-slate-400 hover:bg-slate-800 hover:text-slate-100 transition-colors">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0013.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 01-.75.75H9a.75.75 0 01-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 01-2.25 2.25H6.75A2.25 2.25 0 014.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 011.927-.184" />
                    </svg>
                    Copy logs
                </button>
            </div>
            <pre id="deployment-log"
                 class="rounded-xl border border-slate-800 bg-slate-950 p-5 text-[11px] font-mono text-slate-200 leading-relaxed overflow-auto"
                 style="min-height: 16rem; max-height: calc(100vh - 18rem);">{{ $deployment->log ?? 'No logs yet.' }}</pre>
        </div>

    </div>
</div>

<script>
async function triggerRollback(deploymentId) {
    const btn = document.getElementById('rollback-btn');
    if (!confirm('Roll back to deployment #' + deploymentId + '? This will start a new deployment checked out at that SHA.')) return;

    btn.disabled = true;
    btn.textContent = 'Queuing rollback…';

    const res = await fetch('{{ route('deployments.rollback', [$project->id, $deployment->id]) }}', {
        method: 'POST',
        headers: {'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json'},
    });

    const data = await res.json();
    btn.disabled = false;
    btn.textContent = '↩ Rollback to this';

    if (res.ok) {
        window.showStackPilotToast('Rollback queued as deployment #' + data.id + '.', { variant: 'success' });
        setTimeout(() => { window.location.href = data.view_url; }, 800);
    } else {
        window.showStackPilotToast(data.error || 'Rollback failed.', { variant: 'error' });
    }
}

// Real-time log streaming via SSE
@if (in_array($deployment->status, [\App\Models\Deployment::STATUS_RUNNING, \App\Models\Deployment::STATUS_QUEUED]))
(function() {
    const el         = document.getElementById('deployment-log');
    const streamUrl  = '{{ route('deployments.stream', [$project->id, $deployment->id]) }}';
    const statusBadge = document.getElementById('status-badge');

    const es = new EventSource(streamUrl);
    let reloadScheduled = false;

    es.onmessage = function(e) {
        try {
            const data = JSON.parse(e.data);

            // Update log box
            if (data.log) {
                el.textContent = data.log;
                el.scrollTop   = el.scrollHeight;
            }

            // Update status badge colour live
            if (statusBadge && data.status) {
                const colours = {
                    running: 'border-sky-500/40 bg-sky-500/10 text-sky-300',
                    queued:  'border-slate-600   bg-slate-800   text-slate-300',
                    success: 'border-emerald-500/40 bg-emerald-500/10 text-emerald-300',
                    failed:  'border-red-500/40   bg-red-500/10   text-red-300',
                };
                statusBadge.className = 'inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-medium ' + (colours[data.status] ?? '');
                statusBadge.querySelector('span')?.replaceChildren(document.createTextNode(data.status.charAt(0).toUpperCase() + data.status.slice(1)));
            }

            // Terminal states — reload to refresh full page (duration, SHA, rollback button)
            if (data.status === 'success' || data.status === 'failed') {
                es.close();
                if (!reloadScheduled) {
                    reloadScheduled = true;
                    setTimeout(() => location.reload(), 1200);
                }
            }
        } catch {}
    };

    es.onerror = function() {
        // SSE dropped — fall back to one final JSON poll then reload
        es.close();
        fetch('{{ route('deployments.status', [$project->id, $deployment->id]) }}', { headers: { Accept: 'application/json' } })
            .then(r => r.json())
            .then(data => {
                if (data.log) { el.textContent = data.log; el.scrollTop = el.scrollHeight; }
                if (data.status !== 'running' && data.status !== 'queued') {
                    setTimeout(() => location.reload(), 1200);
                }
            })
            .catch(() => {});
    };
})();
@endif

</script>
@endsection
