@extends('layouts.marketing')

@section('title', 'Privacy Policy')
@section('description', 'Privacy Policy for StackPilot (Stack Pilot).')

@section('content')
<div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8 py-14">
    <div class="space-y-2">
        <h1 class="text-3xl font-bold tracking-tight">Privacy Policy</h1>
        <p class="text-sm text-slate-400">Last updated: {{ date('Y-m-d') }}</p>
    </div>

    <div class="prose prose-invert prose-slate mt-8 max-w-none">
        <p>
            This Privacy Policy explains how <strong>Stack Pilot</strong> (“we”, “us”, “our”) collects, uses, and shares information when you use
            StackPilot (the “Service”).
        </p>

        <h2>1. Information we collect</h2>
        <h3>Account information</h3>
        <ul>
            <li>Name and email address</li>
            <li>Password (stored as a one-way hash)</li>
            <li>Authentication and security events (e.g., login timestamps, IP address)</li>
        </ul>

        <h3>Server and project information you provide</h3>
        <ul>
            <li>Server connection details (hostnames/IPs, ports, usernames)</li>
            <li>SSH keys and other secrets required to access your infrastructure (stored encrypted at rest)</li>
            <li>Repository URLs, deploy paths, and deployment configuration</li>
        </ul>

        <h3>Operational data</h3>
        <ul>
            <li>Deployment logs and status metadata</li>
            <li>Server metrics collected by executing commands on your servers (when enabled)</li>
            <li>Audit logs for security and account activity</li>
        </ul>

        <h2>2. How we use information</h2>
        <ul>
            <li>To provide and operate the Service (deployments, health checks, file browsing, terminal access)</li>
            <li>To secure the Service, prevent abuse, and investigate incidents</li>
            <li>To provide support and troubleshoot issues you report</li>
            <li>To process billing and manage subscriptions if you enable paid plans</li>
        </ul>

        <h2>3. How deployments work (important)</h2>
        <p>
            StackPilot is designed so your workloads run on your infrastructure. The Service connects to your servers over SSH using the
            credentials you provide and runs your configured deployment steps. Outputs from those commands may be shown in the dashboard
            and stored as deployment logs. You should avoid printing secrets in logs.
        </p>

        <h2>4. Sharing and third parties</h2>
        <p>We may share information in limited cases:</p>
        <ul>
            <li><strong>Service providers</strong>: hosting, email delivery, error monitoring, and payment processors (e.g. Stripe) as needed to operate the Service.</li>
            <li><strong>Legal</strong>: to comply with lawful requests or protect rights, safety, and security.</li>
            <li><strong>Business operations</strong>: in connection with a merger, acquisition, or asset sale (you will be notified where required).</li>
        </ul>

        <h2>5. Data retention</h2>
        <p>
            We retain information as long as necessary to provide the Service, comply with legal obligations, resolve disputes, and enforce our agreements.
            You may delete resources in the UI, which will remove them from the application subject to backups and operational retention.
        </p>

        <h2>6. Security</h2>
        <p>
            We use reasonable administrative, technical, and organizational measures to protect information, including encryption for stored secrets.
            No method of transmission or storage is 100% secure, and you use the Service at your own risk.
        </p>

        <h2>7. Your choices</h2>
        <ul>
            <li>You can update your profile information in the dashboard.</li>
            <li>You can remove servers/projects and revoke SSH keys at any time.</li>
            <li>You can request access to or deletion of personal information by contacting us.</li>
        </ul>

        <h2>8. International transfers</h2>
        <p>
            If you access the Service from outside Cameroon, your information may be processed in the jurisdictions where our infrastructure or service providers operate.
        </p>

        <h2>9. Contact</h2>
        <p>
            For privacy questions or requests, contact <a href="mailto:support@stackpilot.dev">support@stackpilot.dev</a>.
        </p>
    </div>
</div>
@endsection

