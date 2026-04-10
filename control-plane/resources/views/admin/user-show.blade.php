@extends('layouts.app')
@section('title', 'Admin – ' . $user->name)

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <a href="{{ route('admin.users') }}" class="text-xs text-slate-500 hover:text-slate-300 transition-colors">← All users</a>
            <h1 class="mt-1 text-xl font-semibold text-slate-50 flex items-center gap-2">
                {{ $user->name }}
                @if($user->is_admin)
                    <span class="rounded px-2 py-0.5 text-xs font-bold uppercase bg-amber-500/20 text-amber-300 border border-amber-500/30">Admin</span>
                @endif
            </h1>
            <p class="text-sm text-slate-400">{{ $user->email }}</p>
        </div>
        <p class="text-xs text-slate-600">Joined {{ $user->created_at->format('M j, Y') }}</p>
    </div>

    @foreach(['success','error'] as $key)
    @if(session($key))
    <div class="rounded-lg border {{ $key === 'success' ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300' : 'border-red-500/30 bg-red-500/10 text-red-300' }} px-4 py-3 text-sm">
        {{ session($key) }}
    </div>
    @endif
    @endforeach

    {{-- Stats row --}}
    <div class="grid grid-cols-3 gap-4">
        @foreach([['Servers', $user->servers_count], ['Projects', $user->projects_count], ['Deploys (month)', $user->deployments_this_month ?? 0]] as [$label, $val])
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 text-center">
            <p class="text-2xl font-bold text-slate-50">{{ $val }}</p>
            <p class="text-xs text-slate-500 mt-1">{{ $label }}</p>
        </div>
        @endforeach
    </div>

    @php
        $billingTeam = isset($primaryTeam) ? $primaryTeam : null;
        $effectivePlan = $billingTeam
            ? ($billingTeam->plan ?? 'free')
            : ($user->plan ?? 'free');
        $planExpiresAt = $billingTeam
            ? $billingTeam->plan_expires_at
            : $user->plan_expires_at;
    @endphp

    {{-- Plan management (writes the user’s primary team plan — same source as PlanLimits when they use that team) --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
        <div>
            <h2 class="text-sm font-semibold text-slate-200">Plan</h2>
            <p class="text-[11px] text-slate-500 mt-1">
                Effective access follows <strong class="text-slate-400">PlanLimits</strong> (team plan when billing is on a team).
                This form updates the <strong class="text-slate-400">primary owned team</strong> for this user.
            </p>
        </div>
        @if(!$billingTeam)
            <p class="text-xs text-amber-300/90 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2">
                This user has no primary owned team yet — the plan form only applies once a team exists for this account.
            </p>
        @endif
        <form method="POST" action="{{ route('admin.users.plan', $user) }}" class="space-y-3">
            @csrf
            <div class="grid sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs text-slate-400 mb-1">Plan</label>
                    <select name="plan" class="w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none">
                        @foreach(['free','starter','pro','business'] as $p)
                            <option value="{{ $p }}" @selected($effectivePlan === $p)>{{ ucfirst($p) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-slate-400 mb-1">Expires at <span class="text-slate-600">(leave blank for no expiry)</span></label>
                    <input type="date" name="plan_expires_at"
                           value="{{ $planExpiresAt?->format('Y-m-d') }}"
                           class="w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-200 focus:border-emerald-500 focus:outline-none">
                </div>
            </div>
            <button type="submit"
                    class="rounded-lg bg-emerald-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Update plan
            </button>
        </form>
        <div class="rounded-lg border border-slate-800 bg-slate-950/50 px-3 py-2.5 text-[11px] text-slate-500 leading-relaxed">
            <p class="font-medium text-slate-400 mb-1">Feature cheat sheet (high level)</p>
            <ul class="list-disc list-inside space-y-0.5">
                <li><span class="text-slate-400">Free</span> — deploy-focused limits; no server metrics/alerts.</li>
                <li><span class="text-slate-400">Starter</span> — metrics, threshold alerts, web SSH, log viewer, API tokens.</li>
                <li><span class="text-slate-400">Pro+</span> — Docker &amp; systemd monitoring (UI, streams, log-pattern alerts), status pages, remote files, teams, etc.</li>
            </ul>
        </div>
    </div>

    {{-- Admin toggle --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Admin access</h2>
                <p class="text-xs text-slate-500 mt-0.5">Grants access to the /admin panel. Use with care.</p>
            </div>
            <form method="POST" action="{{ route('admin.users.admin-toggle', $user) }}">
                @csrf
                <button type="submit"
                        class="rounded-lg border {{ $user->is_admin ? 'border-red-500/40 bg-red-500/10 text-red-300 hover:bg-red-500/20' : 'border-amber-500/40 bg-amber-500/10 text-amber-300 hover:bg-amber-500/20' }} px-4 py-2 text-xs font-semibold transition-colors">
                    {{ $user->is_admin ? 'Revoke admin' : 'Grant admin' }}
                </button>
            </form>
        </div>
    </div>

    {{-- Recent deployments --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-800 flex items-center justify-between">
            <h2 class="text-sm font-semibold text-slate-200">Recent deployments</h2>
            <span class="text-xs text-slate-500">Last 20</span>
        </div>
        @if($deployments->isEmpty())
            <p class="px-5 py-8 text-center text-sm text-slate-500">No deployments yet.</p>
        @else
        <ul class="divide-y divide-slate-800/60">
            @foreach($deployments as $d)
            @php
                $statusColor = ['pending'=>'text-slate-400','running'=>'text-blue-400','success'=>'text-emerald-400','failed'=>'text-red-400'][$d->status] ?? 'text-slate-400';
            @endphp
            <li class="px-5 py-3 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-medium text-slate-200 truncate">{{ $d->project->name ?? 'Deleted project' }}</p>
                    <p class="text-[11px] text-slate-500">{{ $d->created_at->format('M j, Y H:i') }} · {{ $d->source ?? 'git' }}</p>
                </div>
                <span class="text-xs font-medium {{ $statusColor }}">{{ ucfirst($d->status) }}</span>
            </li>
            @endforeach
        </ul>
        @endif
    </div>

    {{-- Danger zone --}}
    <div class="rounded-xl border border-red-500/20 bg-red-500/5 p-5">
        <h2 class="text-sm font-semibold text-red-400">Danger zone</h2>
        <p class="mt-1 text-xs text-slate-500">This permanently deletes the user and all their data.</p>
        <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
              onsubmit="return confirm('Delete {{ addslashes($user->email) }}? This cannot be undone.');"
              class="mt-4">
            @csrf @method('DELETE')
            <button type="submit"
                    class="rounded-lg border border-red-500/40 bg-red-500/10 px-4 py-2 text-xs font-semibold text-red-300 hover:bg-red-500/20 transition-colors">
                Delete user
            </button>
        </form>
    </div>

</div>
@endsection
