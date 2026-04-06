@extends('layouts.app')
@section('title', 'Audit log')

@section('breadcrumb')
    <span class="text-sm text-slate-400">Audit log</span>
@endsection

@section('content')
<div class="w-full space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Audit log</h1>
            <p class="mt-1 text-sm text-slate-400">Records deploys, servers, projects, environments, env vars, SSH/file actions, auth, API tokens, billing checkout, teams, and more. Read-only browsing (e.g. listing files) is not logged.</p>
        </div>
        @if ($limits->can('audit_export'))
            <a href="{{ route('audit.export') }}"
               class="shrink-0 inline-flex items-center justify-center rounded-lg border border-slate-600 bg-slate-800/80 px-3 py-2 text-xs font-medium text-slate-200 hover:border-slate-500 hover:bg-slate-800 transition-colors">
                Download CSV (up to {{ number_format(\App\Http\Controllers\Dashboard\AuditLogWebController::EXPORT_ROW_CAP) }} rows)
            </a>
        @endif
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-slate-800 text-xs text-slate-500 uppercase tracking-wider">
                    <th class="px-4 py-3 text-left">Event</th>
                    <th class="px-4 py-3 text-left">Details</th>
                    <th class="px-4 py-3 text-left">IP</th>
                    <th class="px-4 py-3 text-left">When</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-800/60">
                @forelse ($logs as $log)
                    @php
                        $eventColor = match (true) {
                            str_ends_with($log->event, '.success') => 'text-emerald-400',
                            str_ends_with($log->event, '.failed')  => 'text-red-400',
                            str_ends_with($log->event, '.started') => 'text-sky-400',
                            str_contains($log->event, 'deploy.queued') || str_contains($log->event, 'deploy.blocked') => 'text-amber-400',
                            str_starts_with($log->event, 'auth.') => 'text-violet-400',
                            default => 'text-slate-400',
                        };
                    @endphp
                    <tr class="hover:bg-slate-800/20 transition-colors">
                        <td class="px-4 py-3">
                            <code class="text-xs font-mono {{ $eventColor }}">{{ $log->event }}</code>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-400">
                            @if ($log->meta)
                                @foreach ($log->meta as $k => $v)
                                    <span class="mr-2"><span class="text-slate-500">{{ $k }}:</span> {{ is_string($v) ? $v : json_encode($v) }}</span>
                                @endforeach
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-500 font-mono">{{ $log->ip ?? '—' }}</td>
                        <td class="px-4 py-3 text-xs text-slate-500">{{ $log->created_at?->diffForHumans() }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-12 text-center text-sm text-slate-500">No audit events yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        @if ($logs->hasPages())
            <div class="border-t border-slate-800 px-4 py-3">{{ $logs->links() }}</div>
        @endif
    </div>
</div>
@endsection
