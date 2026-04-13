@extends('layouts.app')

@section('title', 'Database migrations')
@section('description', 'Database-only migrations across servers.')

@section('content')
<div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 py-10">
    <div class="mb-6 flex items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-50">Database migrations</h1>
            <p class="mt-2 text-sm text-slate-400">Move a database between servers without creating a project.</p>
        </div>
        <a href="{{ route('db-migrations.create') }}"
           class="rounded-xl border border-slate-700 bg-slate-900 px-4 py-2 text-sm text-slate-100 hover:border-slate-600">
            New database migration
        </a>
    </div>

    <div class="rounded-2xl border border-slate-800 bg-slate-950/40 overflow-hidden">
        <div class="grid grid-cols-12 gap-3 border-b border-slate-800 px-4 py-3 text-xs font-semibold text-slate-400 uppercase tracking-wider">
            <div class="col-span-2">ID</div>
            <div class="col-span-2">Engine</div>
            <div class="col-span-3">Source → Target</div>
            <div class="col-span-2">Status</div>
            <div class="col-span-3">When</div>
        </div>

        @forelse($migrations as $m)
            <a href="{{ route('db-migrations.show', $m) }}"
               class="grid grid-cols-12 gap-3 px-4 py-3 border-b border-slate-900/60 hover:bg-slate-900/30 transition">
                <div class="col-span-2 text-sm text-slate-200">#{{ $m->id }}</div>
                <div class="col-span-2 text-sm text-slate-300">{{ $m->db_engine }}</div>
                <div class="col-span-3 text-sm text-slate-400">
                    {{ $m->sourceServer?->name ?? '—' }} → {{ $m->targetServer?->name ?? '—' }}
                </div>
                <div class="col-span-2 text-sm text-slate-300">{{ ucfirst($m->status) }}</div>
                <div class="col-span-3 text-sm text-slate-500">{{ $m->created_at?->diffForHumans() }}</div>
            </a>
        @empty
            <div class="px-4 py-6 text-sm text-slate-400">No database migrations yet.</div>
        @endforelse
    </div>

    <div class="mt-6">
        {{ $migrations->links() }}
    </div>
</div>
@endsection

