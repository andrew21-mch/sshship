<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full min-w-0 overflow-x-hidden"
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
            : 'sshship monitors your VPS and runs your deploys: metrics, alerts, logs, and Git or .zip pipelines. Connect over SSH; your workloads stay on your servers.';
        $canonical = $canonical ?? url()->current();
        $ogImage = asset('marketing/og-share.png');
    @endphp

    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:alt" content="sshship.cloud">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $pageDescription }}">
    <meta name="twitter:image" content="{{ $ogImage }}">

    {{-- Structured data (helps Google understand site + can enable sitelinks) --}}
    @php
        $orgSchema = [
            '@'.'context' => 'https://schema.org',
            '@'.'type' => 'Organization',
            'name' => 'sshship',
            'url' => url('/'),
            'logo' => asset('brand/sshship-mark.svg'),
        ];
        $siteSchema = [
            '@'.'context' => 'https://schema.org',
            '@'.'type' => 'WebSite',
            'name' => 'sshship',
            'url' => url('/'),
        ];
    @endphp
    <script type="application/ld+json">
{!! json_encode($orgSchema, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}
    </script>
    <script type="application/ld+json">
{!! json_encode($siteSchema, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}
    </script>

    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth
        <meta name="theme-save-url" content="{{ route('profile.theme') }}">
    @endauth

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|space-grotesk:500,600,700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|space-grotesk:500,600,700&display=swap" rel="stylesheet"></noscript>

    @include('partials.speculation-rules')
    @include('partials.theme-boot')
    @vite('resources/js/app.js')
</head>
<body class="h-full min-w-0 overflow-x-hidden bg-slate-950 text-slate-50 antialiased">
@include('partials.stackpilot-toast')
@include('partials.global-loader')

    {{-- Marketing navbar — flat, no frost --}}
    <header class="fixed inset-x-0 top-0 z-50 border-b border-slate-800 bg-slate-950">
        <div class="relative mx-auto max-w-7xl px-5 sm:px-8">
            <div class="flex h-14 items-center justify-between">
                <a href="{{ route('home') }}" class="flex items-center gap-2 text-base font-semibold tracking-tight text-slate-50">
                    <img src="{{ asset('brand/sshship-mark.svg') }}" alt="sshship" class="h-7 w-7">
                    <span>sshship<span class="text-sky-400/80">.cloud</span></span>
                </a>

                <nav class="hidden md:flex items-center gap-7 text-sm text-slate-400">
                    <a href="{{ route('features') }}" class="hover:text-slate-50 transition-colors">{{ __('Features') }}</a>
                    <a href="{{ route('docs') }}" class="hover:text-slate-50 transition-colors">{{ __('Docs') }}</a>
                    <a href="{{ route('pricing') }}" class="hover:text-slate-50 transition-colors">{{ __('Pricing') }}</a>
                    <a href="{{ route('vps') }}" class="hover:text-slate-50 transition-colors">{{ __('Get a VPS') }}</a>
                    <a href="{{ route('contact') }}" class="hover:text-slate-50 transition-colors">{{ __('Contact') }}</a>
                </nav>

                <div class="flex items-center gap-2 sm:gap-3 text-sm">
                    @include('partials.locale-switcher', ['class' => 'hidden sm:inline-flex text-slate-500'])
                    @include('partials.theme-toggle')
                    @auth
                        <a href="{{ route('dashboard') }}"
                           class="hidden sm:inline-flex items-center bg-slate-50 px-3.5 py-1.5 text-xs font-medium text-slate-950 transition-colors hover:bg-slate-200">
                            {{ __('Dashboard') }}
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="hidden sm:inline text-slate-400 hover:text-slate-50 transition-colors">
                            {{ __('Sign in') }}
                        </a>
                        <a href="{{ route('register') }}"
                           class="hidden sm:inline-flex items-center bg-slate-50 px-3.5 py-1.5 text-xs font-medium text-slate-950 transition-colors hover:bg-slate-200">
                            {{ __('Get started') }}
                        </a>
                    @endauth

                    <details class="relative md:hidden">
                        <summary class="flex h-9 w-9 cursor-pointer list-none items-center justify-center text-slate-300 [&::-webkit-details-marker]:hidden" aria-label="{{ __('Menu') }}">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16" />
                            </svg>
                        </summary>
                        <nav class="absolute right-0 top-full z-50 mt-2 w-52 border border-slate-800 bg-slate-950 py-2 text-sm">
                            <a href="{{ route('features') }}" class="block px-4 py-2 text-slate-300 hover:text-slate-50">{{ __('Features') }}</a>
                            <a href="{{ route('docs') }}" class="block px-4 py-2 text-slate-300 hover:text-slate-50">{{ __('Docs') }}</a>
                            <a href="{{ route('pricing') }}" class="block px-4 py-2 text-slate-300 hover:text-slate-50">{{ __('Pricing') }}</a>
                            <a href="{{ route('vps') }}" class="block px-4 py-2 text-slate-300 hover:text-slate-50">{{ __('Get a VPS') }}</a>
                            <a href="{{ route('contact') }}" class="block px-4 py-2 text-slate-300 hover:text-slate-50">{{ __('Contact') }}</a>
                            <div class="mt-2 border-t border-slate-800 px-4 pt-2">
                                @auth
                                    <a href="{{ route('dashboard') }}" class="block py-2 text-slate-50">{{ __('Dashboard') }}</a>
                                @else
                                    <a href="{{ route('login') }}" class="block py-2 text-slate-300 hover:text-slate-50">{{ __('Sign in') }}</a>
                                    <a href="{{ route('register') }}" class="block py-2 text-slate-50">{{ __('Get started') }}</a>
                                @endauth
                            </div>
                        </nav>
                    </details>
                </div>
            </div>
        </div>
    </header>

    <main class="pt-14">
        @yield('content')
    </main>

    <footer class="border-t border-slate-800 {{ request()->routeIs('home') ? '' : 'mt-24' }}">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-10">
            <div class="flex flex-col md:flex-row items-center justify-between gap-4 text-xs text-slate-500">
                <div class="flex items-center gap-2">
                    <img src="{{ asset('brand/sshship-mark.svg') }}" alt="sshship" class="h-5 w-5">
                    <span>sshship<span class="text-sky-400/80">.cloud</span> {{ __('· monitor & deploy over SSH') }}</span>
                </div>
                @include('partials.locale-switcher')
                <nav class="flex gap-4">
                    <a href="{{ route('features') }}" class="hover:text-slate-50 transition-colors">{{ __('Features') }}</a>
                    <a href="{{ route('docs') }}" class="hover:text-slate-50 transition-colors">{{ __('Docs') }}</a>
                    <a href="{{ route('pricing') }}" class="hover:text-slate-50 transition-colors">{{ __('Pricing') }}</a>
                    <a href="{{ route('vps') }}" class="hover:text-slate-50 transition-colors">{{ __('Get a VPS') }}</a>
                    <a href="{{ route('terms') }}" class="hover:text-slate-300 transition-colors">{{ __('Terms') }}</a>
                    <a href="{{ route('privacy') }}" class="hover:text-slate-300 transition-colors">{{ __('Privacy') }}</a>
                </nav>
            </div>
        </div>
    </footer>

</body>
</html>
