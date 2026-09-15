@extends('layouts.app')
@section('title', 'My profile')

@section('breadcrumb')
    <span class="text-sm text-slate-400">Profile</span>
@endsection

@section('content')
@php
    $inputClass = 'w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 transition';
    $checkClass = 'h-4 w-4 rounded border-slate-600 bg-slate-800 text-emerald-500 focus:ring-emerald-500/50';
    $cardClass = 'rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-5';

    $planColors = [
        'free' => ['badge' => 'text-slate-300 bg-slate-800 border-slate-700', 'bar' => 'bg-slate-500'],
        'starter' => ['badge' => 'text-blue-300 bg-blue-500/10 border-blue-500/30', 'bar' => 'bg-blue-500'],
        'pro' => ['badge' => 'text-emerald-300 bg-emerald-500/10 border-emerald-500/30', 'bar' => 'bg-emerald-500'],
        'business' => ['badge' => 'text-purple-300 bg-purple-500/10 border-purple-500/30', 'bar' => 'bg-purple-500'],
    ];
    $pc = $planColors[$usage['plan']] ?? $planColors['free'];
    $INF = PHP_INT_MAX;
    $depPct = $usage['deploys_max'] < $INF ? min(100, round($usage['deploys_used'] / max(1, $usage['deploys_max']) * 100)) : 0;
    $srvPct = $usage['servers_max'] < $INF ? min(100, round($usage['servers_used'] / max(1, $usage['servers_max']) * 100)) : 0;
    $projPct = $usage['projects_max'] < $INF ? min(100, round($usage['projects_used'] / max(1, $usage['projects_max']) * 100)) : 0;
    $fmt = fn ($used, $max) => $max >= $INF ? "$used / ∞" : "$used / $max";
@endphp

<div class="w-full space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-50">My profile</h1>
        <p class="mt-1 text-sm text-slate-400">Account, email notifications, security, and plan usage.</p>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    {{-- Plan & usage --}}
    <div class="{{ $cardClass }}">
        <div class="flex flex-wrap items-center justify-between gap-4">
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

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            @foreach([
                ['Deployments this month', $usage['deploys_used'], $usage['deploys_max'], $depPct],
                ['Servers', $usage['servers_used'], $usage['servers_max'], $srvPct],
                ['Projects', $usage['projects_used'], $usage['projects_max'], $projPct],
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

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        {{-- Account + email notifications --}}
        <div class="{{ $cardClass }}">
            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Account &amp; email</h2>
            <form method="POST" action="{{ route('profile.update') }}" class="space-y-5">
                @csrf @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="space-y-1.5 sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-300" for="name">Name</label>
                        <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required class="{{ $inputClass }}">
                        @error('name')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                    </div>
                    <div class="space-y-1.5 sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-300" for="email">Account email</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required class="{{ $inputClass }}">
                        @error('email')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                    </div>
                    <div class="space-y-1.5 sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-300" for="alert_email">
                            Alert email <span class="text-slate-600 font-normal">(optional)</span>
                        </label>
                        <input id="alert_email" name="alert_email" type="email"
                               value="{{ old('alert_email', $user->alert_email) }}"
                               placeholder="{{ $user->email }}"
                               class="{{ $inputClass }}">
                        <p class="text-[11px] text-slate-500">
                            Where monitoring alerts go (host, uptime, Docker, PM2, log patterns, infra digests).
                            Leave blank to use your account email.
                        </p>
                        @error('alert_email')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                    </div>
                    <div class="space-y-1.5 sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-300" for="ui_theme">Appearance</label>
                        <select id="ui_theme" name="ui_theme" class="{{ $inputClass }}">
                            @php $theme = old('ui_theme', $user->uiTheme()); @endphp
                            <option value="system" @selected($theme === 'system')>System</option>
                            <option value="light" @selected($theme === 'light')>Light</option>
                            <option value="dark" @selected($theme === 'dark')>Dark</option>
                        </select>
                        <p class="text-[11px] text-slate-500">Also available from the sun/moon control in the top bar.</p>
                        @error('ui_theme')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="border-t border-slate-800 pt-5 space-y-4">
                    <div>
                        <h3 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Email notifications</h3>
                        <p class="mt-1 text-[11px] text-slate-500">
                            Digests and reports go to
                            <span class="text-slate-400">{{ $user->alertEmail() ?? $user->email }}</span>.
                        </p>
                    </div>

                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="checkbox" name="infra_email_enabled" value="1"
                               @checked(old('infra_email_enabled', $user->infra_email_enabled ?? true))
                               class="{{ $checkClass }} mt-0.5">
                        <span>
                            <span class="block text-sm text-slate-300">Alert summary emails</span>
                            <span class="block text-[11px] text-slate-500 mt-0.5">Group host, Docker, PM2, and recovery alerts from all servers into one email. Unreachable / downtime still send immediately.</span>
                        </span>
                    </label>

                    <div class="space-y-1.5 pl-6">
                        <label class="block text-xs font-medium text-slate-300" for="infra_email_digest_minutes">
                            Minimum minutes between infra emails
                        </label>
                        <input id="infra_email_digest_minutes" name="infra_email_digest_minutes" type="number" min="1" max="1440"
                               value="{{ old('infra_email_digest_minutes', $user->infra_email_digest_minutes ?? 30) }}"
                               class="w-32 {{ $inputClass }}">
                        <p class="text-[11px] text-slate-500">Example: 30 = at most one alert summary every 30 minutes. You can also set this on Monitoring.</p>
                        @error('infra_email_digest_minutes')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                    </div>

                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="checkbox" name="weekly_report_email_enabled" value="1"
                               @checked(old('weekly_report_email_enabled', $user->weekly_report_email_enabled ?? true))
                               class="{{ $checkClass }} mt-0.5">
                        <span>
                            <span class="block text-sm text-slate-300">Weekly report</span>
                            <span class="block text-[11px] text-slate-500 mt-0.5">Monday morning summary of deploys, alerts, and monitoring for the past 7 days.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="checkbox" name="login_alert_email_enabled" value="1"
                               @checked(old('login_alert_email_enabled', $user->login_alert_email_enabled ?? true))
                               class="{{ $checkClass }} mt-0.5">
                        <span>
                            <span class="block text-sm text-slate-300">Sign-in alerts</span>
                            <span class="block text-[11px] text-slate-500 mt-0.5">Email when someone signs in to your account (IP, browser, and sign-in method).</span>
                        </span>
                    </label>

                    <p class="text-[11px] text-slate-600 border-t border-slate-800/80 pt-3">
                        Sign-in alerts always use your account email. Per-project deploy emails can override this on each project.
                    </p>
                </div>

                <button type="submit" class="btn-primary">
                    Save account &amp; notifications
                </button>
            </form>
        </div>

        {{-- Password --}}
        <div class="{{ $cardClass }}">
            <h2 class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Change password</h2>
            <form method="POST" action="{{ route('profile.password') }}" class="space-y-4">
                @csrf @method('PUT')

                <div class="space-y-1.5">
                    <label class="block text-xs font-medium text-slate-300" for="current_password">Current password</label>
                    <input id="current_password" name="current_password" type="password" required class="{{ $inputClass }}">
                    @error('current_password')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="space-y-1.5">
                        <label class="block text-xs font-medium text-slate-300" for="password">New password</label>
                        <input id="password" name="password" type="password" required class="{{ $inputClass }}">
                        @error('password')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                    </div>
                    <div class="space-y-1.5">
                        <label class="block text-xs font-medium text-slate-300" for="password_confirmation">Confirm new password</label>
                        <input id="password_confirmation" name="password_confirmation" type="password" required class="{{ $inputClass }}">
                    </div>
                </div>

                <button type="submit" class="rounded-lg bg-slate-700 px-4 py-2 text-sm font-semibold text-slate-100 hover:bg-slate-600 transition-colors">
                    Update password
                </button>
            </form>
        </div>
    </div>

    {{-- Quick links --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="{{ $cardClass }} flex flex-col justify-between">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Two-factor authentication</h2>
                <p class="mt-1 text-xs text-slate-500">TOTP authenticator app.</p>
                <div class="mt-3">
                    @if ($user->hasTwoFactorEnabled())
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] font-semibold text-emerald-400">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>Enabled
                        </span>
                    @else
                        <span class="inline-flex items-center rounded-full bg-slate-700 px-2 py-0.5 text-[10px] font-semibold text-slate-400">Disabled</span>
                    @endif
                </div>
            </div>
            <a href="{{ route('two-factor.show') }}"
               class="mt-4 inline-flex justify-center rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-medium text-slate-200 hover:bg-slate-700 transition-colors">
                {{ $user->hasTwoFactorEnabled() ? 'Manage' : 'Set up' }}
            </a>
        </div>

        <div class="{{ $cardClass }} flex flex-col justify-between">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">API tokens</h2>
                <p class="mt-1 text-xs text-slate-500">Personal access tokens for CI/CD and scripts.</p>
            </div>
            <a href="{{ route('tokens.index') }}"
               class="mt-4 inline-flex justify-center rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-medium text-slate-200 hover:bg-slate-700 transition-colors">
                Manage tokens
            </a>
        </div>

        <div class="{{ $cardClass }} flex flex-col justify-between">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Teams</h2>
                <p class="mt-1 text-xs text-slate-500">Invite collaborators and manage roles.</p>
            </div>
            <a href="{{ route('teams.index') }}"
               class="mt-4 inline-flex justify-center rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-medium text-slate-200 hover:bg-slate-700 transition-colors">
                View teams
            </a>
        </div>

        <div class="{{ $cardClass }} flex flex-col justify-between">
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Support</h2>
                <p class="mt-1 text-xs text-slate-500">Open a ticket if you need help.</p>
            </div>
            <a href="{{ route('support.index') }}"
               class="mt-4 inline-flex justify-center rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-medium text-slate-200 hover:bg-slate-700 transition-colors">
                Support tickets
            </a>
        </div>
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
