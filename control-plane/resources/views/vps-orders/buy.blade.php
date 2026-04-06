@extends('layouts.app')

@section('title', 'Buy VPS')

@section('content')
<div class="max-w-2xl">
    <div>
        <h1 class="text-2xl font-semibold text-slate-100">Buy a Contabo VPS</h1>
        <p class="mt-1 text-sm text-slate-400">
            Paste an SSH public key. We never ask for or store server passwords.
        </p>
    </div>

    <form method="POST" action="{{ route('vps-orders.store') }}" class="mt-6 space-y-5">
        @csrf

        @if($team)
            <input type="hidden" name="team_id" value="{{ $team->id }}">
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-slate-300">Region</label>
                <select name="region" class="mt-2 w-full rounded-lg border border-slate-700 bg-slate-950/50 px-3 py-2 text-sm text-slate-100">
                    @foreach($allowedRegions as $r)
                        <option value="{{ $r }}" @selected(old('region')===$r)>{{ $r }}</option>
                    @endforeach
                </select>
                @error('region') <p class="mt-2 text-xs text-red-300">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300">Plan code</label>
                <select name="plan_code" class="mt-2 w-full rounded-lg border border-slate-700 bg-slate-950/50 px-3 py-2 text-sm text-slate-100">
                    @foreach($allowedPlans as $p)
                        <option value="{{ $p }}" @selected(old('plan_code')===$p)>{{ $p }}</option>
                    @endforeach
                </select>
                @error('plan_code') <p class="mt-2 text-xs text-red-300">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-300">Hostname (optional)</label>
            <input name="hostname" value="{{ old('hostname') }}" placeholder="sshship-123"
                   class="mt-2 w-full rounded-lg border border-slate-700 bg-slate-950/50 px-3 py-2 text-sm text-slate-100 placeholder:text-slate-600" />
            @error('hostname') <p class="mt-2 text-xs text-red-300">{{ $message }}</p> @enderror
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-300">SSH public key</label>
            <textarea name="ssh_public_key" rows="4" placeholder="ssh-ed25519 AAAA... you@machine"
                      class="mt-2 w-full rounded-lg border border-slate-700 bg-slate-950/50 px-3 py-2 text-sm text-slate-100 placeholder:text-slate-600 font-mono">{{ old('ssh_public_key') }}</textarea>
            <p class="mt-2 text-xs text-slate-500">Allowed: <span class="font-mono">ssh-ed25519</span>, <span class="font-mono">ssh-rsa</span></p>
            @error('ssh_public_key') <p class="mt-2 text-xs text-red-300">{{ $message }}</p> @enderror
        </div>

        <div class="flex items-center gap-3">
            <button type="submit"
                    class="inline-flex items-center rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Continue to payment →
            </button>
            <a href="{{ route('vps-orders.index', $team ? ['team' => $team->id] : []) }}"
               class="text-sm text-slate-400 hover:text-slate-200">
                Cancel
            </a>
        </div>
    </form>
</div>
@endsection

