@extends('layouts.marketing')

@section('title', 'Contact & support')
@section('description', 'Get help with sshship: open a support ticket from your account or reach us by email.')

@section('content')
<section class="relative mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-16 sm:py-24 overflow-hidden" data-motion-hero>
    @include('partials.marketing-hero-backdrop', ['heroIntensity' => 'soft'])
    <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-sky-500/40 to-transparent"></div>

    <div class="relative">
    <h1 class="font-display text-3xl sm:text-4xl font-bold tracking-tight text-slate-50" data-motion-item>Contact & support</h1>
    <p class="mt-4 text-slate-400 leading-relaxed" data-motion-item>
        Questions about billing, deployments, or your servers? We are here to help.
    </p>

    <div class="mt-10 space-y-6 rounded-xl border border-slate-800 bg-slate-900/60 p-6 sm:p-8" data-motion-item>
        @auth
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Signed in as {{ auth()->user()->email }}</h2>
                <p class="mt-2 text-sm text-slate-400">
                    Open a ticket from the dashboard. You will get a thread you can reply to, and we can follow up by email.
                </p>
                <a href="{{ route('support.index') }}"
                   class="mt-4 inline-flex items-center gap-2 rounded-lg bg-emerald-500 px-5 py-2.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                    Go to support tickets
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
                    </svg>
                </a>
            </div>
        @else
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Open a ticket</h2>
                <p class="mt-2 text-sm text-slate-400">
                    Create a free account to open a support ticket and track replies in one place.
                </p>
                <div class="mt-4 flex flex-wrap gap-3">
                    <a href="{{ route('register') }}"
                       class="inline-flex items-center gap-2 rounded-lg bg-emerald-500 px-5 py-2.5 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                        Get started
                    </a>
                    <a href="{{ route('login') }}"
                       class="inline-flex items-center gap-2 rounded-lg border border-slate-700 bg-slate-800/60 px-5 py-2.5 text-sm font-semibold text-slate-200 hover:bg-slate-800 transition-colors">
                        Sign in
                    </a>
                </div>
            </div>
        @endauth

        @php $pub = config('stackpilot.support.public_email'); @endphp
        @if (is_string($pub) && $pub !== '' && filter_var($pub, FILTER_VALIDATE_EMAIL))
            <div class="pt-6 border-t border-slate-800">
                <h2 class="text-sm font-semibold text-slate-200">Email</h2>
                <p class="mt-2 text-sm text-slate-400">
                    You can also reach us at
                    <a href="mailto:{{ $pub }}" class="text-emerald-400 hover:text-emerald-300 font-medium">{{ $pub }}</a>.
                </p>
            </div>
        @endif
    </div>
    </div>
</section>
@endsection
