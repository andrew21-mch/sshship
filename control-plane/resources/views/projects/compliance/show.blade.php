@extends('layouts.app')

@section('title', 'Compliance · '.$project->name.' · Scan #'.$scan->id)

@section('breadcrumb')
    <a href="{{ route('projects.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Projects</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <a href="{{ route('projects.show', $project) }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">{{ $project->name }}</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <a href="{{ route('projects.compliance.index', $project) }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Compliance</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-400">Scan #{{ $scan->id }}</span>
@endsection

@section('content')
@php
    $payload = [
        'scan' => $scan->only([
            'id','status','message','packages_total','packages_unknown_license','packages_flagged','started_at','finished_at','created_at',
        ]),
        'project' => [
            'id' => $project->id,
            'name' => $project->name,
            'deploy_path' => $project->deploy_path,
            'server_id' => $project->server_id,
        ],
        'items' => $scan->items->map(fn ($i) => $i->only([
            'ecosystem','name','version','license','license_source','homepage','repository','path','is_flagged','flag_reason',
        ]))->values(),
        'violations' => $scan->violations->map(fn ($v) => $v->only([
            'rule','severity','message','item_id',
        ]))->values(),
    ];
    $pretty = json_encode($payload, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
@endphp

<div class="max-w-6xl mx-auto space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Compliance scan #{{ $scan->id }}</h1>
            <p class="mt-1 text-sm text-slate-400">
                Status: <span class="font-mono text-slate-200">{{ $scan->status }}</span>
                <span class="text-slate-600 mx-2">·</span>
                {{ number_format((int) $scan->packages_total) }} pkgs
                <span class="text-slate-600 mx-2">·</span>
                {{ number_format((int) $scan->packages_flagged) }} flagged
                <span class="text-slate-600 mx-2">·</span>
                {{ number_format((int) $scan->packages_unknown_license) }} unknown
            </p>
            @if ($scan->message)
                <p class="mt-2 text-xs text-slate-500">{{ $scan->message }}</p>
            @endif
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('projects.compliance.index', $project) }}"
               class="rounded-lg border border-slate-700 px-4 py-2 text-sm font-medium text-slate-200 hover:bg-slate-800 transition-colors">
                Back
            </a>
            <a href="{{ route('projects.compliance.report.html', [$project, $scan]) }}"
               class="rounded-lg border border-slate-700 px-4 py-2 text-sm font-medium text-slate-200 hover:bg-slate-800 transition-colors">
                HTML summary
            </a>
            <a href="{{ route('projects.compliance.report.pdf', [$project, $scan]) }}"
               class="rounded-lg border border-slate-700 px-4 py-2 text-sm font-medium text-slate-200 hover:bg-slate-800 transition-colors">
                PDF summary
            </a>
            <a href="{{ route('projects.compliance.export', [$project, $scan]) }}"
               class="rounded-lg border border-slate-700 px-4 py-2 text-sm font-medium text-slate-200 hover:bg-slate-800 transition-colors">
                Download JSON
            </a>
        </div>
    </div>

    <div class="grid lg:grid-cols-2 gap-6">
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
            <div class="flex items-center justify-between gap-3 mb-3">
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Flagged items</h2>
                <span class="text-[11px] text-slate-500">{{ number_format((int) $scan->packages_flagged) }} flagged</span>
            </div>

            @php $flagged = $scan->items->where('is_flagged', true); @endphp
            @if ($flagged->isEmpty())
                <p class="text-sm text-slate-400">No flagged items found in this scan.</p>
            @else
                <div class="space-y-2 max-h-[420px] overflow-auto pr-1">
                    @foreach ($flagged as $it)
                        <div class="rounded-lg border border-amber-500/20 bg-amber-500/5 px-3 py-2">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-slate-100 truncate">{{ $it->name }}</p>
                                    <p class="text-[11px] text-slate-500 font-mono">
                                        {{ $it->ecosystem }} · {{ $it->version ?: '—' }} · {{ $it->license ?: 'UNKNOWN' }}
                                    </p>
                                    @if ($it->flag_reason)
                                        <p class="mt-1 text-[11px] text-amber-200/80">{{ $it->flag_reason }}</p>
                                    @endif
                                </div>
                                <span class="shrink-0 inline-flex items-center rounded-full border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 text-[11px] font-medium text-amber-200">
                                    Flagged
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
            <div class="flex items-center justify-between gap-3 mb-3">
                <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">JSON viewer</h2>
                <button type="button" id="copy-json"
                        class="rounded-lg border border-slate-700 bg-slate-950/40 px-3 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-800 transition-colors">
                    Copy
                </button>
            </div>

            <pre id="json-pre"
                 class="max-h-[420px] overflow-auto rounded-lg border border-slate-800 bg-slate-950/60 p-3 text-[11px] leading-relaxed text-slate-200"><code>{{ $pretty }}</code></pre>

            <p id="copy-hint" class="mt-2 text-[11px] text-slate-500"></p>
        </div>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
        <div class="flex items-center justify-between gap-3 mb-3">
            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">All packages</h2>
            <div class="flex items-center gap-2">
                <input id="pkg-filter" type="text" placeholder="Filter…"
                       class="w-56 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-xs text-slate-200 placeholder-slate-600 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-800">
            <div class="max-h-[620px] overflow-auto bg-slate-950/40">
                <table class="w-full text-left text-xs" id="pkg-table">
                    <thead class="sticky top-0 bg-slate-950/90 border-b border-slate-800">
                        <tr class="text-slate-400">
                            <th class="px-3 py-2 w-24">Eco</th>
                            <th class="px-3 py-2">Package</th>
                            <th class="px-3 py-2 w-32">Version</th>
                            <th class="px-3 py-2 w-48">License</th>
                            <th class="px-3 py-2 w-28">Safety</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800">
                        @foreach ($scan->items as $it)
                            <tr data-name="{{ strtolower($it->name) }}" data-license="{{ strtolower($it->license ?? '') }}" data-eco="{{ strtolower($it->ecosystem) }}"
                                class="{{ $it->is_flagged ? 'bg-amber-500/5' : '' }}">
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
    </div>
</div>

<script>
    (function () {
        const copyBtn = document.getElementById('copy-json');
        const pre = document.getElementById('json-pre');
        const hint = document.getElementById('copy-hint');
        const filter = document.getElementById('pkg-filter');
        const rows = Array.from(document.querySelectorAll('#pkg-table tbody tr'));

        async function copyJson() {
            try {
                const text = pre ? pre.innerText : '';
                await navigator.clipboard.writeText(text);
                if (hint) hint.textContent = 'Copied.';
                setTimeout(() => { if (hint) hint.textContent = ''; }, 1200);
            } catch (e) {
                if (hint) hint.textContent = 'Copy failed (browser blocked clipboard). Use Download JSON instead.';
            }
        }

        function applyFilter() {
            const q = (filter?.value || '').trim().toLowerCase();
            for (const r of rows) {
                const hay = (r.getAttribute('data-name') || '') + ' ' + (r.getAttribute('data-license') || '') + ' ' + (r.getAttribute('data-eco') || '');
                r.style.display = (!q || hay.includes(q)) ? '' : 'none';
            }
        }

        copyBtn?.addEventListener('click', copyJson);
        filter?.addEventListener('input', applyFilter);
    })();
</script>
@endsection

