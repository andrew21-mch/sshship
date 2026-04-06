@extends('layouts.app')
@section('title', $title ?? 'Logs')

@section('content')
    @php
        $selectedLabel = $source;
        if (is_string($source) && isset($sources[$source]) && is_array($sources[$source])) {
            $selectedLabel = $sources[$source]['label'] ?? $source;
        }
        $counts = $counts ?? ['error' => 0, 'warn' => 0, 'info' => 0, 'debug' => 0, 'other' => 0];
        $entries = $entries ?? [];
    @endphp
    <div class="max-w-6xl mx-auto">
        <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-6">
            <div>
                <h1 class="text-2xl font-semibold text-slate-50">Logs</h1>
                <p class="text-sm text-slate-400 mt-1">Application + server logs (when permitted).</p>
            </div>

            <form method="GET" action="{{ route('admin.logs') }}" class="flex flex-col sm:flex-row gap-2 sm:items-end">
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">Source</label>
                    <select name="source" class="w-full sm:w-80 rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-sm text-slate-200">
                        @foreach($sources as $k => $s)
                            <option value="{{ $k }}" @selected($k === $source)>{{ $s['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">Lines</label>
                    <input name="lines" type="number" min="50" max="2000" value="{{ $lines }}"
                           class="w-full sm:w-28 rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-sm text-slate-200">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">Search</label>
                    <input id="log-search" type="text" placeholder="Filter…"
                           class="w-full sm:w-56 rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-sm text-slate-200">
                </div>
                <button class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                    View
                </button>
            </form>
        </div>

        @if($error)
            <div class="mb-4 rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-200 whitespace-pre-wrap">{{ $error }}</div>
        @endif

        <div class="rounded-xl border border-slate-800 bg-slate-950/60 overflow-hidden">
            <div class="flex items-center justify-between px-4 py-3 border-b border-slate-800/60">
                <div class="text-sm text-slate-300">
                    <span class="font-semibold">Showing:</span> {{ $selectedLabel }}
                </div>
                <a href="{{ route('admin.logs', ['source' => $source, 'lines' => $lines]) }}"
                   class="text-xs text-slate-400 hover:text-slate-200">Refresh</a>
            </div>

            <div class="px-4 py-3 border-b border-slate-800/60 text-xs text-slate-400 flex flex-wrap gap-2 items-center">
                <span class="font-semibold text-slate-300">Summary:</span>
                <span class="rounded-full bg-red-500/10 border border-red-500/20 px-2 py-0.5 text-red-200">Errors: {{ $counts['error'] ?? 0 }}</span>
                <span class="rounded-full bg-amber-500/10 border border-amber-500/20 px-2 py-0.5 text-amber-200">Warn: {{ $counts['warn'] ?? 0 }}</span>
                <span class="rounded-full bg-sky-500/10 border border-sky-500/20 px-2 py-0.5 text-sky-200">Info: {{ $counts['info'] ?? 0 }}</span>
                <span class="rounded-full bg-slate-500/10 border border-slate-500/20 px-2 py-0.5 text-slate-200">Other: {{ $counts['other'] ?? 0 }}</span>
                <button type="button" id="logs-expand-all" class="ml-auto text-slate-300 hover:text-slate-50">Expand all</button>
                <span class="text-slate-600">·</span>
                <button type="button" id="logs-collapse-all" class="text-slate-300 hover:text-slate-50">Collapse all</button>
            </div>

            <div class="divide-y divide-slate-800/60">
                @forelse($entries as $idx => $e)
                    @php
                        $lvl = strtolower((string) ($e['level'] ?? ''));
                        $badge = match (true) {
                            in_array($lvl, ['error','critical','alert','emergency'], true) => ['cls' => 'bg-red-500/10 border-red-500/30 text-red-200', 'txt' => strtoupper($lvl ?: 'ERROR')],
                            in_array($lvl, ['warning','warn'], true) => ['cls' => 'bg-amber-500/10 border-amber-500/30 text-amber-200', 'txt' => 'WARN'],
                            in_array($lvl, ['info','notice'], true) => ['cls' => 'bg-sky-500/10 border-sky-500/30 text-sky-200', 'txt' => 'INFO'],
                            in_array($lvl, ['debug'], true) => ['cls' => 'bg-slate-500/10 border-slate-500/30 text-slate-200', 'txt' => 'DEBUG'],
                            default => ['cls' => 'bg-slate-800/50 border-slate-700 text-slate-200', 'txt' => 'LOG'],
                        };
                        $ts = (string) ($e['ts'] ?? '');
                        $label = (string) ($e['label'] ?? '');
                        $msg = (string) ($e['message'] ?? '');
                        $raw = (string) ($e['raw'] ?? '');
                    @endphp

                    <details class="log-entry group px-4 py-3" data-raw="{{ strtolower($raw) }}">
                        <summary class="cursor-pointer list-none select-none flex items-start gap-3">
                            <span class="mt-0.5 inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold {{ $badge['cls'] }}">
                                {{ $badge['txt'] }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    @if($ts !== '')
                                        <span class="text-[11px] text-slate-500 font-mono">{{ $ts }}</span>
                                    @endif
                                    @if($label !== '')
                                        <span class="text-[11px] text-slate-400">{{ $label }}</span>
                                    @endif
                                </div>
                                <div class="mt-1 text-sm text-slate-200 break-words">
                                    {{ $msg !== '' ? $msg : $raw }}
                                </div>
                            </div>
                            <span class="text-slate-500 group-open:text-slate-300 text-xs mt-1">▾</span>
                        </summary>
                        <pre class="mt-3 rounded-lg border border-slate-800 bg-slate-950/60 p-3 text-xs text-slate-200 overflow-auto whitespace-pre-wrap leading-relaxed">{{ $raw }}</pre>
                    </details>
                @empty
                    <div class="px-4 py-6 text-sm text-slate-400">No log entries.</div>
                @endforelse
            </div>
        </div>
    </div>

    <script>
        (function () {
            const search = document.getElementById('log-search');
            const entries = Array.from(document.querySelectorAll('.log-entry'));
            const expandAll = document.getElementById('logs-expand-all');
            const collapseAll = document.getElementById('logs-collapse-all');

            function applyFilter() {
                const q = (search?.value || '').trim().toLowerCase();
                for (const el of entries) {
                    const raw = el.getAttribute('data-raw') || '';
                    const hit = q === '' || raw.includes(q);
                    el.classList.toggle('hidden', !hit);
                }
            }

            search?.addEventListener('input', applyFilter);
            expandAll?.addEventListener('click', () => entries.forEach(e => e.open = true));
            collapseAll?.addEventListener('click', () => entries.forEach(e => e.open = false));
        })();
    </script>
@endsection

