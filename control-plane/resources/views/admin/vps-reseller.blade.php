@extends('layouts.app')
@section('title', 'Admin – VPS reseller')

@section('content')
<div class="w-full max-w-3xl space-y-6">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <h1 class="text-xl font-semibold text-slate-50">VPS reseller</h1>
            <p class="mt-1 text-sm text-slate-400">
                Controls the optional “Buy a Contabo VPS” flow. Keep disabled until Stripe + Contabo are configured.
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

    <form method="POST" action="{{ route('admin.vps-reseller.update') }}" class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 space-y-5">
        @csrf

        <div class="flex items-start gap-3">
            <input type="checkbox" name="enabled" value="1" {{ old('enabled', $enabled) ? 'checked' : '' }}
                   class="mt-1 h-4 w-4 rounded border-slate-700 bg-slate-950/60 text-emerald-500 focus:ring-emerald-500/30" />
            <div>
                <label class="text-sm font-medium text-slate-200">Enable VPS reseller</label>
                <p class="mt-1 text-xs text-slate-500">
                    This overrides <code class="text-slate-400">VPS_RESELLER_ENABLED</code> at runtime (stored in DB).
                </p>
            </div>
        </div>

        <div class="rounded-lg border border-slate-800 bg-slate-950/50 p-3 text-xs text-slate-400 space-y-1">
            <p class="font-medium text-slate-300">Configuration checklist</p>
            <p>Stripe price: <span class="{{ $stripePriceSet ? 'text-emerald-300' : 'text-red-300' }}">{{ $stripePriceSet ? 'set' : 'missing (VPS_RESELLER_STRIPE_PRICE_ID)' }}</span></p>
            <p>Contabo client id: <span class="{{ $contaboClientIdSet ? 'text-emerald-300' : 'text-red-300' }}">{{ $contaboClientIdSet ? 'set' : 'missing (CONTABO_CLIENT_ID)' }}</span></p>
            <p>Contabo client secret: <span class="{{ $contaboSecretSet ? 'text-emerald-300' : 'text-red-300' }}">{{ $contaboSecretSet ? 'set' : 'missing (CONTABO_CLIENT_SECRET)' }}</span></p>
            <p>Contabo API user: <span class="{{ $contaboUserSet ? 'text-emerald-300' : 'text-red-300' }}">{{ $contaboUserSet ? 'set' : 'missing (CONTABO_API_USER)' }}</span></p>
            <p>Contabo API password: <span class="{{ $contaboPasswordSet ? 'text-emerald-300' : 'text-red-300' }}">{{ $contaboPasswordSet ? 'set' : 'missing (CONTABO_API_PASSWORD)' }}</span></p>
            <p>Default image id: <span class="{{ $contaboImageIdSet ? 'text-emerald-300' : 'text-red-300' }}">{{ $contaboImageIdSet ? 'set' : 'missing (CONTABO_DEFAULT_IMAGE_ID)' }}</span></p>
        </div>

        <div class="rounded-lg border border-slate-800 bg-slate-950/50 p-3 text-xs text-slate-400">
            <p class="font-medium text-slate-300">Contabo API health</p>
            <p class="mt-1">
                Status:
                <span class="{{ ($health['ok'] ?? false) ? 'text-emerald-300' : 'text-red-300' }}">
                    {{ ($health['ok'] ?? false) ? 'OK' : 'Failed' }}
                </span>
                <span class="text-slate-500">— {{ $health['detail'] ?? '' }}</span>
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

