@extends('layouts.marketing')

@section('title', 'Terms of Service')
@section('description', 'Terms of Service for sshship.')

@section('content')

{{-- Hero (matches docs) --}}
<section class="relative border-b border-slate-800 overflow-hidden" data-motion-hero>
    @include('partials.marketing-hero-backdrop', ['heroIntensity' => 'soft'])
    <div class="relative mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-12">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs mb-4" data-motion-item>
            <span class="font-medium text-slate-200">Terms of Service</span>
            <span class="text-slate-600" aria-hidden="true">·</span>
            <a href="{{ route('privacy') }}" class="text-slate-500 hover:text-slate-300 transition-colors">Privacy Policy</a>
        </div>
        <p class="text-xs font-semibold text-sky-400 uppercase tracking-widest mb-3" data-motion-item>Legal</p>
        <h1 class="font-display text-3xl sm:text-4xl font-bold text-slate-50 tracking-tight" data-motion-item>
            Terms of Service
        </h1>
        <p class="mt-3 text-slate-400 max-w-xl leading-relaxed" data-motion-item>
            Rules for using <strong class="text-slate-200">sshship</strong>, the control plane that deploys to servers you control.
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
            <nav class="space-y-0.5 text-sm" aria-label="Terms sections">
                @php
                    $toc = [
                        '#the-service' => 'The Service',
                        '#your-responsibilities' => 'Your responsibilities',
                        '#credentials-and-access' => 'Credentials & access',
                        '#acceptable-use' => 'Acceptable use',
                        '#logs-metrics-diagnostics' => 'Logs & metrics',
                        '#billing-and-paid-plans' => 'Billing & paid plans',
                        '#service-availability' => 'Service availability',
                        '#termination' => 'Termination',
                        '#disclaimers' => 'Disclaimers',
                        '#limitation-of-liability' => 'Limitation of liability',
                        '#governing-law' => 'Governing law',
                        '#terms-contact' => 'Contact',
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
                <p class="text-xs text-emerald-300 font-medium mb-1">Need help?</p>
                <p class="text-xs text-slate-400 mb-3 leading-relaxed">Open a support ticket or email us from the contact page.</p>
                <a href="{{ route('contact') }}"
                   class="block text-center rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-slate-950 hover:bg-emerald-400 transition-colors">
                    Contact
                </a>
            </div>
        </div>
    </aside>

    <article class="min-w-0 space-y-16 text-sm text-slate-300">

        <section id="the-service" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-400 text-xs font-bold">01</span>
                <h2 class="text-xl font-bold text-slate-50">The Service</h2>
            </div>
            <p class="leading-relaxed text-slate-400">
                These Terms of Service (“Terms”) govern your access to and use of sshship (the “Service”),
                operated by <strong class="text-slate-200">sshship</strong> (“we”, “us”, “our”).
                By creating an account or using the Service, you agree to these Terms.
            </p>
            <p class="leading-relaxed text-slate-400 mt-4">
                sshship is a control plane that helps you deploy and manage applications on servers you control.
                The Service can connect to your VPS/servers over SSH using credentials you provide and execute deployment
                steps (for example: pulling source code, building, and restarting services) on your infrastructure.
            </p>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="your-responsibilities" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-sky-500/15 text-sky-400 text-xs font-bold">02</span>
                <h2 class="text-xl font-bold text-slate-50">Your responsibilities</h2>
            </div>
            <ul class="space-y-3">
                <li class="flex gap-4 rounded-xl border border-slate-800 bg-slate-900/40 px-4 py-3">
                    <span class="flex-shrink-0 text-xs font-semibold text-emerald-400 w-36 mt-0.5">Ownership</span>
                    <p class="text-xs text-slate-400 leading-relaxed">You must own or have permission to administer any server you connect to sshship.</p>
                </li>
                <li class="flex gap-4 rounded-xl border border-slate-800 bg-slate-900/40 px-4 py-3">
                    <span class="flex-shrink-0 text-xs font-semibold text-sky-400 w-36 mt-0.5">Security</span>
                    <p class="text-xs text-slate-400 leading-relaxed">You are responsible for maintaining the security of your account and your servers (SSH keys, firewalling, OS patching, least privilege).</p>
                </li>
                <li class="flex gap-4 rounded-xl border border-slate-800 bg-slate-900/40 px-4 py-3">
                    <span class="flex-shrink-0 text-xs font-semibold text-violet-400 w-36 mt-0.5">Commands</span>
                    <p class="text-xs text-slate-400 leading-relaxed">You control the commands and configuration executed on your servers. You are responsible for reviewing them and ensuring they are safe and lawful.</p>
                </li>
            </ul>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="credentials-and-access" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-violet-500/15 text-violet-400 text-xs font-bold">03</span>
                <h2 class="text-xl font-bold text-slate-50">Credentials and access</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                You may store SSH private keys and other secrets in sshship so the Service can connect to your servers.
                We encrypt stored secrets at rest within the application, but no system is perfectly secure. You agree to
                use unique, least-privilege keys where possible and rotate credentials if you suspect compromise.
            </p>
            <div class="rounded-xl border border-violet-500/20 bg-violet-500/5 px-4 py-3 text-xs text-violet-200/90">
                <p class="leading-relaxed text-slate-400">
                    <strong class="text-violet-300">Remember:</strong> treat keys like production credentials. Rotate on suspicion of exposure.
                </p>
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="acceptable-use" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-amber-500/15 text-amber-400 text-xs font-bold">04</span>
                <h2 class="text-xl font-bold text-slate-50">Acceptable use</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-4">You agree not to use the Service to:</p>
            <ul class="list-disc list-inside space-y-2 text-slate-400 leading-relaxed">
                <li>Deploy or operate malware, botnets, unauthorized scanners, or abusive automation.</li>
                <li>Access systems or data you do not have permission to access.</li>
                <li>Violate applicable laws or third-party rights.</li>
                <li>Attempt to bypass authentication, rate limits, or security controls.</li>
            </ul>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="logs-metrics-diagnostics" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-rose-500/15 text-rose-400 text-xs font-bold">05</span>
                <h2 class="text-xl font-bold text-slate-50">Logs, metrics, and diagnostics</h2>
            </div>
            <p class="leading-relaxed text-slate-400">
                The Service may collect and display deployment logs and server metrics that are generated by running commands on your servers.
                These outputs may include information about your infrastructure and applications. You are responsible for ensuring you do not
                intentionally include secrets in logs. We may retain operational logs for debugging, security, and support.
            </p>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="billing-and-paid-plans" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-500/15 text-cyan-400 text-xs font-bold">06</span>
                <h2 class="text-xl font-bold text-slate-50">Billing and paid plans (if enabled)</h2>
            </div>
            <p class="leading-relaxed text-slate-400">
                If you purchase a paid plan, billing may be processed by a third-party payment processor (for example, Stripe).
                Pricing, taxes, renewals, and cancellation terms are shown at checkout and/or in your workspace settings.
            </p>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="service-availability" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-400 text-xs font-bold">07</span>
                <h2 class="text-xl font-bold text-slate-50">Service availability</h2>
            </div>
            <p class="leading-relaxed text-slate-400">
                We strive to keep sshship available, but the Service is provided on an “as is” and “as available” basis.
                Deployments may fail due to factors outside our control, including your server configuration, network connectivity,
                third-party providers, or upstream outages.
            </p>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="termination" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-sky-500/15 text-sky-400 text-xs font-bold">08</span>
                <h2 class="text-xl font-bold text-slate-50">Termination</h2>
            </div>
            <p class="leading-relaxed text-slate-400">
                You may stop using the Service at any time. We may suspend or terminate access if we reasonably believe you have violated
                these Terms, or to protect the Service, users, or third parties.
            </p>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="disclaimers" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-violet-500/15 text-violet-400 text-xs font-bold">09</span>
                <h2 class="text-xl font-bold text-slate-50">Disclaimers</h2>
            </div>
            <p class="leading-relaxed text-slate-400">
                We do not guarantee that deployments will be successful or that the Service will be uninterrupted or error-free.
                You assume all risks associated with changes made to your servers using the Service.
            </p>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="limitation-of-liability" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-amber-500/15 text-amber-400 text-xs font-bold">10</span>
                <h2 class="text-xl font-bold text-slate-50">Limitation of liability</h2>
            </div>
            <p class="leading-relaxed text-slate-400">
                To the maximum extent permitted by law, sshship will not be liable for indirect, incidental, special, consequential,
                or punitive damages, or any loss of profits, revenue, data, or goodwill arising from or related to your use of the Service.
            </p>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="governing-law" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-rose-500/15 text-rose-400 text-xs font-bold">11</span>
                <h2 class="text-xl font-bold text-slate-50">Governing law</h2>
            </div>
            <p class="leading-relaxed text-slate-400">
                These Terms are governed by the laws of <strong class="text-slate-200">Cameroon (Northwest Region)</strong>, without regard to conflict of laws principles.
            </p>
        </section>

        <div class="border-t border-slate-800/60"></div>

        <section id="terms-contact" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-500/15 text-cyan-400 text-xs font-bold">12</span>
                <h2 class="text-xl font-bold text-slate-50">Contact</h2>
            </div>
            <p class="leading-relaxed text-slate-400">
                Questions about these Terms can be sent to
                <a href="mailto:hello@sshship.cloud" class="text-emerald-400 font-medium hover:text-emerald-300">hello@sshship.cloud</a>.
            </p>
        </section>
    </article>
</div>
@endsection
