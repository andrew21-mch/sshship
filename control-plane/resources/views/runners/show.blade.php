@extends('layouts.app')
@section('title', $runner->name . ' — Runner')

@section('breadcrumb')
    <a href="{{ route('runners.index') }}" class="text-sm text-slate-500 hover:text-slate-300">GitHub Runners</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
    <span class="text-sm text-slate-400">{{ $runner->name }}</span>
@endsection

@section('content')
@php
    $labelsJson = json_encode($runner->labelList() ?: ['self-hosted', 'linux', 'sshship']);
@endphp
<div class="w-full space-y-6">

    <div class="flex items-start justify-between gap-4">
        <div class="min-w-0">
            <div class="flex items-center gap-3">
                <h1 class="text-xl font-semibold text-slate-50 truncate">{{ $runner->name }}</h1>
                <span class="shrink-0 inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $runner->statusBadgeClass() }}">
                    {{ $runner->statusLabel() }}
                </span>
            </div>
            <p class="mt-1 text-sm text-slate-400">
                Server: <span class="text-slate-300">{{ $runner->server?->name }}</span>
                &nbsp;·&nbsp; <code class="text-slate-300">{{ $runner->runner_name }}</code>
                &nbsp;·&nbsp; <a href="{{ $runner->github_url }}" target="_blank" rel="noopener" class="text-sky-400 hover:text-sky-300">{{ $runner->github_url }}</a>
            </p>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            @if (in_array($runner->status, ['pending', 'error', 'active'], true))
                <form method="POST" action="{{ route('runners.reprovision', $runner) }}">
                    @csrf
                    <button type="submit"
                            class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-700 transition-colors">
                        ↻ Re-provision
                    </button>
                </form>
            @endif
            <form method="POST" action="{{ route('runners.destroy', $runner) }}"
                  onsubmit="return confirm('Remove this runner from GitHub and uninstall the systemd service on the server?')">
                @csrf @method('DELETE')
                <button type="submit"
                        class="rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs text-red-400 hover:border-red-500/40 hover:bg-slate-700 transition-colors">
                    Remove
                </button>
            </form>
        </div>
    </div>

    @if (session('status'))
        <div class="flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            {{ session('status') }}
        </div>
    @endif
    @if (session('error'))
        <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
            {{ session('error') }}
        </div>
    @endif

    @if ($runner->status === 'provisioning')
        <div class="flex items-center gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300">
            <svg class="h-4 w-4 shrink-0 animate-spin" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
            </svg>
            Provisioning — downloading and registering the runner. Refresh in a moment.
        </div>
    @endif

    @if ($runner->status === 'error' && $runner->provision_output)
        <div class="rounded-xl border border-red-500/30 bg-red-500/5 p-4 space-y-2">
            <p class="text-sm font-semibold text-red-400">Provisioning failed</p>
            <pre class="text-xs font-mono text-red-300/70 bg-slate-950/60 rounded p-3 overflow-x-auto max-h-48 whitespace-pre-wrap">{{ $runner->provision_output }}</pre>
            <p class="text-xs text-slate-400">Fix the issue, then click <strong>Re-provision</strong>.</p>
        </div>
    @endif

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-3">
        <h2 class="text-sm font-semibold text-slate-200">Details</h2>
        <dl class="grid sm:grid-cols-2 gap-3 text-sm">
            <div>
                <dt class="text-xs text-slate-500 uppercase tracking-wider">Scope</dt>
                <dd class="text-slate-200 mt-0.5">{{ $runner->scope }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500 uppercase tracking-wider">Install path</dt>
                <dd class="font-mono text-slate-200 mt-0.5 text-xs">{{ $runner->install_path }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-slate-500 uppercase tracking-wider">Labels</dt>
                <dd class="mt-1 flex flex-wrap gap-1.5">
                    @foreach ($runner->labelList() as $label)
                        <span class="rounded bg-slate-950 px-1.5 py-0.5 text-[11px] text-slate-300 border border-slate-800">{{ $label }}</span>
                    @endforeach
                </dd>
            </div>
            @if ($runner->provisioned_at)
            <div>
                <dt class="text-xs text-slate-500 uppercase tracking-wider">Provisioned</dt>
                <dd class="text-slate-200 mt-0.5">{{ $runner->provisioned_at->diffForHumans() }}</dd>
            </div>
            @endif
            @if ($runner->github_runner_id)
            <div>
                <dt class="text-xs text-slate-500 uppercase tracking-wider">GitHub runner ID</dt>
                <dd class="font-mono text-slate-200 mt-0.5 text-xs">{{ $runner->github_runner_id }}</dd>
            </div>
            @endif
        </dl>
    </div>

    @if ($runner->isActive() || $runner->status === 'error')
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="border-b border-slate-800 px-5 py-3">
            <h2 class="text-sm font-semibold text-slate-200">Workflow snippets</h2>
            <p class="text-xs text-slate-500 mt-0.5">sshship installs capacity; you choose when jobs use it via <code class="text-slate-400">runs-on</code>.</p>
        </div>
        <div class="p-5 space-y-5">
            <div>
                <p class="text-xs font-medium text-slate-400 mb-2">Primary — always use this runner</p>
                <pre class="text-xs font-mono text-slate-300 bg-slate-950/60 rounded-lg p-4 overflow-x-auto"><code>jobs:
  build:
    runs-on: {{ $labelsJson }}
    steps:
      - uses: actions/checkout@v4</code></pre>
            </div>
            <div>
                <p class="text-xs font-medium text-slate-400 mb-2">Backup when GitHub minutes are tight</p>
                <p class="text-[11px] text-slate-500 mb-2">Set repository variable <code class="text-slate-400">USE_SSHSHIP_RUNNER=true</code> when you want to stop burning hosted minutes.</p>
                <pre class="text-xs font-mono text-slate-300 bg-slate-950/60 rounded-lg p-4 overflow-x-auto"><code>jobs:
  build:
    runs-on: ${{ '{{' }} vars.USE_SSHSHIP_RUNNER == 'true' && fromJSON('{{ $labelsJson }}') || 'ubuntu-latest' {{ '}}' }}
    steps:
      - uses: actions/checkout@v4</code></pre>
            </div>
        </div>
    </div>
    @endif

    @if ($runner->provision_output && $runner->status !== 'error')
        <details class="rounded-xl border border-slate-800 bg-slate-900/60 p-4">
            <summary class="text-sm text-slate-300 cursor-pointer">Provision log</summary>
            <pre class="mt-3 text-xs font-mono text-slate-400 bg-slate-950/60 rounded p-3 overflow-x-auto max-h-64 whitespace-pre-wrap">{{ $runner->provision_output }}</pre>
        </details>
    @endif

</div>
@endsection
