@extends('layouts.marketing')

@section('title', 'Features')
@section('description', 'Explore sshship: VPS monitoring and alerts, SSH deploys from Git or .zip, build pipelines, webhooks, Docker, status pages, and a hosted dashboard with full history.')

@section('content')

{{-- Hero --}}
<section class="relative border-b border-slate-800 overflow-hidden" data-motion-hero>
    @include('partials.marketing-hero-backdrop', ['heroIntensity' => 'soft'])
    <div class="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-14 sm:py-20 text-center">
        <h1 class="font-display text-3xl sm:text-5xl font-bold text-slate-50 tracking-tight" data-motion-item>
            Monitor your servers and deploy<br>
            <span class="text-emerald-400">from one product</span>
        </h1>
        <p class="mt-5 text-lg text-slate-400 max-w-2xl mx-auto" data-motion-item>
            Metrics, alerts, logs, and deploy automation in one dashboard.
            You bring the VPS; sshship helps you ship and keep an eye on health.
        </p>
    </div>
</section>

{{-- Full feature list --}}
<section class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-20" data-motion-section>
    <div class="grid md:grid-cols-2 gap-8">
        @php $sections = [
            [
                'heading' => 'Monitoring & alerts',
                'color'   => 'sky',
                'items'   => [
                    'Scheduled health checks for CPU, memory, and disk (plan-dependent)',
                    'Threshold alerts and optional log watches on higher plans',
                    'Notifications via email, Slack, or Discord',
                    'Docker and service views on supported plans; public status pages for uptime',
                ],
            ],
            [
                'heading' => 'Server management',
                'color'   => 'emerald',
                'items'   => [
                    'Add any Linux VPS with hostname, port, and SSH user',
                    'SSH keys only — stored securely for your account',
                    'One-click connection test from the dashboard',
                    'Multiple servers per account; send projects to the right host',
                ],
            ],
            [
                'heading' => 'Git deployments',
                'color'   => 'sky',
                'items'   => [
                    'Deploy from GitHub, GitLab, or any Git remote',
                    'Per-project deploy keys for private repos',
                    'Pick the branch per project',
                    'Re-deploys pull updates without starting from scratch',
                ],
            ],
            [
                'heading' => '.zip artifact deployments',
                'color'   => 'blue',
                'items'   => [
                    'Upload a .zip from the dashboard',
                    'Kept private to your account',
                    'Delivered securely to your VPS for release',
                    'Unpacked on the server before your build steps run',
                ],
            ],
            [
                'heading' => 'Build pipeline',
                'color'   => 'amber',
                'items'   => [
                    'Ordered shell commands per project',
                    'Commands run one after another on your server',
                    'A failing step stops the deploy immediately',
                    'Full logs kept for every deployment',
                ],
            ],
            [
                'heading' => 'Webhook triggers',
                'color'   => 'rose',
                'items'   => [
                    'Verified GitHub webhooks you configure once',
                    'Secret shown once — keep it in your repo settings',
                    'Push to your branch → deploy starts automatically',
                    'No manual click required for routine releases',
                ],
            ],
            [
                'heading' => 'Security',
                'color'   => 'cyan',
                'items'   => [
                    'SSH key-based access only — no passwords stored',
                    'Keys stay with your account and are used only for your deploys and SSH features',
                    'We connect out to your VPS — you do not open a special public deploy port for us',
                    'Upload deploys use short-lived, project-scoped download links',
                ],
            ],
        ]; @endphp

        @foreach ($sections as $section)
        <div class="rounded-xl border border-slate-800 bg-slate-900/60 p-6" data-motion-reveal>
            <h2 class="text-base font-semibold text-slate-100 mb-4 flex items-center gap-2">
                <span class="inline-block h-2 w-2 rounded-full
                    @if($section['color']==='emerald') bg-emerald-400
                    @elseif($section['color']==='sky')  bg-sky-400
                    @elseif($section['color']==='blue') bg-blue-400
                    @elseif($section['color']==='amber') bg-amber-400
                    @elseif($section['color']==='rose')  bg-rose-400
                    @elseif($section['color']==='indigo') bg-indigo-400
                    @else bg-cyan-400 @endif"></span>
                {{ $section['heading'] }}
            </h2>
            <ul class="space-y-2.5">
                @foreach ($section['items'] as $item)
                <li class="flex items-start gap-2.5 text-sm text-slate-400">
                    <span class="mt-0.5 flex-shrink-0 h-4 w-4 rounded-full bg-slate-800 text-slate-500 flex items-center justify-center text-[10px]">✓</span>
                    {{ $item }}
                </li>
                @endforeach
            </ul>
        </div>
        @endforeach
    </div>
</section>

{{-- CTA --}}
<section class="relative border-t border-slate-800 bg-slate-900/30 overflow-hidden" data-motion-section>
    <div class="pointer-events-none absolute inset-0 blue-sprinkle" aria-hidden="true"></div>
    <div class="relative mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-20 text-center" data-motion-reveal>
        <h2 class="text-2xl font-bold text-slate-50">Ready to monitor and deploy?</h2>
        <div class="mt-6 flex items-center justify-center gap-4">
            <a href="{{ route('register') }}"
               class="btn-primary">
                Get started free
            </a>
            <a href="{{ route('docs') }}"
               class="inline-flex items-center gap-2 rounded-xl border border-slate-700 px-6 py-3 text-sm font-semibold text-slate-200 hover:bg-slate-800 transition-colors">
                Read the docs
            </a>
        </div>
    </div>
</section>

@endsection
