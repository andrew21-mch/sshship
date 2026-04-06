@extends('layouts.app')
@section('title', 'Two-Factor Authentication')

@section('content')
<div class="max-w-xl mx-auto space-y-6">

    <div>
        <h1 class="text-xl font-semibold text-slate-50">Two-Factor Authentication</h1>
        <p class="mt-1 text-sm text-slate-400">Add an extra layer of security using a TOTP authenticator app.</p>
    </div>

    @if (session('status'))
        <div class="flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
            <svg class="h-4 w-4 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd"/></svg>
            {{ session('status') }}
        </div>
    @endif

    @if ($enabled)
        {{-- 2FA is active --}}
        <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-6 space-y-4">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-full bg-emerald-500/20">
                    <svg class="h-5 w-5 text-emerald-400" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd"/></svg>
                </div>
                <div>
                    <p class="text-sm font-semibold text-emerald-300">Two-factor authentication is enabled</p>
                    <p class="text-xs text-slate-400 mt-0.5">Your account is protected by your authenticator app.</p>
                </div>
            </div>
        </div>

        {{-- Recovery codes --}}
        @if (session('show_recovery_codes') || request()->has('codes'))
        <div class="rounded-xl border border-amber-500/30 bg-amber-500/5 p-6 space-y-3">
            <p class="text-sm font-semibold text-amber-300">Save your recovery codes</p>
            <p class="text-xs text-slate-400">Store these in a safe place. Each can be used once to sign in if you lose your authenticator device.</p>
            <div class="grid grid-cols-2 gap-2 mt-2">
                @foreach ($recoveryCodes as $code)
                    <code class="rounded bg-slate-900 border border-slate-700 px-3 py-1.5 text-xs font-mono text-slate-200 text-center select-all">{{ $code }}</code>
                @endforeach
            </div>
        </div>
        @endif

        {{-- Recovery codes list (always visible if enabled) --}}
        @unless(session('show_recovery_codes'))
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-3">
            <div class="flex items-center justify-between">
                <p class="text-sm font-medium text-slate-300">Recovery codes</p>
                <span class="text-xs text-slate-500">{{ count($recoveryCodes) }} remaining</span>
            </div>
            <p class="text-xs text-slate-500">If you lose access to your authenticator, use one of these codes to sign in.</p>
            <div class="grid grid-cols-2 gap-2">
                @foreach ($recoveryCodes as $code)
                    <code class="rounded bg-slate-950 border border-slate-700 px-3 py-1.5 text-xs font-mono text-slate-400 text-center select-all">{{ $code }}</code>
                @endforeach
            </div>
        </div>
        @endunless

        {{-- Disable form --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-5 space-y-4">
            <p class="text-sm font-medium text-slate-300">Disable two-factor authentication</p>
            <form method="POST" action="{{ route('two-factor.disable') }}" class="space-y-3">
                @csrf
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-400" for="password">Confirm your password</label>
                    <input id="password" name="password" type="password" required autocomplete="current-password"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-slate-50 outline-none focus:border-red-500 focus:ring-2 focus:ring-red-500/20 transition">
                    @error('password')<p class="text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
                <button type="submit"
                        class="rounded-lg border border-red-500/40 bg-red-500/10 px-4 py-2 text-sm font-medium text-red-400 hover:bg-red-500/20 transition-colors">
                    Disable 2FA
                </button>
            </form>
        </div>

    @else
        {{-- Setup flow --}}
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6 space-y-6">
            <p class="text-sm font-medium text-slate-300">Set up your authenticator app</p>

            <ol class="space-y-4 text-sm text-slate-400">
                <li class="flex gap-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-800 text-xs font-semibold text-slate-300">1</span>
                    <span>Install an authenticator app such as <strong class="text-slate-200">Google Authenticator</strong>, <strong class="text-slate-200">Authy</strong>, or <strong class="text-slate-200">1Password</strong>.</span>
                </li>
                <li class="flex gap-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-800 text-xs font-semibold text-slate-300">2</span>
                    <span>Scan the QR code below, or enter the secret key manually.</span>
                </li>
                <li class="flex gap-3">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-800 text-xs font-semibold text-slate-300">3</span>
                    <span>Enter the 6-digit code from your app to confirm setup.</span>
                </li>
            </ol>

            {{-- QR code --}}
            <div class="flex flex-col items-center gap-4">
                <div class="rounded-xl bg-white p-3 inline-block">
                    {!! $qrSvg !!}
                </div>
                <div class="text-center space-y-1">
                    <p class="text-[11px] text-slate-500">Or enter this key manually:</p>
                    <code class="rounded bg-slate-950 border border-slate-700 px-3 py-1.5 text-sm font-mono text-slate-200 select-all tracking-widest">
                        {{ chunk_split($secret, 4, ' ') }}
                    </code>
                </div>
            </div>

            {{-- Confirmation form --}}
            <form method="POST" action="{{ route('two-factor.enable') }}" class="space-y-4 pt-2 border-t border-slate-800">
                @csrf
                <div class="space-y-1.5">
                    <label class="text-xs font-medium text-slate-300" for="code">Verify — enter the 6-digit code from your app</label>
                    <input id="code" name="code" type="text" inputmode="numeric" pattern="\d{6}"
                           maxlength="6" autocomplete="one-time-code" required
                           placeholder="000000"
                           class="w-36 rounded-lg border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-lg font-mono text-slate-50 text-center tracking-widest outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition">
                    @error('code')<p class="text-xs text-red-400 mt-1">{{ $message }}</p>@enderror
                </div>
                <button type="submit"
                        class="rounded-lg bg-emerald-500 px-5 py-2.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                    Enable Two-Factor Authentication
                </button>
            </form>
        </div>
    @endif

    <a href="{{ route('profile.show') }}" class="inline-flex items-center gap-1.5 text-sm text-slate-400 hover:text-slate-200 transition-colors">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
        Back to profile
    </a>

</div>
@endsection
