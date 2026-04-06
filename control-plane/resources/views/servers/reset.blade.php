@extends('layouts.app')
@section('title', 'Reset — '.$server->name)

@section('breadcrumb')
    <a href="{{ route('servers.index') }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">Servers</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <a href="{{ route('servers.show', $server) }}" class="text-sm text-slate-500 hover:text-slate-300 transition-colors">{{ $server->name }}</a>
    <svg class="h-3.5 w-3.5 text-slate-600 mx-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
    </svg>
    <span class="text-sm text-slate-300">Reset & maintenance</span>
@endsection

@section('topbar-actions')
    <a href="{{ route('servers.show', $server) }}"
       class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-3 py-1.5 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
        ← Back to server
    </a>
@endsection

@section('content')
<div class="w-full max-w-2xl space-y-6">

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Reset & maintenance</h1>
        <p class="mt-1 text-sm text-slate-400">
            Run allow-listed commands on <span class="text-slate-300 font-mono">{{ $server->ssh_user }}@{{ $server->host }}</span> as the same SSH user used for deploys.
            Destructive steps require typing the server name below.
        </p>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{{ session('error') }}</div>
    @endif

    @if (session('reset_output'))
        <div class="rounded-xl border border-slate-800 bg-slate-950 overflow-hidden">
            <div class="border-b border-slate-800 px-4 py-2 text-xs font-medium text-slate-400">
                Output @if(session('reset_action'))<span class="text-slate-500">— {{ session('reset_action') }}</span>@endif
            </div>
            <pre class="p-4 text-xs text-slate-300 font-mono whitespace-pre-wrap break-words max-h-[28rem] overflow-y-auto">{{ session('reset_output') }}</pre>
        </div>
    @endif

    <div class="rounded-xl border border-amber-500/25 bg-amber-500/5 px-4 py-3 text-sm text-amber-200/90">
        <p class="font-medium text-amber-300">Before you reboot or prune</p>
        <ul class="mt-2 list-disc list-inside text-xs text-amber-200/70 space-y-1">
            <li>Reboot drops SSH until the machine is back (often 1–3 minutes).</li>
            <li>Reboot and Docker prune may need <code class="text-amber-100/90">sudo</code> without a password, or a root-capable user.</li>
            <li>StackPilot does not power-cycle your provider VM — this runs commands over SSH only.</li>
        </ul>
    </div>

    @if(empty($resetActions))
        <p class="text-sm text-slate-500">No reset actions are configured.</p>
    @else
    <form method="POST" action="{{ route('servers.reset.run', $server) }}" class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-5" id="reset-form">
        @csrf

        <div>
            <p class="text-sm font-medium text-slate-200 mb-3">Choose an action</p>
            <div class="space-y-3">
                @foreach($resetActions as $a)
                    <label class="flex items-start gap-3 rounded-lg border border-slate-800 bg-slate-950/50 px-4 py-3 cursor-pointer hover:border-slate-700 has-[:checked]:border-emerald-500/40 has-[:checked]:bg-emerald-500/5">
                        <input type="radio" name="action" value="{{ $a['key'] }}" class="mt-1 text-emerald-500"
                               @checked(old('action', $resetActions[0]['key']) === $a['key'])
                               data-requires-confirm="{{ $a['requires_confirmation'] ? '1' : '0' }}">
                        <span class="min-w-0">
                            <span class="text-sm font-medium text-slate-200">{{ $a['label'] }}</span>
                            @if($a['description'] !== '')
                                <span class="block text-xs text-slate-500 mt-0.5">{{ $a['description'] }}</span>
                            @endif
                        </span>
                    </label>
                @endforeach
            </div>
            @error('action')
                <p class="mt-2 text-xs text-red-400">{{ $message }}</p>
            @enderror
        </div>

        <div id="confirm-wrap" class="space-y-2">
            <label for="confirmation" class="block text-xs font-medium text-slate-400">
                Type server name to confirm <span class="text-amber-400/90">(required for marked actions)</span>
            </label>
            <p class="text-xs text-slate-500">Server name: <span class="font-mono text-slate-300">{{ $server->name }}</span></p>
            <input type="text" name="confirmation" id="confirmation" value="{{ old('confirmation') }}" autocomplete="off"
                   class="w-full rounded-lg border border-slate-700 bg-slate-900 px-3 py-2 text-sm text-slate-100 placeholder-slate-600 focus:border-emerald-500 focus:outline-none"
                   placeholder="Exact server name">
            @error('confirmation')
                <p class="text-xs text-red-400">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit"
                    class="inline-flex items-center gap-2 rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-500 transition-colors">
                Run action
            </button>
            <a href="{{ route('servers.show', $server) }}" class="text-xs text-slate-500 hover:text-slate-300 transition-colors">Cancel</a>
        </div>
    </form>
    @endif
</div>

@if(!empty($resetActions))
<script>
(function () {
    const form = document.getElementById('reset-form');
    const wrap = document.getElementById('confirm-wrap');
    if (!form || !wrap) return;

    function selectedRequiresConfirm() {
        const r = form.querySelector('input[name="action"]:checked');
        return r && r.dataset.requiresConfirm === '1';
    }

    function sync() {
        const need = selectedRequiresConfirm();
        wrap.classList.toggle('opacity-50', !need);
        const inp = wrap.querySelector('input');
        if (inp) {
            if (need) inp.setAttribute('required', 'required');
            else inp.removeAttribute('required');
        }
    }

    form.querySelectorAll('input[name="action"]').forEach(function (el) {
        el.addEventListener('change', sync);
    });
    sync();
})();
</script>
@endif
@endsection
