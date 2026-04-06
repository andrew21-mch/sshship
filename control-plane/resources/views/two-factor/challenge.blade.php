<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Two-Factor Challenge – {{ config('app.name', 'StackPilot') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="h-full bg-slate-950 text-slate-50 antialiased flex items-center justify-center px-6">

<div class="w-full max-w-sm space-y-8">
    {{-- Logo --}}
    <div class="flex justify-center">
        <a href="{{ url('/') }}" class="flex items-center gap-2">
            <svg class="h-8 w-8 text-indigo-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 12H3l9-9 9 9h-2M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 21V12h6v9"/>
            </svg>
            <span class="text-lg font-semibold tracking-tight">StackPilot</span>
        </a>
    </div>

    <div class="rounded-2xl border border-slate-800 bg-slate-900/60 p-8 space-y-6">
        <div class="text-center space-y-1">
            <div class="flex justify-center mb-3">
                <div class="flex h-12 w-12 items-center justify-center rounded-full bg-indigo-500/20">
                    <svg class="h-6 w-6 text-indigo-400" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd"/></svg>
                </div>
            </div>
            <h1 class="text-lg font-semibold text-slate-50">Two-factor verification</h1>
            <p class="text-sm text-slate-400">Enter the 6-digit code from your authenticator app, or use a recovery code.</p>
        </div>

        <form method="POST" action="{{ route('two-factor.verify') }}" class="space-y-5">
            @csrf

            <div class="space-y-1.5">
                <label class="text-xs font-medium text-slate-300 sr-only" for="code">Code</label>
                <input id="code" name="code" type="text" inputmode="numeric"
                       maxlength="9" autocomplete="one-time-code"
                       autofocus required
                       placeholder="000000"
                       class="w-full rounded-lg border border-slate-700 bg-slate-950 px-4 py-3 text-2xl font-mono text-slate-50 text-center tracking-[.4em] placeholder-slate-700 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition">
                @error('code')
                    <p class="text-xs text-red-400 text-center">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit"
                    class="w-full rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500 transition-colors">
                Verify
            </button>
        </form>

        <p class="text-center text-xs text-slate-500">
            Have a recovery code instead? Enter it in the field above (e.g. <code class="text-slate-400">ABCD-EFGH</code>).
        </p>
    </div>

    <p class="text-center text-xs text-slate-600">
        <a href="{{ route('login') }}" class="hover:text-slate-400 transition-colors">← Back to login</a>
    </p>
</div>

</body>
</html>
