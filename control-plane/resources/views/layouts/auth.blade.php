<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full"
      @auth data-user-theme="{{ auth()->user()->uiTheme() }}" @endauth>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    @php
        $sectionTitle = trim((string) $__env->yieldContent('title'));
        $sectionDescription = trim((string) $__env->yieldContent('description'));

        $baseTitle = $sectionTitle !== '' ? $sectionTitle : trim((string) ($title ?? ''));
        $baseDescription = $sectionDescription !== '' ? $sectionDescription : (string) ($description ?? '');

        $pageTitle = trim($baseTitle . ' · ' . config('app.name', 'sshship'), ' ·');
        $pageDescription = $baseDescription !== ''
            ? $baseDescription
            : 'sshship monitors servers and deploys to your VPS. Sign in for metrics, alerts, and pipelines.';
        $canonical = $canonical ?? url()->current();
    @endphp

    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <link rel="canonical" href="{{ $canonical }}">

    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|space-grotesk:500,600,700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|space-grotesk:500,600,700&display=swap" rel="stylesheet"></noscript>

    @include('partials.theme-boot')
    @vite('resources/js/app.js')
</head>
<body class="h-full bg-slate-950 text-slate-50 antialiased">
@include('partials.stackpilot-toast')
@include('partials.global-loader')

<div class="grid min-h-full lg:grid-cols-2">
    <aside class="relative hidden min-h-full overflow-hidden bg-black lg:flex lg:flex-col lg:justify-end">
        <img src="{{ asset('marketing/hero-bg.png') }}" alt=""
             class="pointer-events-none absolute inset-0 h-full w-full object-cover object-[70%_center]">
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black via-black/50 to-black/30"></div>
        <div class="relative px-12 pb-16 pt-12 xl:px-16">
            <a href="{{ route('home') }}" class="inline-flex items-center gap-2 text-sm font-medium text-white">
                <img src="{{ asset('brand/sshship-mark.svg') }}" alt="" class="h-7 w-7">
                sshship<span class="text-white/70">.cloud</span>
            </a>
            <p class="mt-16 max-w-md font-display text-5xl font-medium leading-[0.95] tracking-tight text-white xl:text-6xl">
                {{ __('Deploy to') }}<br>{{ __('your VPS.') }}
            </p>
            <p class="mt-6 max-w-sm text-base leading-relaxed text-white/75">
                {{ __('Connect over SSH. Ship the app. Watch the machine.') }}
            </p>
        </div>
    </aside>

    <main class="flex min-h-full flex-col justify-center px-6 py-12 sm:px-12">
        <a href="{{ route('home') }}" class="mb-10 inline-flex items-center gap-2 text-sm font-medium text-slate-50 lg:hidden">
            <img src="{{ asset('brand/sshship-mark.svg') }}" alt="" class="h-7 w-7">
            sshship<span class="text-slate-500">.cloud</span>
        </a>
        <div class="mx-auto w-full max-w-sm">
            @yield('content')
            <div class="mt-8 flex justify-center">@include('partials.locale-switcher')</div>
        </div>
    </main>
</div>

@stack('scripts')
</body>
</html>
