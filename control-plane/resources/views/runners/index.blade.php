@extends('layouts.app')
@section('title', 'GitHub Runners')

@section('breadcrumb')
    <span class="text-sm text-slate-400">GitHub Runners</span>
@endsection

@section('content')
<div class="w-full space-y-6">

    <div class="flex items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">GitHub Runners</h1>
            <p class="mt-1 text-sm text-slate-400">Install self-hosted Actions runners on your VPS — use them as primary CI or a backup when GitHub-hosted minutes run out.</p>
        </div>
        <a href="{{ route('runners.create') }}" class="btn-primary">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
            New runner
        </a>
    </div>

    @if (session('status'))
        <div class="flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    @if ($runners->isEmpty())
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 py-20 text-center">
            <p class="text-slate-400 font-medium">No runners yet</p>
            <p class="text-xs text-slate-600 mt-1 max-w-md mx-auto">Pick a registered server, paste a GitHub PAT, and sshship installs the Actions runner as a systemd service and registers it with your repo or org.</p>
            <a href="{{ route('runners.create') }}" class="mt-5 btn-primary">Install your first runner</a>
        </div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($runners as $runner)
            <a href="{{ route('runners.show', $runner) }}"
               class="group relative flex flex-col gap-3 rounded-xl border border-slate-800 bg-slate-900/60 p-5 hover:border-slate-700 hover:bg-slate-900 transition-all">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-100 truncate">{{ $runner->name }}</p>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $runner->server?->name ?? '—' }} · {{ $runner->scope }}</p>
                    </div>
                    <span class="shrink-0 inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $runner->statusBadgeClass() }}">
                        {{ $runner->statusLabel() }}
                    </span>
                </div>
                <code class="text-[11px] font-mono text-slate-500 break-all">{{ $runner->github_url }}</code>
                <div class="flex flex-wrap gap-1.5 mt-auto">
                    @foreach ($runner->labelList() as $label)
                        <span class="rounded bg-slate-950 px-1.5 py-0.5 text-[10px] text-slate-400 border border-slate-800">{{ $label }}</span>
                    @endforeach
                </div>
            </a>
            @endforeach
        </div>
    @endif

</div>
@endsection
