@extends('layouts.marketing')

@section('title', 'Privacy Policy')
@section('description', 'Privacy Policy for sshship.')

@section('content')

{{-- Hero (matches docs) --}}
<section class="relative border-b border-slate-800 overflow-hidden" data-motion-hero>
    @include('partials.marketing-hero-backdrop', ['heroIntensity' => 'soft'])
    <div class="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-12">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs mb-4" data-motion-item>
            <a href="{{ route('terms') }}" class="text-slate-500 hover:text-slate-300 transition-colors">Terms of Service</a>
            <span class="text-slate-600" aria-hidden="true">·</span>
            <span class="font-medium text-slate-200">Privacy Policy</span>
        </div>
        <p class="text-xs font-semibold text-sky-400 uppercase tracking-widest mb-3" data-motion-item>Legal</p>
        <h1 class="font-display text-3xl sm:text-4xl font-bold text-slate-50 tracking-tight" data-motion-item>
            Privacy Policy
        </h1>
        <p class="mt-3 text-slate-400 max-w-xl leading-relaxed" data-motion-item>
            How <strong class="text-slate-200">sshship</strong> collects, uses, and shares information when you use the Service.
        </p>
        <p class="mt-3 text-xs text-slate-500" data-motion-item>
            Last updated <time datetime="{{ date('Y-m-d') }}">{{ date('F j, Y') }}</time>
        </p>
    </div>
</section>

{{-- Two-column layout (matches docs) --}}
<div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-12 lg:grid lg:grid-cols-[240px_1fr] lg:gap-10">

    <aside class="hidden lg:block">
        <div class="sticky top-20">
            <p class="mb-3 text-[11px] font-semibold uppercase tracking-widest text-slate-500">On this page</p>
            <nav class="space-y-0.5 text-sm" aria-label="Privacy sections">
                @php
                    $toc = [
                        '#information-we-collect' => 'Information we collect',
                        '#how-we-use-information' => 'How we use information',
                        '#how-deployments-work' => 'How deployments work',
                        '#sharing-and-third-parties' => 'Sharing & third parties',
                        '#data-retention' => 'Data retention',
                        '#security' => 'Security',
                        '#your-choices' => 'Your choices',
                        '#international-transfers' => 'International transfers',
                        '#privacy-contact' => 'Contact',
                    ];
                @endphp
                @foreach ($toc as $href => $label)
                    <a href="{{ $href }}"
                       class="group flex items-center gap-2 rounded-lg px-3 py-1.5 text-slate-400 hover:bg-slate-800/60 hover:text-slate-100 transition-colors text-sm">
                        <span class="h-1 w-1 rounded-full bg-slate-700 group-hover:bg-emerald-500 transition-colors flex-shrink-0"></span>
                        {{ $label }}
                    </a>
                @endforeach
            </nav>

            <div class="mt-8 rounded-xl border border-emerald-500/20 bg-emerald-500/5 p-4">
                <p class="text-xs text-emerald-300 font-medium mb-1">Questions?</p>
                <p class="text-xs text-slate-400 mb-3 leading-relaxed">Reach us by email or from the contact page.</p>
                <a href="{{ route('contact') }}"
                   class="block text-center rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                    Contact
                </a>
            </div>
        </div>
    </aside>

    <article class="min-w-0 space-y-16 text-sm text-slate-300">

        <section id="information-we-collect" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-400 text-xs font-bold">01</span>
                <h2 class="text-xl font-bold text-slate-50">Information we collect</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-6">
                We collect information you provide directly, data needed to run deployments and monitoring on your servers, and operational metadata to operate the platform securely.
            </p>

            <p class="text-xs font-semibold text-slate-400 uppercase tracking-widest mb-3">Account information</p>
            <ul class="list-disc list-inside space-y-2 text-slate-400 leading-relaxed mb-6">
                <li>Name and email address</li>
                <li>Password (stored as a one-way hash)</li>
                <li>Authentication and security events (e.g., login timestamps, IP address)</li>
            </ul>

            <p class="text-xs font-semibold text-slate-400 uppercase tracking-widest mb-3">Server and project information you provide</p>
            <ul class="list-disc list-inside space-y-2 text-slate-400 leading-relaxed mb-6">
                <li>Server connection details (hostnames/IPs, ports, usernames)</li>
                <li>SSH keys and other secrets required to access your infrastructure (stored encrypted at rest)</li>
                <li>Repository URLs, deploy paths, and deployment configuration</li>
            </ul>

            <p class="text-xs font-semibold text-slate-400 uppercase tracking-widest mb-3">Operational data</p>
            <ul class="list-disc list-inside space-y-2 text-slate-400 leading-relaxed">
                <li>Deployment logs and status metadata</li>
                <li>Server metrics collected by executing commands on your servers (when enabled)</li>
                <li>Audit logs for security and account activity</li>
            </ul>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="how-we-use-information" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-sky-500/15 text-sky-400 text-xs font-bold">02</span>
                <h2 class="text-xl font-bold text-slate-50">How we use information</h2>
            </div>
            <ul class="list-disc list-inside space-y-2 text-slate-400 leading-relaxed">
                <li>To provide and operate the Service (deployments, health checks, file browsing, terminal access)</li>
                <li>To secure the Service, prevent abuse, and investigate incidents</li>
                <li>To provide support and troubleshoot issues you report</li>
                <li>To process billing and manage subscriptions if you enable paid plans</li>
            </ul>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="how-deployments-work" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-violet-500/15 text-violet-400 text-xs font-bold">03</span>
                <h2 class="text-xl font-bold text-slate-50">How deployments work (important)</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                sshship is designed so your workloads run on <strong class="text-slate-200">your infrastructure</strong>. The Service connects to your servers over SSH using the
                credentials you provide and runs your configured deployment steps. Outputs from those commands may be shown in the dashboard
                and stored as deployment logs. You should avoid printing secrets in logs.
            </p>
            <div class="rounded-xl border border-amber-500/20 bg-amber-500/5 px-4 py-3 text-xs text-amber-200/90">
                <p><strong class="font-semibold text-amber-300">Tip:</strong> Treat deploy logs like production output. Scrub or avoid echoing secrets.</p>
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="sharing-and-third-parties" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-amber-500/15 text-amber-400 text-xs font-bold">04</span>
                <h2 class="text-xl font-bold text-slate-50">Sharing and third parties</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-4">We may share information in limited cases:</p>
            <ul class="space-y-3">
                <li class="flex gap-4 rounded-xl border border-slate-800 bg-slate-900/40 px-4 py-3">
                    <span class="flex-shrink-0 text-xs font-semibold text-emerald-400 w-28 mt-0.5">Service providers</span>
                    <p class="text-xs text-slate-400 leading-relaxed">Hosting, email delivery, error monitoring, and payment processors (e.g. Stripe) as needed to operate the Service.</p>
                </li>
                <li class="flex gap-4 rounded-xl border border-slate-800 bg-slate-900/40 px-4 py-3">
                    <span class="flex-shrink-0 text-xs font-semibold text-sky-400 w-28 mt-0.5">Legal</span>
                    <p class="text-xs text-slate-400 leading-relaxed">To comply with lawful requests or protect rights, safety, and security.</p>
                </li>
                <li class="flex gap-4 rounded-xl border border-slate-800 bg-slate-900/40 px-4 py-3">
                    <span class="flex-shrink-0 text-xs font-semibold text-violet-400 w-28 mt-0.5">Business</span>
                    <p class="text-xs text-slate-400 leading-relaxed">In connection with a merger, acquisition, or asset sale (you will be notified where required).</p>
                </li>
            </ul>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="data-retention" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-rose-500/15 text-rose-400 text-xs font-bold">05</span>
                <h2 class="text-xl font-bold text-slate-50">Data retention</h2>
            </div>
            <p class="leading-relaxed text-slate-400">
                We retain information as long as necessary to provide the Service, comply with legal obligations, resolve disputes, and enforce our agreements.
                You may delete resources in the UI, which will remove them from the application subject to backups and operational retention.
            </p>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="security" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-500/15 text-cyan-400 text-xs font-bold">06</span>
                <h2 class="text-xl font-bold text-slate-50">Security</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                We use reasonable administrative, technical, and organizational measures to protect information, including encryption for stored secrets.
                No method of transmission or storage is 100% secure, and you use the Service at your own risk.
            </p>
            <div class="rounded-xl border border-sky-500/20 bg-sky-500/5 px-4 py-3 text-xs text-sky-200/90">
                <p class="leading-relaxed text-slate-400">
                    <strong class="text-sky-300">In short:</strong> we protect data in line with industry practice, but you should also use strong passwords, 2FA where available, and least-privilege SSH keys.
                </p>
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="your-choices" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-indigo-500/15 text-indigo-400 text-xs font-bold">07</span>
                <h2 class="text-xl font-bold text-slate-50">Your choices</h2>
            </div>
            <ul class="list-disc list-inside space-y-2 text-slate-400 leading-relaxed">
                <li>You can update your profile information in the dashboard.</li>
                <li>You can remove servers/projects and revoke SSH keys at any time.</li>
                <li>You can request access to or deletion of personal information by contacting us.</li>
            </ul>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="international-transfers" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-fuchsia-500/15 text-fuchsia-400 text-xs font-bold">08</span>
                <h2 class="text-xl font-bold text-slate-50">International transfers</h2>
            </div>
            <p class="leading-relaxed text-slate-400">
                If you access the Service from outside Cameroon, your information may be processed in the jurisdictions where our infrastructure or service providers operate.
            </p>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="privacy-contact" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-400 text-xs font-bold">09</span>
                <h2 class="text-xl font-bold text-slate-50">Contact</h2>
            </div>
            <p class="leading-relaxed text-slate-400">
                For privacy questions or requests, contact
                <a href="mailto:hello@sshship.cloud" class="text-emerald-400 font-medium hover:text-emerald-300">hello@sshship.cloud</a>.
            </p>
        </section>
    </article>
</div>
@endsection
