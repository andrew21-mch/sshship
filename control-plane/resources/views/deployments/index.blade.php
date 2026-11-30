@extends('layouts.app')
@section('title', 'All deployments')

@section('breadcrumb')
    <span class="text-sm text-slate-400">Deployments</span>
@endsection

@section('content')
<div class="w-full space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-50">All deployments</h1>
        <p class="mt-1 text-sm text-slate-400">Every deployment across all your projects.</p>
    </div>

    @if ($deployments->isEmpty())
        @include('partials.empty-state', [
            'title' => 'No deployments yet',
            'description' => 'Once you connect a project and ship a build, every run will show up here.',
            'icon' => 'M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12',
            'ctaHref' => route('projects.create'),
            'ctaLabel' => 'Create a project',
            'secondaryHref' => route('projects.index'),
            'secondaryLabel' => 'View projects →',
        ])
    @else
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-slate-800 text-xs text-slate-500 uppercase tracking-wider">
                    <th class="px-4 py-3 text-left">#</th>
                    <th class="px-4 py-3 text-left">Project</th>
                    <th class="px-4 py-3 text-left">Status</th>
                    <th class="hidden px-4 py-3 text-left sm:table-cell">Commit</th>
                    <th class="hidden px-4 py-3 text-left md:table-cell">Duration</th>
                    <th class="px-4 py-3 text-left">Started</th>
                    <th class="hidden px-4 py-3 text-left sm:table-cell"><span class="sr-only">Open</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-800/60">
                @foreach ($deployments as $d)
                    @php
                        $sc = match($d->status) {
                            \App\Models\Deployment::STATUS_SUCCESS => 'text-emerald-400 bg-emerald-500/10 border-emerald-500/30',
                            \App\Models\Deployment::STATUS_FAILED  => 'text-red-400 bg-red-500/10 border-red-500/30',
                            \App\Models\Deployment::STATUS_RUNNING => 'text-sky-400 bg-sky-500/10 border-sky-500/30',
                            default => 'text-slate-400 bg-slate-800 border-slate-700',
                        };
                        $statusLabel = match($d->status) {
                            \App\Models\Deployment::STATUS_SUCCESS => 'Succeeded',
                            \App\Models\Deployment::STATUS_FAILED  => 'Failed',
                            \App\Models\Deployment::STATUS_RUNNING => 'Running',
                            default => ucfirst((string) $d->status),
                        };
                    @endphp
                    <tr class="hover:bg-slate-800/30 transition-colors">
                        <td class="px-4 py-3 text-slate-400 font-mono text-xs"><a href="{{ route('deployments.show', [$d->project_id, $d->id]) }}" class="hover:text-slate-200">#{{ $d->id }}{{ $d->is_rollback ? ' ↩' : '' }}</a></td>
                        <td class="px-4 py-3">
                            <a href="{{ route('projects.show', $d->project_id) }}" class="text-slate-200 hover:text-sky-300 transition-colors font-medium">
                                {{ $d->project?->name ?? '—' }}
                            </a>
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium {{ $sc }}">
                                {{ $statusLabel }}
                            </span>
                        </td>
                        <td class="hidden px-4 py-3 font-mono text-xs text-slate-400 sm:table-cell">
                            {{ $d->deployed_sha ? substr($d->deployed_sha, 0, 7) : '—' }}
                        </td>
                        <td class="hidden px-4 py-3 text-xs text-slate-400 md:table-cell">{{ $d->duration() ?? '—' }}</td>
                        <td class="px-4 py-3 text-xs text-slate-500 whitespace-nowrap">{{ $d->created_at->diffForHumans(short: true) }}</td>
                        <td class="hidden px-4 py-3 text-right sm:table-cell">
                            <a href="{{ route('deployments.show', [$d->project_id, $d->id]) }}"
                               class="text-xs text-slate-400 hover:text-slate-200 transition-colors">View →</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($deployments->hasPages())
            <div class="border-t border-slate-800 px-4 py-3">
                {{ $deployments->links() }}
            </div>
        @endif
    </div>
    @endif
</div>
@endsection
