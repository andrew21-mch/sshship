@extends('layouts.app')

@section('title', 'Migrations – '.$project->name)
@section('description', 'Migration history and logs for '.$project->name.'.')

@section('content')
<div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 py-10">
    <div class="mb-6 flex items-start justify-between gap-4">
        <div>
            <a href="{{ route('projects.show', $project) }}" class="text-sm text-slate-400 hover:text-slate-200">← Back to project</a>
            <h1 class="mt-2 text-2xl font-bold text-slate-50">Migrations</h1>
            <p class="mt-2 text-sm text-slate-400">
                Every migration run for <span class="text-slate-200 font-medium">{{ $project->name }}</span>.
            </p>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route('migrations.create', $project) }}" class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400">
                New migration
            </a>
        </div>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-800 bg-slate-950/40">
        <div class="border-b border-slate-800 px-4 py-3 text-xs font-semibold text-slate-400 uppercase tracking-wider">
            History
        </div>

        <div class="divide-y divide-slate-800">
            @forelse ($migrations as $m)
                @php
                    $badge = match($m->status) {
                        'success' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
                        'failed'  => 'bg-red-500/15 text-red-300 border-red-500/30',
                        'running' => 'bg-sky-500/15 text-sky-300 border-sky-500/30',
                        default   => 'bg-slate-800 text-slate-300 border-slate-700',
                    };
                @endphp
                <a href="{{ route('migrations.show', ['project' => $project->id, 'migration' => $m->id]) }}"
                   class="block px-4 py-4 hover:bg-slate-900/40 transition-colors">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-semibold text-slate-100">Migration #{{ $m->id }}</span>
                                <span class="inline-flex items-center gap-2 rounded-full border px-3 py-1 text-[11px] {{ $badge }}">
                                    <span class="h-1.5 w-1.5 rounded-full bg-current opacity-80"></span>
                                    {{ ucfirst($m->status) }}
                                </span>
                            </div>
                            <div class="mt-1 text-xs text-slate-400">
                                {{ $m->sourceServer?->name ?? '—' }} → {{ $m->targetServer?->name ?? '—' }}
                                <span class="text-slate-600">·</span>
                                {{ $m->created_at?->diffForHumans() }}
                            </div>

                            @if ($m->error_message)
                                <div class="mt-2 text-xs text-red-300">
                                    {{ $m->error_message }}
                                </div>
                            @elseif ($m->log)
                                <div class="mt-2 text-[11px] text-slate-500 line-clamp-2 whitespace-pre-wrap">
                                    {{ \Illuminate\Support\Str::limit(trim($m->log), 260) }}
                                </div>
                            @endif
                        </div>

                        <div class="text-xs text-slate-500 text-right">
                            @if ($m->started_at) Started {{ $m->started_at->diffForHumans() }} @endif
                            @if ($m->completed_at) <span class="text-slate-600">·</span> Finished {{ $m->completed_at->diffForHumans() }} @endif
                        </div>
                    </div>
                </a>
            @empty
                <div class="px-4 py-6 text-sm text-slate-500">
                    No migrations yet.
                </div>
            @endforelse
        </div>
    </div>

    <div class="mt-6">
        {{ $migrations->links() }}
    </div>
</div>
@endsection

