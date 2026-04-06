@extends('layouts.app')
@section('title', $title ?? 'Logs')

@section('content')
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
                    <span class="font-semibold">Showing:</span> {{ $sources[$source]['label'] ?? $source }}
                </div>
                <a href="{{ route('admin.logs', ['source' => $source, 'lines' => $lines]) }}"
                   class="text-xs text-slate-400 hover:text-slate-200">Refresh</a>
            </div>
            <pre class="p-4 text-xs text-slate-200 overflow-auto whitespace-pre-wrap leading-relaxed" style="max-height: 70vh;">{{ $content }}</pre>
        </div>
    </div>
@endsection

