@extends('layouts.marketing')

@section('title', 'Documentation – sshship')
@section('description', 'sshship documentation: connect your VPS, monitoring and alerts, deploy from Git or .zip, webhooks, environments, and automation.')

@section('content')

{{-- Docs hero --}}
<section class="border-b border-slate-800" data-motion-hero>
    <div class="mx-auto max-w-7xl px-5 py-16 sm:px-8 sm:py-24">
        <p class="m-0 text-sm text-slate-500" data-motion-item>Documentation</p>
        <h1 class="mt-4 max-w-4xl font-display text-4xl font-medium tracking-tight text-slate-50 sm:text-6xl" data-motion-item>
            Monitor and deploy in minutes
        </h1>
        <p class="mt-3 text-slate-400 max-w-xl" data-motion-item>
            Connect your VPS for metrics and alerts, point sshship at your Git repo or upload a
            <code class="text-slate-300 bg-slate-800 px-1 py-0.5 rounded text-xs">.zip</code>,
            and deploy with one click, or automatically on every push.
        </p>
    </div>
</section>

{{-- Two-column docs layout --}}
<div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-12 lg:grid lg:grid-cols-[240px_1fr] lg:gap-10">

    {{-- Sticky sidebar TOC --}}
    <aside class="hidden lg:block">
        <div class="sticky top-20">
            <p class="mb-3 text-[11px] font-semibold uppercase tracking-widest text-slate-500">On this page</p>
            <nav class="space-y-0.5 text-sm">
                @php
                    $toc = [
                        '#quickstart'    => 'Quick start',
                        '#ssh-key'       => 'SSH key setup',
                        '#servers'       => 'Servers',
                        '#projects'      => 'Projects',
                        '#git-deploy'    => 'Git deployments',
                        '#zip-deploy'    => '.zip deployments',
                        '#build-cmds'    => 'Build commands',
                        '#webhooks'      => 'Webhooks',
                        '#environments'  => 'Environments',
                        '#monitoring'    => 'Monitoring',
                        '#uptime'        => 'Uptime checks',
                        '#status-pages'  => 'Status pages',
                        '#cli'           => 'Command line',
                        '#api'           => 'REST API',
                        '#plans'         => 'Plan limits',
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

            <div class="mt-8 border-t border-slate-800 pt-6">
                <p class="text-sm text-slate-300">Ready to deploy?</p>
                <a href="{{ route('register') }}"
                   class="mt-3 inline-flex bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-950 hover:bg-slate-200">
                    Get started
                </a>
            </div>
        </div>
    </aside>

    {{-- Content --}}
    <article class="min-w-0 space-y-16 text-sm text-slate-300">

        {{-- Quick start --}}
        <section id="quickstart" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-400 text-xs font-bold">01</span>
                <h2 class="text-xl font-bold text-slate-50">Quick start</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-6">
                sshship is a <strong class="text-slate-200">hosted platform</strong>. You don’t install our app on your VPS.
                Sign up, add your server keys, and deploy. The product (dashboard, API, queue, billing) runs with us; your apps run on the servers you connect.
            </p>

            <ol class="space-y-5">
                @foreach([
                    ['Create an account',      'emerald', 'Sign up for an account. The Free plan gives you 1 server and 3 projects, no credit card required.'],
                    ['Add your VPS',           'sky',     'Go to Servers → Add server. Paste your SSH private key (PEM format). sshship encrypts it immediately and never logs it. Use Test SSH to verify connectivity.'],
                    ['Create a project',       'violet',  'Go to Projects → Create project. Choose a server, deploy path (e.g. /var/www/my-app), and deployment type (Git or .zip upload).'],
                    ['Set build commands',     'amber',   'Add the shell commands that prepare your app — npm install, composer install, etc. They run in order; a failure stops the deploy.'],
                    ['Deploy',                 'rose',    'Click Deploy now from the project page. Watch the live log stream as sshship clones your repo, runs your commands, and restarts your process.'],
                ] as $i => [$step, $color, $desc])
                <li class="flex items-start gap-4">
                    <span class="flex-shrink-0 h-7 w-7 rounded-full bg-{{ $color }}-500/15 border border-{{ $color }}-500/30 flex items-center justify-center text-[11px] font-bold text-{{ $color }}-400 mt-0.5">{{ $i + 1 }}</span>
                    <div>
                        <p class="text-sm font-semibold text-slate-200">{{ $step }}</p>
                        <p class="text-xs text-slate-400 mt-0.5 leading-relaxed">{{ $desc }}</p>
                    </div>
                </li>
                @endforeach
            </ol>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- SSH key setup --}}
        <section id="ssh-key" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-sky-500/15 text-sky-400 text-xs font-bold">02</span>
                <h2 class="text-xl font-bold text-slate-50">SSH key setup</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                sshship is the <strong class="text-slate-200">main platform</strong> you log into; your VPS is where the app runs.
                We connect using SSH key authentication only. No passwords.
                You use a key pair where the <strong class="text-slate-200">private key</strong> is saved in your sshship account
                and the <strong class="text-slate-200">public key</strong> is in <code class="text-slate-300 bg-slate-800 px-1 rounded">~/.ssh/authorized_keys</code> on your VPS.
            </p>

            <div class="rounded-xl border border-sky-500/20 bg-sky-500/5 px-4 py-3 text-xs text-sky-200/90 space-y-2 mb-5">
                <p class="font-semibold text-sky-300">What happens to my SSH keys?</p>
                <p class="text-slate-400 leading-relaxed">
                    They are stored <strong class="text-slate-200">encrypted at rest</strong> in sshship (per-account, isolated from other customers).
                    They are <strong class="text-slate-200">decrypted only inside our systems</strong> when you trigger a deploy, test SSH, terminal, metrics, or similar, then passed to our execution layer over a private channel to open an
                    <strong class="text-slate-200">outbound SSH session to your server’s IP</strong>.
                    They are <strong class="text-slate-200">not</strong> exposed in deploy logs, <strong class="text-slate-200">not</strong> reusable by other accounts, and you can rotate or delete them anytime from the dashboard.
                    This is the same trust model as any hosted CI/CD or server panel: the platform holds secrets so it can act on your infrastructure when you ask it to.
                </p>
            </div>

            <div class="space-y-5">
                <div>
                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-widest mb-3">Generate a new key pair (recommended)</p>
                    <div class="rounded-xl border border-slate-800 bg-slate-950 p-4 font-mono text-xs text-slate-200 leading-7 overflow-x-auto">
                        <p><span class="text-slate-500"># Run this on your local machine</span></p>
                        <p>ssh-keygen -t ed25519 -C "sshship-deploy" -f ~/.ssh/sshship_deploy</p>
                        <p>&nbsp;</p>
                        <p><span class="text-slate-500"># Copy the public key to your VPS</span></p>
                        <p>ssh-copy-id -i ~/.ssh/sshship_deploy.pub user@your-vps-ip</p>
                        <p>&nbsp;</p>
                        <p><span class="text-slate-500"># Print the private key to paste into sshship</span></p>
                        <p>cat ~/.ssh/sshship_deploy</p>
                    </div>
                </div>

                <div class="rounded-xl border border-amber-500/20 bg-amber-500/5 px-4 py-3 text-xs text-amber-300 space-y-1">
                    <p><strong class="font-semibold">Key requirements:</strong></p>
                    <ul class="list-disc list-inside space-y-0.5 text-amber-200/80">
                        <li>PEM format (starts with <code>-----BEGIN ... PRIVATE KEY-----</code>)</li>
                        <li>No passphrase. sshship cannot decrypt passphrase-protected keys</li>
                        <li>RSA, Ed25519, and ECDSA are all supported</li>
                    </ul>
                </div>

                <div>
                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-widest mb-3">Using an existing key</p>
                    <p class="text-xs text-slate-400 leading-relaxed">
                        If you already have a key on your server (e.g. the one you use to SSH in yourself), you can paste the same private key.
                        Just make sure its public counterpart is in <code class="text-slate-300 bg-slate-800 px-1 rounded">~/.ssh/authorized_keys</code>
                        for the user sshship will connect as.
                    </p>
                </div>
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- Servers --}}
        <section id="servers" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-violet-500/15 text-violet-400 text-xs font-bold">03</span>
                <h2 class="text-xl font-bold text-slate-50">Servers</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                A "server" is any Linux VPS you want to deploy to: Hetzner, DigitalOcean, Vultr, Contabo, or your own hardware.
                sshship connects via SSH to run your deployment pipeline.
            </p>
            <div class="space-y-2">
                @foreach([
                    ['Host',            'IP address or hostname of the VPS.'],
                    ['Port',            'SSH port. Defaults to 22.'],
                    ['SSH user',        'The remote user (e.g. deploy, ubuntu, root). Use a dedicated deploy user for best security.'],
                    ['SSH private key', 'Paste the full private key (OpenSSH / PEM). It is stored encrypted for your account and never logged.'],
                    ['Label',           'A friendly name shown in the dashboard. E.g. "Production EU", "Staging".'],
                ] as [$field, $desc])
                <div class="flex gap-6 border-b border-slate-800 py-4">
                    <code class="flex-shrink-0 text-xs text-violet-300 w-32 mt-0.5">{{ $field }}</code>
                    <p class="text-xs text-slate-400 leading-relaxed">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
            <div class="mt-4 rounded-xl border border-sky-500/20 bg-sky-500/5 px-4 py-3 text-xs text-sky-300">
                <strong class="font-semibold">Tip:</strong> Always use <em>Test SSH connection</em> after saving a server.
                If it fails, check that the public key is in <code>~/.ssh/authorized_keys</code> and the port is open.
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- Projects --}}
        <section id="projects" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-amber-500/15 text-amber-400 text-xs font-bold">04</span>
                <h2 class="text-xl font-bold text-slate-50">Projects</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                A project links a code source (Git repo or .zip) to a target server, a deploy path, and a build pipeline.
            </p>
            <div class="space-y-2">
                @foreach([
                    ['Name',            'A human-readable identifier.'],
                    ['Server',          'Which VPS to deploy to.'],
                    ['Deploy path',     'Absolute path on the VPS where code is placed, e.g. /var/www/my-app or /opt/apps/api.'],
                    ['Type',            'git or upload. Determines where code comes from.'],
                    ['Build commands',  'Shell commands run after code is prepared. See the Build commands section.'],
                    ['NGINX',           'Optional: let sshship write an NGINX vhost config and optionally obtain an SSL certificate via Certbot.'],
                    ['Process restart', 'Optional: a command to restart your app after deploy, e.g. systemctl restart my-app or pm2 restart all.'],
                ] as [$field, $desc])
                <div class="flex gap-6 border-b border-slate-800 py-4">
                    <code class="flex-shrink-0 text-xs text-amber-300 w-36 mt-0.5">{{ $field }}</code>
                    <p class="text-xs text-slate-400 leading-relaxed">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- Git deployments --}}
        <section id="git-deploy" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-cyan-500/15 text-cyan-400 text-xs font-bold">05</span>
                <h2 class="text-xl font-bold text-slate-50">Git deployments</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                Choose <strong class="text-slate-200">deployment type: git</strong>, provide a repository URL and branch.
                The first deploy clones the repo; subsequent deploys run <code class="text-slate-300 bg-slate-800 px-1 rounded">git pull</code>.
            </p>

            <div class="space-y-5">
                <div>
                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-widest mb-3">Repository URL format</p>
                    <div class="rounded-xl border border-slate-800 bg-slate-950 p-4 font-mono text-xs text-slate-300 leading-7">
                        <p><span class="text-slate-500"># SSH (recommended for private repos)</span></p>
                        <p>git@github.com:<span class="text-amber-300">your-org/your-repo</span>.git</p>
                        <p>&nbsp;</p>
                        <p><span class="text-slate-500"># HTTPS (works for public repos)</span></p>
                        <p>https://github.com/<span class="text-amber-300">your-org/your-repo</span>.git</p>
                    </div>
                </div>

                <div>
                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-widest mb-3">Private repos, SSH deploy key</p>
                    <p class="text-xs text-slate-400 leading-relaxed mb-3">
                        For private repositories, generate a separate key pair for the deploy key:
                    </p>
                    <div class="rounded-xl border border-slate-800 bg-slate-950 p-4 font-mono text-xs text-slate-200 leading-7 overflow-x-auto">
                        <p>ssh-keygen -t ed25519 -C "sshship-repo-deploy" -f ~/.ssh/repo_deploy -N ""</p>
                    </div>
                    <p class="mt-3 text-xs text-slate-400 leading-relaxed">
                        Paste the <strong class="text-slate-200">private key</strong> (<code class="text-slate-300 bg-slate-800 px-1 rounded">~/.ssh/repo_deploy</code>) into the
                        <em>SSH deploy key</em> field in sshship.<br>
                        Add the <strong class="text-slate-200">public key</strong> (<code class="text-slate-300 bg-slate-800 px-1 rounded">~/.ssh/repo_deploy.pub</code>) as a read-only
                        <a href="https://docs.github.com/en/authentication/connecting-to-github-with-ssh/managing-deploy-keys" class="text-emerald-400 hover:text-emerald-300" target="_blank">Deploy Key on GitHub</a>
                        or GitLab. The key is encrypted at rest and injected only at deploy time. Never logged.
                    </p>
                </div>
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- .zip deployments --}}
        <section id="zip-deploy" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-indigo-500/15 text-indigo-400 text-xs font-bold">06</span>
                <h2 class="text-xl font-bold text-slate-50">.zip deployments</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                Choose <strong class="text-slate-200">deployment type: upload</strong>.
                From the project page, upload a <code class="text-slate-300 bg-slate-800 px-1 py-0.5 rounded text-xs">.zip</code> of your built artefact.
                Useful for compiled binaries, pre-built frontends, or any workflow where you build locally or in CI.
            </p>
            <ol class="space-y-4">
                @foreach([
                    ['Upload',      'Drop or select your .zip from the project page. Max 100 MB.'],
                    ['Secure store','The archive is stored privately, not publicly accessible.'],
                    ['Deploy',      'Click Deploy now. sshship transfers the archive to your VPS and extracts it into the deploy path.'],
                    ['Build',       'Your build commands run as normal after extraction.'],
                ] as $i => [$step, $desc])
                <li class="flex items-start gap-3">
                    <span class="flex-shrink-0 h-6 w-6 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center text-[11px] font-semibold text-slate-400 mt-0.5">{{ $i + 1 }}</span>
                    <div>
                        <p class="text-sm font-medium text-slate-200">{{ $step }}</p>
                        <p class="text-xs text-slate-500 mt-0.5 leading-relaxed">{{ $desc }}</p>
                    </div>
                </li>
                @endforeach
            </ol>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- Build commands --}}
        <section id="build-cmds" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-rose-500/15 text-rose-400 text-xs font-bold">07</span>
                <h2 class="text-xl font-bold text-slate-50">Build commands</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                Each command runs in order inside your deploy path. One command per line.
                A non-zero exit code stops the pipeline and marks the deployment as failed.
            </p>

            <div class="space-y-5">
                @foreach([
                    ['Laravel / PHP', 'violet', "composer install --no-dev --optimize-autoloader\nphp artisan migrate --force\nphp artisan config:cache\nphp artisan route:cache\nphp artisan view:cache"],
                    ['Node.js / Next.js', 'sky', "npm ci\nnpm run build"],
                    ['Static HTML / plain site', 'emerald', "# No build needed. Files are served as-is\necho \"Deployed!\""],
                    ['Python / Django', 'amber', "pip install -r requirements.txt\npython manage.py migrate --noinput\npython manage.py collectstatic --noinput"],
                    ['Docker Compose (Starter+)', 'teal', "docker compose pull\ndocker compose up --build -d\ndocker compose exec app php artisan migrate --force"],
                ] as [$label, $color, $code])
                <div>
                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-widest mb-2">{{ $label }}</p>
                    <div class="rounded-xl border border-slate-800 bg-slate-950 p-4 font-mono text-xs text-slate-200 leading-7 overflow-x-auto whitespace-pre">{{ $code }}</div>
                </div>
                @endforeach
            </div>

            <div class="mt-5 rounded-xl border border-sky-500/20 bg-sky-500/5 px-4 py-3 text-xs text-sky-300">
                <strong class="font-semibold">Working directory:</strong>
                Commands run with your deploy path as the working directory.
                You do not need to <code>cd</code> into it.
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- Webhooks --}}
        <section id="webhooks" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-orange-500/15 text-orange-400 text-xs font-bold">08</span>
                <h2 class="text-xl font-bold text-slate-50">Webhooks</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                Git projects automatically get a webhook URL. Add it to GitHub or GitLab so every push to your branch
                triggers a deploy automatically. No manual action needed.
            </p>
            <div class="space-y-4">
                <div class="rounded-xl border border-slate-800 bg-slate-900/40 px-4 py-4 space-y-3 text-xs">
                    @foreach([
                        ['Payload URL',   'Shown on your project page. Looks like: https://your-domain.com/api/v1/webhooks/github/{project-id}'],
                        ['Content type',  'application/json'],
                        ['Secret',        'Shown once at project creation. Copy it immediately. Paste it into GitHub/GitLab so webhook deliveries can be verified.'],
                        ['Events',        'Just the Push event is needed.'],
                    ] as [$key, $val])
                    <div class="flex gap-4">
                        <span class="text-slate-500 w-28 flex-shrink-0">{{ $key }}</span>
                        <span class="text-slate-300">{{ $val }}</span>
                    </div>
                    @endforeach
                </div>
                <div class="rounded-xl border border-amber-500/20 bg-amber-500/5 px-4 py-3 text-xs text-amber-300">
                    <strong class="font-semibold">GitLab webhooks</strong> are available on the Starter plan and above.
                    GitHub webhooks are included on all plans.
                </div>
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- Environments --}}
        <section id="environments" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-teal-500/15 text-teal-400 text-xs font-bold">09</span>
                <h2 class="text-xl font-bold text-slate-50">Environments <span class="ml-2 text-[10px] font-bold uppercase tracking-wider rounded-full bg-emerald-500/20 text-emerald-300 px-2 py-0.5">Pro</span></h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                Environments let you maintain separate configurations for the same project. For example
                <strong class="text-slate-200">staging</strong> (deploy on every push) and
                <strong class="text-slate-200">production</strong> (deploy manually or on a release tag).
            </p>
            <div class="space-y-2">
                @foreach([
                    ['Branch',       'Each environment can track a different branch, e.g. main → production, develop → staging.'],
                    ['Server',       'Each environment deploys to a different server, or the same one at a different path.'],
                    ['Env variables','Each environment gets its own variables; on deploy we write them into your application’s environment file on the server before build commands run (many PHP frameworks use a .env file there, not sshship’s settings).'],
                    ['Deploy path',  'Different path per environment, e.g. /var/www/my-app-staging vs /var/www/my-app.'],
                ] as [$field, $desc])
                <div class="flex gap-6 border-b border-slate-800 py-4">
                    <code class="flex-shrink-0 text-xs text-teal-300 w-32 mt-0.5">{{ $field }}</code>
                    <p class="text-xs text-slate-400 leading-relaxed">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- Monitoring --}}
        <section id="monitoring" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-400 text-xs font-bold">10</span>
                <h2 class="text-xl font-bold text-slate-50">Monitoring</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                <strong class="text-slate-200">Starter</strong> is for shipping code and basic health: server metrics, threshold alerts, web SSH terminal, and log viewer.
                <strong class="text-slate-200">Pro</strong> adds Docker and systemd monitoring (containers, journals, live streams, log-pattern alerts) and related infra notifications.
                Free plan is focused on deployments.
            </p>

            <div class="space-y-2">
                @foreach([
                    ['Server metrics', 'CPU, RAM, disk, swap, load, plus I/O metrics (network RX/TX, disk read/write, CPU iowait/steal).'],
                    ['Alerts', 'Threshold and windowed alert rules. Alerts can notify via in-app + email + Slack/Discord.'],
                    ['Docker & systemd (Pro+)', 'Container and service lists, journal/logs, live streams, on the server page when your plan includes it.'],
                    ['Infra health notifications (Pro+)', 'Container and systemd failure digests are grouped per account email to reduce spam.'],
                ] as [$label, $desc])
                <div class="flex gap-6 border-b border-slate-800 py-4">
                    <code class="flex-shrink-0 text-xs text-emerald-300 w-44 mt-0.5">{{ $label }}</code>
                    <p class="text-xs text-slate-400 leading-relaxed">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- Uptime --}}
        <section id="uptime" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-sky-500/15 text-sky-400 text-xs font-bold">11</span>
                <h2 class="text-xl font-bold text-slate-50">Uptime checks</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                Uptime checks continuously test your endpoints (HTTP) or ports (TCP) and record results over time.
                Incidents are opened when checks fail and resolved when they recover.
            </p>

            <div class="space-y-2">
                @foreach([
                    ['Create checks', 'Dashboard → Uptime → Create. Choose HTTP (URL + expected status) or TCP (host + port).'],
                    ['History + incidents', 'Each check has an incident list and a recent checks table.'],
                    ['Graphs', 'The check detail page includes a 24-hour status history bar and an average latency chart.'],
                    ['Pagination', 'The results table on /uptime/{id} is paginated so you can browse older results.'],
                ] as [$label, $desc])
                <div class="flex gap-6 border-b border-slate-800 py-4">
                    <code class="flex-shrink-0 text-xs text-sky-300 w-44 mt-0.5">{{ $label }}</code>
                    <p class="text-xs text-slate-400 leading-relaxed">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- Status pages --}}
        <section id="status-pages" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-violet-500/15 text-violet-400 text-xs font-bold">12</span>
                <h2 class="text-xl font-bold text-slate-50">Status pages <span class="ml-2 text-[10px] font-bold uppercase tracking-wider rounded-full bg-emerald-500/20 text-emerald-300 px-2 py-0.5">Pro</span></h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                Status pages let you publish selected uptime checks on a clean, shareable page.
                Creating and managing status pages is available on the <strong class="text-slate-200">Pro plan</strong> and above.
            </p>

            <div class="space-y-2">
                @foreach([
                    ['Manage pages', 'Dashboard → Uptime → Public status. Create a page, select checks, and choose public/private visibility.'],
                    ['Public URL', 'Public pages are available at /status/{slug}. Private pages require a token query parameter.'],
                    ['What users see', 'Overall status, per-service status, SLO (7/30/90 days), recent incidents, and a 24h history sparkline per service.'],
                ] as [$label, $desc])
                <div class="flex gap-6 border-b border-slate-800 py-4">
                    <code class="flex-shrink-0 text-xs text-violet-300 w-44 mt-0.5">{{ $label }}</code>
                    <p class="text-xs text-slate-400 leading-relaxed">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- Command line --}}
        <section id="cli" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-400 text-xs font-bold">13</span>
                <h2 class="text-xl font-bold text-slate-50">Command line</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                <code class="text-slate-300 bg-slate-800 px-1 py-0.5 rounded text-xs">ship</code>
                is the terminal client. It installs on your computer and talks to your sshship account.
                You still need an API token from <strong class="text-slate-200">Settings → API tokens</strong> (Starter and above).
            </p>
            <div class="rounded-xl border border-slate-800 bg-slate-950 p-4 font-mono text-xs text-slate-300 leading-7 overflow-x-auto mb-5">
                <p><span class="text-slate-500"># macOS and Linux</span></p>
                <p>curl -fsSL https://sshship.cloud/install.sh | sh</p>
                <p class="mt-3"><span class="text-slate-500"># Windows PowerShell</span></p>
                <p>irm https://sshship.cloud/install.ps1 | iex</p>
                <p class="mt-3">ship login</p>
                <p>ship servers</p>
                <p>ship deploy app</p>
            </div>
            <p class="leading-relaxed text-slate-400">
                The installer puts <code class="text-slate-300 bg-slate-800 px-1 py-0.5 rounded text-xs">ship</code>
                in <code class="text-slate-300 bg-slate-800 px-1 py-0.5 rounded text-xs">~/.local/bin</code>.
                A self-hosted control plane uses the same binary: <code class="text-slate-300 bg-slate-800 px-1 py-0.5 rounded text-xs">ship login --host https://your-domain</code>.
            </p>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- REST API --}}
        <section id="api" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-pink-500/15 text-pink-400 text-xs font-bold">14</span>
                <h2 class="text-xl font-bold text-slate-50">REST API</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                All dashboard operations are available via REST API at
                <code class="text-slate-300 bg-slate-800 px-1 py-0.5 rounded text-xs">https://your-domain.com/api/v1/*</code>.
                Create an API token from <strong class="text-slate-200">Settings → API Tokens</strong> and pass it as a Bearer token.
                API tokens are available on the <strong class="text-slate-200">Starter plan</strong> and above.
            </p>
            <div class="rounded-xl border border-slate-800 bg-slate-950 p-4 font-mono text-xs text-slate-300 leading-7 overflow-x-auto mb-5">
                <p><span class="text-slate-500"># Trigger a deployment from CI</span></p>
                <p>curl -X POST https://your-domain.com/api/v1/projects/<span class="text-amber-300">{project-id}</span>/deployments \</p>
                <p>  -H "Authorization: Bearer <span class="text-amber-300">sp_your_token_here</span>" \</p>
                <p>  -H "Content-Type: application/json"</p>
            </div>
            <div class="overflow-x-auto rounded-xl border border-slate-800">
                <table class="w-full text-xs">
                    <thead class="border-b border-slate-800">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold text-slate-400 bg-slate-900/60">Endpoint</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-400 bg-slate-900/60">Description</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800 bg-slate-950/40">
                        @foreach([
                            ['GET    /api/v1/servers',                               'List your servers'],
                            ['POST   /api/v1/servers',                               'Add a server'],
                            ['POST   /api/v1/servers/{id}/test-ssh',                 'Test SSH connectivity'],
                            ['GET    /api/v1/projects',                              'List projects'],
                            ['POST   /api/v1/projects',                              'Create a project'],
                            ['PUT    /api/v1/projects/{id}',                         'Update a project'],
                            ['DELETE /api/v1/projects/{id}',                         'Delete a project'],
                            ['POST   /api/v1/projects/{id}/deployments',             'Trigger a deployment'],
                            ['GET    /api/v1/projects/{id}/deployments',             'List deployments'],
                            ['GET    /api/v1/projects/{id}/deployments/{deployId}',  'Get deployment + logs'],
                            ['POST   /api/v1/webhooks/github/{id}',                  'GitHub push webhook'],
                        ] as [$endpoint, $desc])
                        <tr>
                            <td class="px-4 py-3"><code class="text-sky-300 whitespace-nowrap">{{ $endpoint }}</code></td>
                            <td class="px-4 py-3 text-slate-400">{{ $desc }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <div class="border-t border-slate-800/60"></div>

        {{-- Plan limits --}}
        <section id="plans" class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-5">
                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-slate-700 text-slate-300 text-xs font-bold">15</span>
                <h2 class="text-xl font-bold text-slate-50">Plan limits</h2>
            </div>
            <p class="leading-relaxed text-slate-400 mb-5">
                All plans include Git and .zip deployments, NGINX, SSL, and environment variables.
                Higher plans unlock more servers and advanced features.
            </p>
            <div class="overflow-x-auto rounded-xl border border-slate-800">
                <table class="w-full text-xs">
                    <thead class="border-b border-slate-800">
                        <tr>
                            <th class="px-4 py-3 text-left font-medium text-slate-400 bg-slate-900/60 w-1/3">Feature</th>
                            @foreach(['Free', 'Starter', 'Pro', 'Business'] as $plan)
                                <th class="px-4 py-3 text-center font-semibold bg-slate-900/60 {{ $plan === 'Pro' ? 'text-emerald-400' : 'text-slate-300' }}">{{ $plan }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60 bg-slate-950/30">
                        @php
                        $rows = [
                            ['Servers',                 '1',     '5',     '∞',     '∞'],
                            ['Projects',                '3',     '∞',     '∞',     '∞'],
                            ['Deployments / month',     '50',    '∞',     '∞',     '∞'],
                            ['Docker Compose',          false,   true,    true,    true],
                            ['Server metrics & alerts', false,   true,    true,    true],
                            ['Docker & systemd monitoring', false, false, true,    true],
                            ['Web SSH terminal',        false,   true,    true,    true],
                            ['Remote file browser',     false,   false,   true,    true],
                            ['Deployment rollback',     false,   true,    true,    true],
                            ['API tokens',              false,   true,    true,    true],
                            ['GitLab webhooks',         false,   true,    true,    true],
                            ['Cron job manager',        false,   true,    true,    true],
                            ['Teams & roles',           false,   false,   true,    true],
                            ['Multi-server deploy',     false,   false,   true,    true],
                            ['Status pages',            false,   false,   true,    true],
                            ['NGINX load balancing',    false,   false,   true,    true],
                            ['Environments',            false,   false,   true,    true],
                            ['Database backups',        false,   false,   true,    true],
                            ['Audit log',               false,   false,   true,    true],
                            ['Audit log export',        false,   false,   false,   true],
                        ];
                        @endphp
                        @foreach ($rows as [$label, $free, $starter, $pro, $biz])
                        <tr class="hover:bg-slate-800/20 transition-colors">
                            <td class="px-4 py-2.5 text-slate-400">{{ $label }}</td>
                            @foreach([$free, $starter, $pro, $biz] as $val)
                            <td class="px-4 py-2.5 text-center">
                                @if ($val === true)
                                    <svg class="h-3.5 w-3.5 text-emerald-400 mx-auto" viewBox="0 0 16 16" fill="currentColor"><path d="M12.207 4.793a1 1 0 010 1.414l-5 5a1 1 0 01-1.414 0l-2-2a1 1 0 011.414-1.414L6.5 9.086l4.293-4.293a1 1 0 011.414 0z"/></svg>
                                @elseif ($val === false)
                                    <svg class="h-3.5 w-3.5 text-slate-700 mx-auto" viewBox="0 0 16 16" fill="currentColor"><path d="M3.72 3.72a.75.75 0 011.06 0L8 6.94l3.22-3.22a.75.75 0 111.06 1.06L9.06 8l3.22 3.22a.75.75 0 11-1.06 1.06L8 9.06l-3.22 3.22a.75.75 0 01-1.06-1.06L6.94 8 3.72 4.78a.75.75 0 010-1.06z"/></svg>
                                @else
                                    <span class="text-slate-300 text-xs font-medium">{{ $val }}</span>
                                @endif
                            </td>
                            @endforeach
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-4 text-xs text-slate-500 text-center">
                <a href="{{ route('pricing') }}" class="text-emerald-400 hover:text-emerald-300 transition-colors">See full pricing →</a>
            </p>
        </section>

    </article>
</div>

@endsection
