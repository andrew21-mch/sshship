@extends('layouts.app')
@section('title', $team->name.' · SSO')

@section('breadcrumb')
    <a href="{{ route('teams.index') }}" class="text-sm text-slate-400 hover:text-slate-200">Teams</a>
    <span class="text-slate-600 mx-1">/</span>
    <a href="{{ route('teams.show', $team) }}" class="text-sm text-slate-400 hover:text-slate-200">{{ $team->name }}</a>
    <span class="text-slate-600 mx-1">/</span>
    <span class="text-sm text-slate-300">SSO</span>
@endsection

@section('content')
<div class="w-full max-w-3xl space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-50">Enterprise SSO</h1>
        <p class="mt-1 text-sm text-slate-500">
            Connect one OIDC identity provider for this workspace. Members sign in via your IdP; you can require SSO-only login and app 2FA.
        </p>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-4 text-xs text-slate-400 space-y-1">
        <p><span class="font-medium text-slate-300">Redirect URI</span> — register this exact URL in your IdP:</p>
        <code class="block break-all rounded-lg border border-slate-800 bg-slate-950 px-3 py-2 text-[11px] text-emerald-300/90">{{ $callbackUrl }}</code>
        <p class="pt-1">Workspace slug for SSO prompt: <code class="text-slate-300">{{ $team->slug }}</code></p>
    </div>

    @if (! $connection)
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
            <h2 class="text-sm font-semibold text-slate-200">Configure identity provider</h2>
            <form method="POST" action="{{ route('teams.sso.store', $team) }}" class="space-y-4">
                @csrf
                @include('teams.partials.sso-form-fields', ['connection' => null])
                <button type="submit" class="btn-primary">Create SSO connection</button>
            </form>
        </div>
    @else
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-sm font-semibold text-slate-200">IdP settings</h2>
                @if ($connection->last_tested_at)
                    <span class="text-[11px] text-slate-500">Last tested {{ $connection->last_tested_at->diffForHumans() }}</span>
                @endif
            </div>
            <form method="POST" action="{{ route('teams.sso.update', $team) }}" class="space-y-4">
                @csrf
                @method('PUT')
                @include('teams.partials.sso-form-fields', ['connection' => $connection])
                <div class="flex flex-wrap items-center gap-2">
                    <button type="submit" class="btn-primary">Save settings</button>
                    <button type="submit" form="sso-test-form"
                            class="rounded-lg border border-slate-700 px-3 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800 transition-colors">
                        Test discovery
                    </button>
                </div>
            </form>
            <form id="sso-test-form" method="POST" action="{{ route('teams.sso.test', $team) }}" class="hidden">
                @csrf
            </form>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
            <h2 class="text-sm font-semibold text-slate-200">Policy</h2>
            <p class="text-xs text-slate-500">Enable only after a successful discovery test. SSO-only blocks password and Google/GitHub for allowlisted emails.</p>
            <form method="POST" action="{{ route('teams.sso.policy', $team) }}" class="space-y-3">
                @csrf
                @method('PUT')
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $connection->enabled))
                           class="mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-900 text-emerald-500 focus:ring-emerald-500/30">
                    <span>
                        <span class="block text-sm text-slate-200">SSO enabled</span>
                        <span class="block text-xs text-slate-500">Members can sign in via IdP at /sso</span>
                    </span>
                </label>
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="enforce_sso" value="1" @checked(old('enforce_sso', $connection->enforce_sso))
                           class="mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-900 text-emerald-500 focus:ring-emerald-500/30">
                    <span>
                        <span class="block text-sm text-slate-200">Require SSO (block password &amp; social)</span>
                        <span class="block text-xs text-slate-500">Only for emails on allowed domains</span>
                    </span>
                </label>
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="enforce_2fa" value="1" @checked(old('enforce_2fa', $connection->enforce_2fa))
                           class="mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-900 text-emerald-500 focus:ring-emerald-500/30">
                    <span>
                        <span class="block text-sm text-slate-200">Require app 2FA after SSO</span>
                        <span class="block text-xs text-slate-500">Authenticator still required even if IdP MFA is on</span>
                    </span>
                </label>
                <label class="flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="jit_provisioning" value="1" @checked(old('jit_provisioning', $connection->jit_provisioning))
                           class="mt-0.5 h-3.5 w-3.5 rounded border-slate-600 bg-slate-900 text-emerald-500 focus:ring-emerald-500/30">
                    <span>
                        <span class="block text-sm text-slate-200">Just-in-time provisioning</span>
                        <span class="block text-xs text-slate-500">Create accounts on first SSO login; otherwise invite first</span>
                    </span>
                </label>
                <button type="submit" class="btn-primary">Update policy</button>
            </form>
        </div>

        <form method="POST" action="{{ route('teams.sso.destroy', $team) }}"
              onsubmit="return confirm('Remove SSO for this workspace? Members will use password/social again.');">
            @csrf
            @method('DELETE')
            <button type="submit" class="text-xs text-red-400 hover:text-red-300 transition-colors">
                Remove SSO connection
            </button>
        </form>
    @endif
</div>
@endsection
