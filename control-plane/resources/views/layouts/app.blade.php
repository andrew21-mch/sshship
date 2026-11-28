<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      class="h-full"
      @auth data-user-theme="{{ auth()->user()->uiTheme() }}" @endauth>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

    @php
        $sectionTitle = trim((string) $__env->yieldContent('title'));
        $sectionDescription = trim((string) $__env->yieldContent('description'));

        $baseTitle = $sectionTitle !== '' ? $sectionTitle : trim((string) ($title ?? ''));
        $baseDescription = $sectionDescription !== '' ? $sectionDescription : (string) ($description ?? '');

        $pageTitle = trim($baseTitle . ' · ' . config('app.name', 'sshship'), ' ·');
        $pageDescription = $baseDescription !== ''
            ? $baseDescription
            : 'sshship monitors your VPS and deploys from Git, Docker Compose, or uploads.';
        $canonical = $canonical ?? url()->current();
    @endphp

    <title>{{ $pageTitle }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth
    <meta name="theme-save-url" content="{{ route('profile.theme') }}">
    @endauth
    <meta name="description" content="{{ $pageDescription }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ asset('marketing/og-share.png') }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{{ asset('marketing/og-share.png') }}">

    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
    <meta name="theme-color" content="#020617">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="sshship">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|space-grotesk:600,700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|space-grotesk:600,700&display=swap" rel="stylesheet"></noscript>

    @include('partials.speculation-rules')
    @include('partials.theme-boot')
    @vite('resources/js/app.js')
    @stack('head')
</head>
<body class="h-full bg-slate-950 text-slate-50 antialiased">
@include('partials.stackpilot-toast')
@include('partials.env-banner')
@include('partials.global-loader')

<div class="flex h-full">
    {{-- Sidebar (off-canvas drawer below lg) --}}
    <div id="app-sidebar-backdrop" class="fixed inset-0 z-40 hidden bg-slate-950/70 backdrop-blur-sm lg:hidden" aria-hidden="true"></div>
    @include('partials.sidebar')

    {{-- Main column --}}
    <div class="flex flex-grow flex-col min-w-0 overflow-hidden relative">
        <div class="pointer-events-none absolute inset-0 blue-sprinkle opacity-30" aria-hidden="true"></div>
        {{-- Top bar --}}
        @include('partials.topbar')

        {{-- Page content --}}
        <main class="relative flex-1 overflow-y-auto overflow-x-hidden px-4 py-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] sm:py-6 lg:px-8 lg:py-8">
            @include('partials.plan-expiry-banner')

            @if (session('plan_error'))
                <div class="mb-6 flex items-center justify-between gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300">
                    <div class="flex items-center gap-2">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
                        {{ session('plan_error') }}
                    </div>
                    <a href="{{ route('pricing') }}" class="shrink-0 rounded-lg bg-amber-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-amber-400 transition-colors">
                        {{ __('Upgrade plan →') }}
                    </a>
                </div>
            @endif

            @if (session('error'))
                <div class="mb-6 rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
                    <div class="flex items-start gap-2">
                        <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
                        <div class="min-w-0">
                            <p class="whitespace-pre-wrap break-words">{{ session('error') }}</p>
                            @if (session('error_reference'))
                                <p class="mt-1 text-[11px] text-red-400/60 font-mono">Ref {{ session('error_reference') }}</p>
                            @endif
                        </div>
                    </div>
                </div>
            @endif

            @if (session('status'))
                <div class="mb-6 flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-300">
                    <svg class="h-4 w-4 flex-shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" /></svg>
                    {{ session('status') }}
                </div>
            @endif

            @if (session('webhook_secret'))
                <div class="mb-6 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300">
                    <p class="font-medium mb-1">Webhook secret (shown once)</p>
                    <code class="block mt-1 bg-slate-950/60 border border-slate-700 rounded px-2 py-1.5 text-xs text-slate-100 break-all select-all">{{ session('webhook_secret') }}</code>
                </div>
            @endif

            @if (request()->routeIs('dashboard', 'servers.index', 'servers.show'))
                @include('partials.push-banner')
            @endif

            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
