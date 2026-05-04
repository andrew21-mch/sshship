<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full min-w-0 overflow-x-hidden">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        $gaMeasurementId = (string) config('stackpilot.marketing.google_analytics_measurement_id', '');
    @endphp
    @if($gaMeasurementId !== '')
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ urlencode($gaMeasurementId) }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', @json($gaMeasurementId));
        </script>
    @endif

    @php
        $appName = (string) config('app.name', 'sshship');
        $sectionTitle = trim((string) $__env->yieldContent('title'));
        $sectionDescription = trim((string) $__env->yieldContent('description'));
        $ogImageSection = trim((string) $__env->yieldContent('og_image'));

        $baseTitle = $sectionTitle !== '' ? $sectionTitle : trim((string) ($title ?? ''));
        $baseDescription = $sectionDescription !== '' ? $sectionDescription : (string) ($description ?? '');

        if ($baseTitle === '') {
            $pageTitle = $appName.' — VPS monitoring, deploys & alerts over SSH';
        } else {
            $lowerTitle = mb_strtolower($baseTitle);
            $lowerName = mb_strtolower($appName);
            $pageTitle = str_contains($lowerTitle, $lowerName) ? $baseTitle : $baseTitle.' | '.$appName;
        }

        $pageDescription = $baseDescription !== ''
            ? $baseDescription
            : 'Monitor your VPS, run Git or .zip deploys, and get alerts from sshship — a hosted dashboard for metrics, logs, and SSH automation. Your workloads stay on your servers.';
        $canonical = $canonical ?? url()->current();
        $ogImageUrl = $ogImageSection !== ''
            ? (str_starts_with($ogImageSection, 'http://') || str_starts_with($ogImageSection, 'https://')
                ? $ogImageSection
                : url($ogImageSection))
            : url(asset('brand/sshship-mark.svg'));
    @endphp

    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <meta name="robots" content="index,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1">
    <meta name="theme-color" content="#020617">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:site_name" content="{{ $appName }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ $ogImageUrl }}">
    <meta property="og:locale" content="{{ str_replace('_', '-', app()->getLocale()) }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $pageDescription }}">
    <meta name="twitter:image" content="{{ $ogImageUrl }}">

    {{-- Structured data (helps Google understand site + can enable sitelinks) --}}
    <script type="application/ld+json">
{!! json_encode([
  '@context' => 'https://schema.org',
  '@type' => 'Organization',
  'name' => 'sshship',
  'url' => url('/'),
  'logo' => asset('brand/sshship-mark.svg'),
], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}
    </script>
    <script type="application/ld+json">
{!! json_encode([
  '@context' => 'https://schema.org',
  '@type' => 'WebSite',
  'name' => 'sshship',
  'url' => url('/'),
], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}
    </script>

    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">

    <style>html{opacity:0}</style>
    <script>
        (function(){
            var show=function(){document.documentElement.style.cssText='opacity:1;transition:opacity .15s ease'};
            document.addEventListener('DOMContentLoaded',show,{once:true});
            setTimeout(show,2000);
        })();
    </script>

    @vite('resources/js/app.js')
</head>
<body class="h-full min-w-0 overflow-x-hidden bg-slate-950 text-slate-50 antialiased">
@include('partials.stackpilot-toast')
@include('partials.env-banner')
@include('partials.global-loader')

    {{-- Marketing navbar --}}
    <header class="fixed inset-x-0 top-0 z-50 border-b border-slate-800/60 bg-slate-950/80 backdrop-blur-md">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="flex h-14 items-center justify-between">
                <a href="{{ route('home') }}" class="flex items-center gap-2 text-base font-semibold tracking-tight text-slate-50">
                    <img src="{{ asset('brand/sshship-mark.svg') }}" alt="sshship" class="h-7 w-7">
                    <span>sshship<span class="text-slate-400">.cloud</span></span>
                </a>

                <nav class="hidden md:flex items-center gap-6 text-sm text-slate-300">
                    <a href="{{ route('features') }}" class="hover:text-slate-50 transition-colors">Features</a>
                    <a href="{{ route('docs') }}" class="hover:text-slate-50 transition-colors">Docs</a>
                    <a href="{{ route('pricing') }}" class="hover:text-slate-50 transition-colors">Pricing</a>
                    <a href="{{ route('vps') }}" class="hover:text-slate-50 transition-colors">Get a VPS</a>
                    <a href="{{ route('contact') }}" class="hover:text-slate-50 transition-colors">Contact</a>
                </nav>

                <div class="flex items-center gap-3 text-sm">
                    @auth
                        <a href="{{ route('dashboard') }}"
                           class="px-3.5 py-1.5 rounded-lg bg-emerald-500 text-slate-950 font-medium text-xs hover:bg-emerald-400 transition-colors">
                            Dashboard
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="hidden sm:inline text-slate-300 hover:text-slate-50 transition-colors">
                            Sign in
                        </a>
                        <a href="{{ route('register') }}"
                           class="hidden sm:inline px-3.5 py-1.5 rounded-lg bg-emerald-500 text-slate-950 font-medium text-xs hover:bg-emerald-400 transition-colors">
                            Get started
                        </a>
                    @endauth
                </div>
            </div>

            {{-- Mobile menu --}}
            <details class="md:hidden group border-t border-slate-800/60">
                <summary class="list-none flex items-center justify-between py-3 cursor-pointer select-none">
                    <span class="text-xs font-semibold text-slate-400 uppercase tracking-widest">Menu</span>
                    <svg class="h-5 w-5 text-slate-400 group-open:rotate-180 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                    </svg>
                </summary>
                <nav class="pb-4 flex flex-col gap-2 text-sm">
                    <a href="{{ route('features') }}" class="rounded-lg px-3 py-2 text-slate-200 hover:bg-slate-900/60">Features</a>
                    <a href="{{ route('docs') }}" class="rounded-lg px-3 py-2 text-slate-200 hover:bg-slate-900/60">Docs</a>
                    <a href="{{ route('pricing') }}" class="rounded-lg px-3 py-2 text-slate-200 hover:bg-slate-900/60">Pricing</a>
                    <a href="{{ route('vps') }}" class="rounded-lg px-3 py-2 text-slate-200 hover:bg-slate-900/60">Get a VPS</a>
                    <a href="{{ route('contact') }}" class="rounded-lg px-3 py-2 text-slate-200 hover:bg-slate-900/60">Contact</a>
                    <div class="pt-2 border-t border-slate-800/60 flex gap-2">
                        @auth
                            <a href="{{ route('dashboard') }}" class="flex-1 text-center rounded-lg bg-emerald-500 px-3 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                                Dashboard
                            </a>
                        @else
                            <a href="{{ route('login') }}" class="flex-1 text-center rounded-lg border border-slate-700 px-3 py-2 text-sm font-semibold text-slate-200 hover:bg-slate-900/60 transition-colors">
                                Sign in
                            </a>
                            <a href="{{ route('register') }}" class="flex-1 text-center rounded-lg bg-emerald-500 px-3 py-2 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                                Get started
                            </a>
                        @endauth
                    </div>
                </nav>
            </details>
        </div>
    </header>

    <main class="pt-14">
        @yield('content')
    </main>

    <footer class="border-t border-slate-800 mt-24">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-10">
            <div class="flex flex-col md:flex-row items-center justify-between gap-4 text-xs text-slate-500">
                <div class="flex items-center gap-2">
                    <img src="{{ asset('brand/sshship-mark.svg') }}" alt="sshship" class="h-5 w-5">
                    <span>sshship<span class="text-slate-400">.cloud</span> — monitor &amp; deploy over SSH</span>
                </div>
                <nav class="flex gap-4">
                    <a href="{{ route('features') }}" class="hover:text-slate-300 transition-colors">Features</a>
                    <a href="{{ route('docs') }}" class="hover:text-slate-300 transition-colors">Docs</a>
                    <a href="{{ route('pricing') }}" class="hover:text-slate-300 transition-colors">Pricing</a>
                    <a href="{{ route('vps') }}" class="hover:text-slate-300 transition-colors">Get a VPS</a>
                    <a href="{{ route('terms') }}" class="hover:text-slate-300 transition-colors">Terms</a>
                    <a href="{{ route('privacy') }}" class="hover:text-slate-300 transition-colors">Privacy</a>
                </nav>
            </div>
        </div>
    </footer>

</body>
</html>
