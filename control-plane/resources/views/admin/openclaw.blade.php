@extends('layouts.app')
@section('title', 'Admin – OpenClaw')

@section('content')
<div class="w-full max-w-3xl space-y-6">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">OpenClaw</h1>
            <p class="mt-1 text-sm text-slate-400">
                Optional automation integration. Keep disabled until an OpenClaw endpoint is configured.
            </p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="text-xs text-slate-500 hover:text-slate-300 transition-colors shrink-0">← Admin dashboard</a>
    </div>

    @if (session('status'))
        <div class="rounded-xl border border-emerald-500/20 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-amber-500/20 bg-amber-500/10 px-4 py-3 text-sm text-amber-200">
            <p class="font-medium">Fix the following:</p>
            <ul class="mt-2 list-disc pl-5 space-y-1 text-amber-100/90">
                @foreach ($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.openclaw.update') }}" class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 space-y-5">
        @csrf

        <div class="flex items-start gap-3">
            <input type="checkbox" name="enabled" value="1" {{ old('enabled', $enabled) ? 'checked' : '' }}
                   class="mt-1 h-4 w-4 rounded border-slate-700 bg-slate-950/60 text-emerald-500 focus:ring-emerald-500/30" />
            <div>
                <label class="text-sm font-medium text-slate-200">Enable OpenClaw integration</label>
                <p class="mt-1 text-xs text-slate-500">
                    This overrides <code class="text-slate-400">OPENCLAW_ENABLED</code> at runtime (stored in DB).
                </p>
            </div>
        </div>

        <div class="rounded-lg border border-slate-800 bg-slate-950/50 p-3 text-xs text-slate-400 space-y-1">
            <p class="font-medium text-slate-300">Configuration checklist</p>
            <p>Base URL: <span class="{{ $baseUrlSet ? 'text-emerald-300' : 'text-red-300' }}">{{ $baseUrlSet ? 'set' : 'missing (OPENCLAW_BASE_URL)' }}</span></p>
            <p>Shared secret: <span class="{{ $secretSet ? 'text-emerald-300' : 'text-red-300' }}">{{ $secretSet ? 'set' : 'missing (OPENCLAW_SHARED_SECRET)' }}</span></p>
        </div>

        <div class="rounded-lg border border-slate-800 bg-slate-950/50 p-3 text-xs text-slate-400">
            <p class="font-medium text-slate-300">OpenClaw health</p>
            <p class="mt-1">
                Status:
                <span class="{{ ($health['ok'] ?? false) ? 'text-emerald-300' : 'text-red-300' }}">
                    {{ ($health['ok'] ?? false) ? 'OK' : 'Failed' }}
                </span>
                <span class="text-slate-500">— {{ $health['detail'] ?? '' }}</span>
            </p>
            <p class="mt-2 text-[11px] text-slate-500">
                Health check uses <code class="text-slate-400">GET /health</code> on <code class="text-slate-400">OPENCLAW_BASE_URL</code>.
            </p>
        </div>

        <div class="flex items-center justify-end">
            <button type="submit"
                    class="rounded-lg bg-emerald-500/15 px-4 py-2 text-sm font-medium text-emerald-200 hover:bg-emerald-500/25 transition-colors">
                Save
            </button>
        </div>
    </form>
</div>
@endsection

