@extends('layouts.app')

@section('title', 'Compliance · '.$project->name)

@section('breadcrumb')
    <a href="{{ route('projects.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Projects</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <a href="{{ route('projects.show', $project) }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">{{ $project->name }}</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">Compliance</span>
@endsection

@section('content')
<div class="max-w-6xl mx-auto space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Compliance</h1>
            <p class="mt-1 text-sm text-slate-400">License discovery and policy flags from your deployed app dependencies.</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('projects.show', $project) }}"
               class="rounded-lg border border-slate-700 px-4 py-2 text-sm font-medium text-slate-200 hover:bg-slate-800 transition-colors">
                Back to project
            </a>
            <form method="POST" action="{{ route('projects.compliance.run', $project) }}">
                @csrf
                <button type="submit"
                        class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                    Run scan
                </button>
            </form>
        </div>
    </div>

    @if (session('plan_error'))
        <div class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-200/95">
            {{ session('plan_error') }}
        </div>
    @endif
    @if (session('status'))
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-5">
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-3">Latest scan</h2>

                @if (! $latest)
                    <p class="text-sm text-slate-400">No scans yet. Click “Run scan” to generate your first compliance report.</p>
                @else
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="text-sm text-slate-300">
                            <span class="text-slate-500">Status:</span>
                            @php
                                $st = $latest->status;
                                $badge = match($st) {
                                    'succeeded' => 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300',
                                    'failed' => 'border-red-500/30 bg-red-500/10 text-red-300',
                                    'running' => 'border-sky-500/30 bg-sky-500/10 text-sky-300',
                                    default => 'border-slate-700 bg-slate-800/50 text-slate-300',
                                };
                            @endphp
                            <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium {{ $badge }}">{{ $st }}</span>
                            <span class="text-slate-600 mx-2">·</span>
                            <span class="text-slate-500">Packages:</span> <span class="font-medium text-slate-200">{{ number_format($latest->packages_total) }}</span>
                            <span class="text-slate-600 mx-2">·</span>
                            <span class="text-slate-500">Flagged:</span> <span class="font-medium text-slate-200">{{ number_format($latest->packages_flagged) }}</span>
                            <span class="text-slate-600 mx-2">·</span>
                            <span class="text-slate-500">Unknown:</span> <span class="font-medium text-slate-200">{{ number_format($latest->packages_unknown_license) }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('projects.compliance.show', [$project, $latest]) }}"
                               class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-800 transition-colors">
                                View
                            </a>
                            <a href="{{ route('projects.compliance.export', [$project, $latest]) }}"
                               class="rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-800 transition-colors">
                                Download JSON
                            </a>
                        </div>
                    </div>

                    @if ($latest->message)
                        <p class="mt-3 text-xs text-slate-500">{{ $latest->message }}</p>
                    @endif

                    <div class="mt-4 overflow-hidden rounded-xl border border-slate-800">
                        <div class="max-h-[520px] overflow-auto bg-slate-950/40">
                            <table class="w-full text-left text-xs">
                                <thead class="sticky top-0 bg-slate-950/90 border-b border-slate-800">
                                    <tr class="text-slate-400">
                                        <th class="px-3 py-2 w-24">Ecosystem</th>
                                        <th class="px-3 py-2">Package</th>
                                        <th class="px-3 py-2 w-32">Version</th>
                                        <th class="px-3 py-2 w-48">License</th>
                                        <th class="px-3 py-2 w-40">Safety</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-800">
                                    @foreach (($latest->items ?? []) as $it)
                                        <tr class="{{ $it->is_flagged ? 'bg-amber-500/5' : '' }}">
                                            <td class="px-3 py-2 text-slate-400 font-mono">{{ $it->ecosystem }}</td>
                                            <td class="px-3 py-2 text-slate-200 font-medium">
                                                {{ $it->name }}
                                                @if ($it->path)
                                                    <div class="text-[11px] text-slate-600 font-normal">{{ $it->path }}</div>
                                                @endif
                                            </td>
                                            <td class="px-3 py-2 text-slate-300 font-mono">{{ $it->version ?: '—' }}</td>
                                            <td class="px-3 py-2 text-slate-300 font-mono">{{ $it->license ?: 'UNKNOWN' }}</td>
                                            <td class="px-3 py-2">
                                                @if ($it->is_flagged)
                                                    <span class="inline-flex items-center rounded-full border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 text-[11px] font-medium text-amber-200">
                                                        Needs review
                                                    </span>
                                                    @if ($it->flag_reason)
                                                        <div class="mt-1 text-[11px] text-amber-200/80">{{ $it->flag_reason }}</div>
                                                    @endif
                                                @else
                                                    <span class="inline-flex items-center rounded-full border border-slate-700 bg-slate-800/40 px-2 py-0.5 text-[11px] font-medium text-slate-300">
                                                        OK
                                                    </span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <p class="mt-3 text-[11px] text-slate-500">
                        This is a best-effort scan based on lockfiles / installed dependencies. “Safety” here means license/policy risk (not vulnerabilities yet).
                    </p>
                @endif
            </div>
        </div>

        <div class="space-y-5">
            <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-3">Scan history</h2>
                <div class="space-y-2">
                    @forelse ($scans as $s)
                        <div class="rounded-lg border border-slate-800 bg-slate-950/40 px-3 py-2">
                            <div class="flex items-center justify-between gap-2">
                                <div class="text-xs text-slate-300">
                                    <span class="font-mono text-slate-500">#{{ $s->id }}</span>
                                    <span class="text-slate-600 mx-1">·</span>
                                    <span class="text-slate-400">{{ $s->created_at?->diffForHumans() }}</span>
                                </div>
                                <span class="text-[11px] font-medium text-slate-300">{{ $s->status }}</span>
                            </div>
                            <div class="mt-1 text-[11px] text-slate-500">
                                {{ number_format($s->packages_total) }} pkgs · {{ number_format($s->packages_flagged) }} flagged
                            </div>
                            <div class="mt-2 flex items-center gap-2">
                                <a href="{{ route('projects.compliance.show', [$project, $s]) }}"
                                   class="text-[11px] text-slate-300 hover:text-slate-100 transition-colors">
                                    View →
                                </a>
                                <a href="{{ route('projects.compliance.export', [$project, $s]) }}"
                                   class="text-[11px] text-emerald-300 hover:text-emerald-200 transition-colors">
                                    Download JSON →
                                </a>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-400">No history yet.</p>
                    @endforelse
                </div>

                <div class="mt-4">
                    {{ $scans->links() }}
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

