@extends('layouts.marketing')

@section('title', 'Features')
@section('description', 'Explore sshship: VPS monitoring and alerts, SSH deploys from Git or .zip, build pipelines, webhooks, Docker, status pages, and a hosted dashboard with full history.')

@section('content')

<section class="relative isolate overflow-hidden border-b border-slate-800 bg-black" data-motion-hero>
    <img src="{{ asset('marketing/hero-bg.png') }}" alt=""
         class="pointer-events-none absolute inset-0 h-full w-full object-cover object-right">
    <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-black/90 via-black/55 to-black/20"></div>
    <div class="relative mx-auto max-w-7xl px-5 py-20 sm:px-8 sm:py-28">
        <h1 class="max-w-4xl font-display text-4xl font-medium leading-[1.05] tracking-tight text-white sm:text-6xl" data-motion-item>
            Monitor the server.<br>Ship the app.
        </h1>
        <p class="mt-6 max-w-xl text-base leading-relaxed text-white/75 sm:text-lg" data-motion-item>
            Metrics, alerts, logs, and deploys in one place. You bring the VPS.
        </p>
    </div>
</section>

<section data-motion-section>
    @php
        $sections = [
            [
                'heading' => 'Monitoring and alerts',
                'items'   => [
                    'Scheduled health checks for CPU, memory, and disk (plan-dependent)',
                    'Threshold alerts and optional log watches on higher plans',
                    'Notifications via email, Slack, or Discord',
                    'Docker and service views on supported plans; public status pages for uptime',
                ],
            ],
            [
                'heading' => 'Server management',
                'items'   => [
                    'Add any Linux VPS with hostname, port, and SSH user',
                    'SSH keys only — stored securely for your account',
                    'One-click connection test from the dashboard',
                    'Multiple servers per account; send projects to the right host',
                ],
            ],
            [
                'heading' => 'Git deployments',
                'items'   => [
                    'Deploy from GitHub, GitLab, or any Git remote',
                    'Per-project deploy keys for private repos',
                    'Pick the branch per project',
                    'Re-deploys pull updates without starting from scratch',
                ],
            ],
            [
                'heading' => '.zip deployments',
                'items'   => [
                    'Upload a .zip from the dashboard',
                    'Kept private to your account',
                    'Delivered securely to your VPS for release',
                    'Unpacked on the server before your build steps run',
                ],
            ],
            [
                'heading' => 'Build pipeline',
                'items'   => [
                    'Ordered shell commands per project',
                    'Commands run one after another on your server',
                    'A failing step stops the deploy immediately',
                    'Full logs kept for every deployment',
                ],
            ],
            [
                'heading' => 'Webhook triggers',
                'items'   => [
                    'Verified GitHub webhooks you configure once',
                    'Secret shown once — keep it in your repo settings',
                    'Push to your branch and the deploy starts',
                    'No manual click required for routine releases',
                ],
            ],
            [
                'heading' => 'Security',
                'items'   => [
                    'SSH key-based access only — no passwords stored',
                    'Keys stay with your account and are used only for your deploys and SSH features',
                    'We connect out to your VPS — you do not open a special public deploy port',
                    'Upload deploys use short-lived, project-scoped download links',
                ],
            ],
        ];
    @endphp

    @foreach ($sections as $section)
        <div class="border-b border-slate-800" data-motion-reveal>
            <div class="mx-auto grid max-w-7xl gap-6 px-5 py-12 sm:px-8 sm:py-16 lg:grid-cols-12">
                <h2 class="m-0 font-display text-2xl font-medium tracking-tight text-slate-50 lg:col-span-4 lg:text-3xl">{{ $section['heading'] }}</h2>
                <ul class="m-0 list-none space-y-3 p-0 lg:col-span-7 lg:col-start-6">
                    @foreach ($section['items'] as $item)
                        <li class="text-base leading-relaxed text-slate-400">{{ $item }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endforeach
</section>

<section class="border-b border-slate-800" data-motion-section>
    <div class="mx-auto max-w-7xl px-5 py-20 sm:px-8 sm:py-28" data-motion-reveal>
        <h2 class="m-0 max-w-3xl font-display text-4xl font-medium tracking-tight text-slate-50 sm:text-6xl">Ready when you are.</h2>
        <div class="mt-8 flex flex-wrap items-center gap-x-8 gap-y-4">
            <a href="{{ route('register') }}"
               class="inline-flex items-center bg-slate-50 px-6 py-3 text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
                Get started
            </a>
            <a href="{{ route('docs') }}"
               class="text-sm text-slate-300 underline-offset-4 hover:text-slate-50 hover:underline">
                Read the docs
            </a>
        </div>
    </div>
</section>

@endsection
