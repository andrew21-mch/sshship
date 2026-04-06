<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $code }} – {{ config('app.name', 'StackPilot') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="h-full bg-slate-950 text-slate-50 antialiased flex items-center justify-center px-6">

<div class="text-center max-w-md w-full">
    {{-- Logo --}}
    <div class="flex justify-center mb-8">
        <a href="{{ url('/') }}" class="flex items-center gap-2">
            <img src="{{ asset('brand/sshship-mark.svg') }}" alt="sshship" class="h-8 w-8">
            <span class="text-lg font-semibold tracking-tight text-slate-100">sshship<span class="text-slate-400">.cloud</span></span>
        </a>
    </div>

    {{-- Error code --}}
    <p class="text-8xl font-bold text-transparent bg-clip-text bg-gradient-to-br from-indigo-400 to-purple-500 mb-4 select-none">
        {{ $code }}
    </p>

    {{-- Title --}}
    <h1 class="text-xl font-semibold text-slate-100 mb-2">{{ $title }}</h1>

    {{-- Message --}}
    <p class="text-sm text-slate-400 mb-8 leading-relaxed">{{ $message }}</p>

    {{-- Actions --}}
    <div class="flex items-center justify-center gap-3">
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-medium text-slate-200 hover:bg-slate-700 transition-colors">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M17 10a.75.75 0 01-.75.75H5.612l4.158 3.96a.75.75 0 11-1.04 1.08l-5.5-5.25a.75.75 0 010-1.08l5.5-5.25a.75.75 0 111.04 1.08L5.612 9.25H16.25A.75.75 0 0117 10z" clip-rule="evenodd"/></svg>
            Go back
        </a>
        <a href="{{ url('/dashboard') }}"
           class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 transition-colors">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9.293 2.293a1 1 0 011.414 0l7 7A1 1 0 0117 11h-1v6a1 1 0 01-1 1h-2a1 1 0 01-1-1v-3a1 1 0 00-1-1H9a1 1 0 00-1 1v3a1 1 0 01-1 1H5a1 1 0 01-1-1v-6H3a1 1 0 01-.707-1.707l7-7z" clip-rule="evenodd"/></svg>
            Dashboard
        </a>
    </div>
</div>

</body>
</html>
