<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      class="h-full"
      @auth data-user-theme="{{ auth()->user()->uiTheme() }}" @endauth>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        $sectionTitle = trim((string) $__env->yieldContent('title'));
        $baseTitle = $sectionTitle !== '' ? $sectionTitle : trim((string) ($title ?? ''));
        $pageTitle = trim($baseTitle . ' – ' . config('app.name', 'sshship'), ' –');
    @endphp
    <title>{{ $pageTitle }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth
    <meta name="theme-save-url" content="{{ route('profile.theme') }}">
    @endauth
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet"></noscript>
    @include('partials.theme-boot')
    @vite('resources/js/app.js')
</head>
<body class="h-dvh min-h-0 bg-slate-950 text-slate-50 antialiased flex flex-col overflow-hidden">
@include('partials.stackpilot-toast')
    <header class="shrink-0 z-10 border-b border-slate-800 bg-slate-900/95 backdrop-blur-sm px-4 py-3 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <a href="{{ isset($server) ? route('servers.show', $server) : route('servers.index') }}"
               class="shrink-0 inline-flex items-center gap-1.5 text-sm text-slate-400 hover:text-slate-200 transition-colors">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
                Server
            </a>
            <span class="text-slate-700 select-none">|</span>
            <h1 class="text-sm font-semibold text-slate-100 truncate">@yield('file-browser-title', 'Files')</h1>
        </div>
        <div class="flex items-center gap-2 shrink-0 text-xs">
            @isset($limits)
            @isset($server)
                @if($limits->can('ssh_terminal'))
                    <a href="{{ route('servers.terminal', $server) }}"
                       class="rounded-lg border border-slate-700 px-3 py-1.5 font-medium text-slate-300 hover:bg-slate-800 transition-colors">Terminal</a>
                @endif
            @endisset
            @endisset
            <a href="{{ route('dashboard') }}"
               class="rounded-lg border border-slate-700 px-3 py-1.5 font-medium text-slate-300 hover:bg-slate-800 transition-colors">Dashboard</a>
        </div>
    </header>

    <main class="flex-1 min-h-0 flex flex-col overflow-hidden">
        @yield('content')
    </main>
</body>
</html>
