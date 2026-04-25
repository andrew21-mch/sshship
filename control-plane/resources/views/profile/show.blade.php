@extends('layouts.app')
@section('title', 'My profile')

@section('breadcrumb')
    <span class="text-sm text-slate-400">Profile</span>
@endsection

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-50">My profile</h1>
        <p class="mt-1 text-sm text-slate-400">Manage your name, email, and password.</p>
    </div>

    {{-- Plan & usage --}}
    @php
        $planColors = ['free' => ['badge' => 'text-slate-300 bg-slate-800 border-slate-700', 'bar' => 'bg-slate-500'], 'starter' => ['badge' => 'text-blue-300 bg-blue-500/10 border-blue-500/30', 'bar' => 'bg-blue-500'], 'pro' => ['badge' => 'text-emerald-300 bg-emerald-500/10 border-emerald-500/30', 'bar' => 'bg-emerald-500'], 'business' => ['badge' => 'text-purple-300 bg-purple-500/10 border-purple-500/30', 'bar' => 'bg-purple-500']];
        $pc = $planColors[$usage['plan']] ?? $planColors['free'];
        $INF = PHP_INT_MAX;
        $depPct   = $usage['deploys_max'] < $INF ? min(100, round($usage['deploys_used'] / max(1,$usage['deploys_max']) * 100)) : 0;
        $srvPct   = $usage['servers_max'] < $INF ? min(100, round($usage['servers_used'] / max(1,$usage['servers_max']) * 100)) : 0;
        $projPct  = $usage['projects_max'] < $INF ? min(100, round($usage['projects_used'] / max(1,$usage['projects_max']) * 100)) : 0;
        $fmt = fn($used, $max) => $max >= $INF ? "$used / ∞" : "$used / $max";
    @endphp
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Plan &amp; usage</h2>
                <p class="text-xs text-slate-500 mt-0.5">Current billing period</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="rounded border {{ $pc['badge'] }} px-2.5 py-1 text-xs font-bold uppercase tracking-wider">
                    {{ ucfirst($usage['plan']) }}
                </span>
                <a href="{{ route('pricing') }}" class="text-xs text-emerald-400 hover:text-emerald-300 transition-colors">
                    Upgrade →
                </a>
            </div>
        </div>

        <div class="space-y-3">
            @foreach([
                ['Deployments this month', $usage['deploys_used'], $usage['deploys_max'], $depPct],
                ['Servers',               $usage['servers_used'],  $usage['servers_max'],  $srvPct],
                ['Projects',              $usage['projects_used'], $usage['projects_max'], $projPct],
            ] as [$label, $used, $max, $pct])
            <div class="space-y-1">
                <div class="flex items-center justify-between text-xs">
                    <span class="text-slate-400">{{ $label }}</span>
                    <span class="text-slate-300 font-medium">{{ $fmt($used, $max) }}</span>
                </div>
                @if ($max < PHP_INT_MAX)
                    <div class="h-1.5 w-full rounded-full bg-slate-800 overflow-hidden">
                        <div class="h-full rounded-full {{ $pct >= 90 ? 'bg-red-500' : ($pct >= 70 ? 'bg-amber-500' : $pc['bar']) }} transition-all"
                             style="width: {{ $pct }}%"></div>
                    </div>
                @else
                    <div class="h-1.5 w-full rounded-full bg-slate-800">
                        <div class="h-full w-8 rounded-full {{ $pc['bar'] }} opacity-40"></div>
                    </div>
                @endif
            </div>
            @endforeach
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    {{-- Profile info --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
        <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Account details</h2>
        <form method="POST" action="{{ route('profile.update') }}" class="space-y-4">
            @csrf @method('PUT')

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="name">Name</label>
                <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                @error('name')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="email">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                @error('email')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>

            <div class="border-t border-slate-800 pt-4 space-y-4">
                <div>
                    <h3 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Infra alerts email</h3>
                    <p class="mt-1 text-[11px] text-slate-500">Summary emails for docker/systemd issues found during metrics collection.</p>
                </div>

                <label class="flex items-center gap-2.5 cursor-pointer">
                    <input type="checkbox" name="infra_email_enabled" value="1"
                           @checked(old('infra_email_enabled', $user->infra_email_enabled ?? true))
                           class="h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500 focus:ring-emerald-500/50">
                    <span class="text-sm text-slate-300">Email me infra alerts summary</span>
                </label>

                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="infra_email_digest_minutes">
                        Minimum minutes between emails
                    </label>
                    <input id="infra_email_digest_minutes" name="infra_email_digest_minutes" type="number" min="1" max="1440"
                           value="{{ old('infra_email_digest_minutes', $user->infra_email_digest_minutes ?? 30) }}"
                           class="w-32 rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    <p class="text-[11px] text-slate-500">Example: 30 means at most one infra summary email every 30 minutes.</p>
                    @error('infra_email_digest_minutes')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>

            <button type="submit" class="rounded-lg bg-emerald-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                Save changes
            </button>
        </form>
    </div>

    {{-- Password --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5">
        <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Change password</h2>
        <form method="POST" action="{{ route('profile.password') }}" class="space-y-4">
            @csrf @method('PUT')

            <div class="space-y-1.5">
                <label class="block text-xs font-medium text-slate-300" for="current_password">Current password</label>
                <input id="current_password" name="current_password" type="password" required
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                @error('current_password')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
            </div>

            <div class="grid md:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="password">New password</label>
                    <input id="password" name="password" type="password" required
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('password')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="password_confirmation">Confirm new password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                </div>
            </div>

            <button type="submit" class="rounded-lg bg-slate-700 px-4 py-2 text-sm font-semibold text-slate-100 hover:bg-slate-600 transition-colors">
                Update password
            </button>
        </form>
    </div>

    {{-- Two-factor authentication --}}
    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 flex items-center justify-between gap-4">
        <div class="space-y-0.5">
            <h2 class="text-sm font-semibold text-slate-200 flex items-center gap-2">
                Two-Factor Authentication
                @if (auth()->user()->hasTwoFactorEnabled())
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] font-semibold text-emerald-400">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>Enabled
                    </span>
                @else
                    <span class="inline-flex items-center gap-1 rounded-full bg-slate-700 px-2 py-0.5 text-[10px] font-semibold text-slate-400">
                        Disabled
                    </span>
                @endif
            </h2>
            <p class="text-xs text-slate-400">Protect your account with a TOTP authenticator app.</p>
        </div>
        <a href="{{ route('two-factor.show') }}"
           class="shrink-0 rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-medium text-slate-200 hover:bg-slate-700 transition-colors">
            {{ auth()->user()->hasTwoFactorEnabled() ? 'Manage' : 'Set up' }}
        </a>
    </div>

    {{-- Danger zone --}}
    <div class="rounded-xl border border-red-900/40 bg-red-950/20 p-6 space-y-3">
        <h2 class="text-xs font-semibold text-red-400 uppercase tracking-wider">Danger zone</h2>
        <p class="text-xs text-slate-400">Delete your account and all associated data. This cannot be undone.</p>
        <button type="button" disabled
                class="rounded-lg border border-red-700 px-4 py-2 text-sm font-medium text-red-400 opacity-50 cursor-not-allowed">
            Delete account (coming soon)
        </button>
    </div>
</div>
@endsection
