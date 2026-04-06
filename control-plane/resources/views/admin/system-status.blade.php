@extends('layouts.app')
@section('title', 'Admin – Platform health')

@section('content')
<div class="w-full max-w-3xl space-y-6">

    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">Platform health</h1>
            <p class="mt-1 text-sm text-slate-400">
                Internal checks for StackPilot production (database, queue, executor, mail, billing). Staff only.
            </p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="text-xs text-slate-500 hover:text-slate-300 transition-colors shrink-0">← Admin dashboard</a>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 divide-y divide-slate-800/80 overflow-hidden">
        @foreach ($checks as $c)
            <div class="flex items-start gap-4 px-4 py-3.5">
                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full {{ $c['ok'] ? 'bg-emerald-500/15 text-emerald-400' : 'bg-amber-500/15 text-amber-400' }}">
                    @if ($c['ok'])
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    @else
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
                    @endif
                </span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-slate-200">{{ $c['label'] }}</p>
                    <p class="mt-0.5 text-xs text-slate-500 break-words">{{ $c['detail'] }}</p>
                </div>
            </div>
        @endforeach
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/40 p-4 text-xs text-slate-500 space-y-2">
        <p class="font-medium text-slate-400">Laravel scheduler (production)</p>
        <pre class="rounded-lg bg-slate-950 border border-slate-800 p-3 text-slate-400 overflow-x-auto">* * * * * cd {{ base_path() }} && php artisan schedule:run >> /dev/null 2>&1</pre>
        <p>Ensure <code class="text-slate-400">servers:collect-metrics</code> (or equivalent) is registered in <code class="text-slate-400">routes/console.php</code> if you rely on scheduled metrics collection.</p>
    </div>
</div>
@endsection
