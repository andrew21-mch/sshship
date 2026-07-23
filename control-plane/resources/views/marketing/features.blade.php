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
            sshship is the control plane: metrics, alerts, logs, API, billing, and deploy automation.
            You bring the VPS; we collect health data and run pipelines over SSH, with full history in one place.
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
                    'Scheduled metrics collection over SSH (CPU, memory, disk, plan-dependent)',
                    'Threshold and windowed alert rules; optional log-pattern alerts (Pro+)',
                    'Notifications via email, Slack, and Discord webhook URLs',
                    'Docker/systemd-aware views on supported plans; status pages for public uptime',
                ],
            ],
            [
                'heading' => 'Server management',
                'color'   => 'emerald',
                'items'   => [
                    'Add any Linux VPS by hostname, port, and SSH user',
                    'SSH private keys encrypted at rest (AES-256 via Laravel encrypted cast)',
                    'One-click SSH connectivity test from the dashboard',
                    'Multiple servers per account, deploy different projects to different targets',
                ],
            ],
            [
                'heading' => 'Git deployments',
                'color'   => 'sky',
                'items'   => [
                    'Clone or pull from GitHub, GitLab, or any Git remote',
                    'Per-project SSH deploy keys, generated and stored encrypted',
                    'Branch selection per project',
                    'Automatic pull on re-deploy (no re-clone if repo already exists on VPS)',
                ],
            ],
            [
                'heading' => '.zip artifact deployments',
                'color'   => 'blue',
                'items'   => [
                    'Upload a .zip from the dashboard, max size configurable',
                    'Stored securely in sshship, not publicly accessible',
                    'Downloaded by Go executor via time-limited signed URL',
                    'Extracted on VPS before build commands run',
                ],
            ],
            [
                'heading' => 'Build pipeline',
                'color'   => 'amber',
                'items'   => [
                    'Define an ordered list of shell commands per project',
                    'Commands run sequentially under set -euo pipefail',
                    'Any failing command aborts the pipeline immediately',
                    'Full stdout/stderr captured and stored per deployment',
                ],
            ],
            [
                'heading' => 'Webhook triggers',
                'color'   => 'rose',
                'items'   => [
                    'GitHub-compatible HMAC-SHA256 webhook signature validation',
                    'Webhook secret stored encrypted, shown only once',
                    'Push to your branch → automatic deploy, no manual intervention',
                    'Webhook endpoint: POST /api/v1/projects/{id}/webhook',
                ],
            ],
            [
                'heading' => 'Security',
                'color'   => 'cyan',
                'items'   => [
                    'SSH key-based auth only, no passwords stored or transmitted',
                    'Server keys live encrypted in sshship and are used only for your account’s deploys and SSH features',
                    'Outbound SSH from our platform to your VPS, you do not open a public “deploy port” on your server for us',
                    'Signed URLs for .zip artifact download, short-lived, scoped to your project',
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
               class="inline-flex items-center gap-2 rounded-xl bg-emerald-500 px-6 py-3 text-sm font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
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
