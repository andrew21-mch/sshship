@extends('layouts.marketing')

@section('title', 'Contact & support')
@section('description', 'Get help with sshship: open a support ticket from your account or reach us by email.')

@section('content')
<section class="mx-auto max-w-3xl px-5 py-16 sm:px-8 sm:py-24" data-motion-hero>
    <h1 class="font-display text-4xl font-medium tracking-tight text-slate-50 sm:text-6xl" data-motion-item>Contact</h1>
    <p class="mt-6 max-w-xl text-base leading-relaxed text-slate-400 sm:text-lg" data-motion-item>
        Questions about billing, deployments, or your servers.
    </p>

    <div class="mt-12 space-y-10 border-t border-slate-800 pt-10" data-motion-item>
        @auth
            <div>
                <h2 class="text-sm font-semibold text-slate-200">Signed in as {{ auth()->user()->email }}</h2>
                <p class="mt-2 text-sm text-slate-400">
                    Open a ticket from the dashboard. You will get a thread you can reply to, and we can follow up by email.
                </p>
                <a href="{{ route('support.index') }}"
                   class="mt-4 inline-flex items-center bg-slate-50 px-6 py-3 text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
                    Go to support tickets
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
                       class="inline-flex items-center bg-slate-50 px-6 py-3 text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
                        Get started
                    </a>
                    <a href="{{ route('login') }}"
                       class="inline-flex items-center px-6 py-3 text-sm text-slate-300 hover:text-slate-50">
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
</section>
@endsection
