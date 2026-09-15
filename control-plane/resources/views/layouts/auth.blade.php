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
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|space-grotesk:500,600,700&display=swap" rel="stylesheet">

    @include('partials.theme-boot')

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
                background: radial-gradient(closest-side, rgba(16,185,129,.45), rgba(56,189,248,.25), rgba(16,185,129,0));
                filter: blur(1px);
                animation: sshshipWave 3.4s ease-in-out infinite;
                pointer-events: none;
            }
        }
    </style>

    @vite('resources/js/app.js')
</head>
<body class="h-full bg-slate-950 text-slate-50 antialiased">
@include('partials.stackpilot-toast')
@include('partials.global-loader')

<div class="relative min-h-full flex items-stretch justify-center px-0 sm:px-4 lg:px-6 lg:py-8">
    <div class="pointer-events-none absolute inset-0 blue-sprinkle" aria-hidden="true"></div>

    <div class="relative w-full max-w-7xl min-h-full lg:min-h-[calc(100vh-4rem)] grid lg:grid-cols-2 lg:overflow-hidden lg:rounded-2xl lg:border lg:border-slate-800/80 lg:bg-slate-950/80 lg:shadow-2xl lg:shadow-black/40"
         data-motion-hero>

        {{-- Left panel: branding --}}
        <div class="hidden lg:flex flex-col justify-between relative overflow-hidden border-r border-slate-800/80 p-10 xl:p-12">
            @include('partials.marketing-hero-backdrop')

            <div class="relative" data-motion-item>
                <a href="{{ route('home') }}" class="flex items-center gap-2 text-base font-semibold text-slate-50">
                    <span class="relative sshship-waves">
                        <img src="{{ asset('brand/sshship-mark.svg') }}" alt="sshship" class="h-11 w-11 sshship-bob">
                    </span>
                    <span class="text-lg">sshship<span class="text-sky-400/80">.cloud</span></span>
                </a>
            </div>

            <div class="relative space-y-6" data-motion-item>
                <blockquote class="text-slate-200 text-lg font-medium leading-relaxed">
                    Watch your VPS and ship from Git.<br>
                    <span class="text-slate-400">Metrics, alerts, and deploys in one dashboard.</span>
                </blockquote>

                <div class="space-y-3">
                    @foreach([
                        ['Metrics, alerts, and logs for servers you connect', 'emerald'],
                        ['SSH keys to your servers only. No passwords stored', 'sky'],
                        ['Credentials encrypted at rest in sshship', 'blue'],
                        ['Deploy from Git, Docker Compose, or .zip over SSH', 'emerald'],
                    ] as [$point, $color])
                    <div class="flex items-start gap-2.5 text-sm text-slate-300">
                        <span class="mt-0.5 h-4 w-4 flex-shrink-0 rounded-full flex items-center justify-center text-[10px]
                            @if($color === 'sky') bg-sky-500/20 text-sky-400
                            @elseif($color === 'blue') bg-blue-500/20 text-blue-400
                            @else bg-emerald-500/20 text-emerald-400 @endif">✓</span>
                        {{ $point }}
                    </div>
                    @endforeach
                </div>
            </div>

            <p class="relative text-xs text-slate-500" data-motion-item>
                &copy; {{ date('Y') }} sshship.cloud · Monitor and deploy to the servers you control.
            </p>
        </div>

        {{-- Right panel: form --}}
        <div class="relative flex flex-col justify-center px-6 py-12 sm:px-12 lg:px-14 xl:px-16 overflow-hidden">
            <div class="pointer-events-none absolute inset-0 blue-sprinkle opacity-90" aria-hidden="true"></div>
            <div class="pointer-events-none absolute inset-0 lg:hidden hero-photo hero-photo--soft"
                 style="background-image: url('{{ asset('marketing/hero-bg.png') }}')"
                 aria-hidden="true"></div>

            <div class="relative mx-auto w-full max-w-sm" data-motion-item>
                {{-- Mobile logo --}}
                <div class="lg:hidden mb-8 flex items-center gap-2 text-base font-semibold">
                    <span class="relative sshship-waves">
                        <img src="{{ asset('brand/sshship-mark.svg') }}" alt="sshship" class="h-10 w-10 sshship-bob">
                    </span>
                    <span class="text-lg">sshship<span class="text-sky-400/80">.cloud</span></span>
                </div>

                @yield('content')
            </div>
        </div>

    </div>
</div>

</body>
</html>
