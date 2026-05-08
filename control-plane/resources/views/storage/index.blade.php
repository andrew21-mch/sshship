@extends('layouts.app')
@section('title', 'Object Storage')

@section('breadcrumb')
    <span class="text-sm text-slate-400">Object Storage</span>
@endsection

@section('content')
<div class="w-full space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Object Storage</h1>
            <p class="mt-1 text-sm text-slate-400">Turn any registered server into an S3-compatible storage endpoint powered by MinIO.</p>
        </div>
        <a href="{{ route('storage.create') }}"
           class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
            New storage server
        </a>
    </div>

    @if (session('status'))
        <div class="flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            <svg class="h-4 w-4 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd"/></svg>
            {{ session('status') }}
        </div>
    @endif

    @if ($services->isEmpty())
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 py-20 text-center">
            <svg class="mx-auto h-12 w-12 text-slate-700 mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 2.625c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125m16.5 2.625c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125"/>
            </svg>
            <p class="text-slate-400 font-medium">No storage servers yet</p>
            <p class="text-xs text-slate-600 mt-1">Pick a registered server and StackPilot installs MinIO — giving you a private S3-compatible endpoint in minutes.</p>
            <a href="{{ route('storage.create') }}"
               class="mt-5 inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Set up your first storage server
            </a>
        </div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($services as $service)
            <a href="{{ route('storage.show', $service) }}"
               class="group relative flex flex-col gap-3 rounded-xl border border-slate-800 bg-slate-900/60 p-5 hover:border-slate-700 hover:bg-slate-900 transition-all">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-100 truncate">{{ $service->name }}</p>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $service->server?->name ?? '—' }} · port {{ $service->port }}</p>
                    </div>
                    <span class="shrink-0 inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $service->statusBadgeClass() }}">
                        {{ $service->statusLabel() }}
                    </span>
                </div>

                @if ($service->endpoint_url)
                    <code class="text-[11px] font-mono text-slate-500 break-all">{{ $service->endpoint_url }}</code>
                @endif

                <div class="flex items-center gap-3 text-xs text-slate-500 mt-auto">
                    <span>{{ $service->buckets_count ?? $service->buckets->count() }} bucket(s)</span>
                    @if ($service->provisioned_at)
                        <span>· Active since {{ $service->provisioned_at->diffForHumans() }}</span>
                    @endif
                </div>
            </a>
            @endforeach
        </div>
    @endif

</div>
@endsection
