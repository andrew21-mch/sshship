<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    @php
        $sectionTitle = trim((string) $__env->yieldContent('title'));
        $sectionDescription = trim((string) $__env->yieldContent('description'));

        $baseTitle = $sectionTitle !== '' ? $sectionTitle : trim((string) ($title ?? ''));
        $baseDescription = $sectionDescription !== '' ? $sectionDescription : (string) ($description ?? '');

        $pageTitle = trim($baseTitle . ' – ' . config('app.name', 'sshship'), ' –');
        $pageDescription = $baseDescription !== ''
            ? $baseDescription
            : 'sshship — monitor servers and deploy to your VPS. Sign in for metrics, alerts, and pipelines.';
        $canonical = $canonical ?? url()->current();
    @endphp

    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <link rel="canonical" href="{{ $canonical }}">

    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">

    <style>
        @media (prefers-reduced-motion: no-preference) {
            @keyframes sshshipBob {
                0%, 100% { transform: translateY(0) rotate(-1deg); }
                50% { transform: translateY(3px) rotate(1deg); }
            }
            @keyframes sshshipWave {
                0%, 100% { transform: translateX(0); opacity: .35; }
                50% { transform: translateX(10px); opacity: .55; }
            }
            .sshship-bob { animation: sshshipBob 2.6s ease-in-out infinite; transform-origin: 50% 80%; }
            .sshship-waves::after {
                content: "";
                position: absolute;
                left: -8px;
                right: -8px;
                bottom: -6px;
                height: 14px;
                border-radius: 999px;
                background: radial-gradient(closest-side, rgba(16,185,129,.45), rgba(16,185,129,0));
                filter: blur(1px);
                animation: sshshipWave 3.4s ease-in-out infinite;
                pointer-events: none;
            }
        }
    </style>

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
<body class="h-full bg-slate-950 text-slate-50 antialiased">
@include('partials.stackpilot-toast')
@include('partials.global-loader')

<div class="min-h-full grid lg:grid-cols-2">

    {{-- Left panel - branding / illustration --}}
    <div class="hidden lg:flex flex-col justify-between relative overflow-hidden bg-slate-900 border-r border-slate-800 p-12">
        {{-- Grid bg --}}
        <div class="absolute inset-0 grid-bg opacity-60"></div>

        {{-- Glow blob --}}
        <div class="pointer-events-none absolute -top-32 -left-20 h-96 w-96 rounded-full bg-emerald-500/10 blur-3xl"></div>
        <div class="pointer-events-none absolute bottom-0 right-0 h-80 w-80 rounded-full bg-indigo-500/10 blur-3xl"></div>

        <div class="relative">
            <a href="{{ route('home') }}" class="flex items-center gap-2 text-base font-semibold text-slate-50">
                <span class="relative sshship-waves">
                    <img src="{{ asset('brand/sshship-mark.svg') }}" alt="sshship" class="h-11 w-11 sshship-bob">
                </span>
                <span class="text-lg">sshship<span class="text-slate-400">.cloud</span></span>
            </a>
        </div>

        <div class="relative space-y-6">
            <blockquote class="text-slate-300 text-lg font-medium leading-relaxed">
                "Watch your VPS and ship from Git — metrics, alerts,<br>
                and deploys in one dashboard."
            </blockquote>

            <div class="space-y-3">
                @foreach([
                    ['Metrics, alerts, and logs for servers you connect', 'emerald'],
                    ['SSH keys to your servers only — no passwords stored', 'emerald'],
                    ['Credentials encrypted at rest in sshship', 'emerald'],
                    ['Deploy from Git, Docker Compose, or .zip over SSH', 'emerald'],
                ] as [$point, $color])
                <div class="flex items-start gap-2.5 text-sm text-slate-300">
                    <span class="mt-0.5 h-4 w-4 flex-shrink-0 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center text-[10px]">✓</span>
                    {{ $point }}
                </div>
                @endforeach
            </div>
        </div>

        <p class="relative text-xs text-slate-500">
            &copy; {{ date('Y') }} sshship.cloud · Monitor and deploy to the servers you control.
        </p>
    </div>

    {{-- Right panel - form --}}
    <div class="flex flex-col justify-center px-6 py-12 sm:px-12 lg:px-16 xl:px-24">
        <div class="mx-auto w-full max-w-sm">
            {{-- Mobile logo --}}
            <div class="lg:hidden mb-8 flex items-center gap-2 text-base font-semibold">
                <span class="relative sshship-waves">
                    <img src="{{ asset('brand/sshship-mark.svg') }}" alt="sshship" class="h-10 w-10 sshship-bob">
                </span>
                <span class="text-lg">sshship<span class="text-slate-400">.cloud</span></span>
            </div>

            @yield('content')
        </div>
    </div>

</div>

</body>
</html>
