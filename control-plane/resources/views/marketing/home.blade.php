@extends('layouts.marketing')

@section('title', 'Deploy to your VPS without DevOps drama')
@section('description', 'Connect your VPS over SSH and deploy apps in minutes. Run commands, manage servers, and optionally monitor and view logs, without complex DevOps tools.')

@section('content')

{{-- Hero: full-bleed photo, type over the dark side --}}
<section class="relative isolate flex w-full min-w-0 flex-col overflow-hidden bg-black md:min-h-[calc(100svh-3.5rem)] md:justify-end"
         data-motion-hero>
    <img src="{{ asset('marketing/hero-bg.png') }}" alt=""
         class="pointer-events-none absolute inset-0 h-full w-full object-cover object-[72%_center]">
    <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-black/90 via-black/50 to-transparent"></div>
    <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-black/30"></div>
    <div class="relative mx-auto w-full min-w-0 max-w-7xl px-5 pb-20 pt-16 sm:px-8 md:pb-24 md:pt-24">
        <h1 class="max-w-5xl font-display text-[3.15rem] font-medium leading-[0.94] tracking-tight text-white sm:text-7xl lg:text-[6.75rem] lg:leading-[0.9]"
            data-motion-item>
            {{ __('Deploy to') }}<br>{{ __('your VPS.') }}
        </h1>

        <p class="mt-8 max-w-md text-pretty text-base leading-relaxed text-white/75 sm:mt-10 sm:text-lg"
           data-motion-item>
            {{ __('Connect the Linux VPS you already run. Ship the app, watch the server, and keep every log. The workload stays on your machine.') }}
        </p>

        <div class="mt-10 flex flex-wrap items-center gap-x-8 gap-y-4" data-motion-item>
            @auth
                <a href="{{ route('dashboard') }}"
                   class="inline-flex items-center bg-slate-50 px-6 py-3 text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
                    {{ __('Go to dashboard') }}
                </a>
            @else
                <a href="{{ route('register') }}"
                   class="inline-flex items-center bg-slate-50 px-6 py-3 text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
                    {{ __('Get started') }}
                </a>
            @endauth
            <a href="{{ route('docs') }}"
               class="text-sm text-white/80 underline-offset-4 transition-colors hover:text-white hover:underline">
                {{ __('Read the docs') }}
            </a>
        </div>
    </div>
</section>

{{-- One line, open --}}
<section class="border-t border-slate-800" data-motion-section>
    <div class="mx-auto w-full min-w-0 max-w-7xl px-5 py-24 sm:px-8 sm:py-36" data-motion-reveal>
        <p class="max-w-4xl text-pretty font-display text-3xl font-medium leading-[1.15] tracking-tight text-slate-50 sm:text-5xl lg:text-6xl lg:leading-[1.08]">
            {{ __('Connect it. Ship it. Watch the run and the machine.') }}
        </p>
    </div>
</section>

{{-- Capabilities as rows, not cards --}}
<section id="capabilities" data-motion-section>
    @php
        $rows = [
            [
                'title' => 'Connect',
                'desc'  => 'Any Linux VPS, over SSH. Keys only — no passwords stored. Test the connection before you ship.',
            ],
            [
                'title' => 'Deploy',
                'desc'  => 'GitHub, GitLab, or a zip. Your commands run in order on the server. A push can start the deploy, and a failure stops it.',
            ],
            [
                'title' => 'The run',
                'desc'  => 'Live output while it ships. Afterward, status, timing, and the full log stay with that deployment.',
            ],
            [
                'title' => 'The machine',
                'desc'  => 'CPU, memory, disk, and uptime. Alerts by email, Slack, or Discord. A public status page when you want one.',
            ],
            [
                'title' => 'The rest of the box',
                'desc'  => 'A browser terminal, files, Docker and services, and scheduled database backups — on the plans that include them.',
            ],
        ];
    @endphp

    @foreach ($rows as $i => $row)
        <div class="border-t border-slate-800" data-motion-reveal>
            <div class="mx-auto grid w-full min-w-0 max-w-7xl grid-cols-1 items-baseline gap-3 px-5 py-10 sm:grid-cols-12 sm:gap-8 sm:px-8 sm:py-14">
                <p class="m-0 font-mono text-xs text-slate-600 sm:col-span-1">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</p>
                <h2 class="m-0 min-w-0 font-display text-2xl font-medium tracking-tight text-slate-50 sm:col-span-4 sm:text-3xl">{{ __($row['title']) }}</h2>
                <p class="m-0 min-w-0 text-base leading-relaxed text-slate-400 sm:col-span-6 sm:col-start-7">{{ __($row['desc']) }}</p>
            </div>
        </div>
    @endforeach
</section>

{{-- Close --}}
<section id="start" class="relative isolate flex w-full min-w-0 min-h-[78svh] flex-col justify-end overflow-hidden border-t border-slate-800 bg-black" data-motion-section>
    <img src="{{ asset('marketing/close-bg.jpg') }}" alt=""
         class="pointer-events-none absolute inset-0 h-full w-full object-cover object-right">
    <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-black/90 via-black/55 to-black/20"></div>
    <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/80 via-transparent to-black/30"></div>
    <div class="relative mx-auto w-full min-w-0 max-w-7xl px-5 pb-20 pt-24 sm:px-8 sm:pb-28" data-motion-reveal>
        <h2 class="max-w-4xl font-display text-5xl font-medium leading-[0.95] tracking-tight text-white sm:text-7xl">
            {{ __('Your servers.') }}<br>{{ __('Your deploys.') }}
        </h2>
        <p class="mt-6 max-w-md text-base leading-relaxed text-white/75 sm:text-lg">
            {{ __('You keep the VPS. sshship ships the release, watches the box, and keeps the history.') }}
        </p>
        <div class="mt-10 flex flex-wrap items-center gap-x-8 gap-y-4">
            @auth
                <a href="{{ route('dashboard') }}"
                   class="inline-flex items-center bg-slate-50 px-6 py-3 text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
                    {{ __('Open dashboard') }}
                </a>
            @else
                <a href="{{ route('register') }}"
                   class="inline-flex items-center bg-slate-50 px-6 py-3 text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
                    {{ __('Create your account') }}
                </a>
            @endauth
            <a href="{{ route('features') }}"
               class="text-sm text-white/80 underline-offset-4 transition-colors hover:text-white hover:underline">
                {{ __('See features') }}
            </a>
        </div>
    </div>
</section>

@endsection
