@extends('layouts.marketing')

@section('title', 'Documentation')
@section('description', 'sshship documentation: connect your VPS, monitoring and alerts, deploy from Git or .zip, webhooks, environments, and automation.')

@section('content')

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
        '#previews'      => 'PR previews',
        '#monitoring'    => 'Monitoring',
        '#uptime'        => 'Uptime checks',
        '#status-pages'  => 'Status pages',
        '#cli'           => 'Command line',
        '#api'           => 'REST API',
        '#plans'         => 'Plan limits',
    ];
@endphp

<section class="relative isolate overflow-hidden border-b border-slate-800 bg-black" data-motion-hero>
    <img src="{{ asset('marketing/hero-bg.png') }}" alt=""
         class="pointer-events-none absolute inset-0 h-full w-full object-cover object-right">
    <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-black/90 via-black/55 to-black/20"></div>
    <div class="relative mx-auto max-w-7xl px-5 py-20 sm:px-8 sm:py-28">
        <h1 class="max-w-4xl font-display text-4xl font-medium leading-[1.05] tracking-tight text-white sm:text-6xl" data-motion-item>
            Monitor and deploy<br>in minutes.
        </h1>
        <p class="mt-6 max-w-xl text-base leading-relaxed text-white sm:text-lg" data-motion-item>
            Connect your VPS, point sshship at a Git repo or a .zip, and ship with one click or on every push.
        </p>
    </div>
</section>

<nav class="border-b border-slate-800 lg:hidden" aria-label="On this page">
    <div class="mx-auto flex max-w-7xl gap-x-6 gap-y-2 overflow-x-auto px-5 py-4 text-sm text-slate-400 sm:px-8">
        @foreach ($toc as $href => $label)
            <a href="{{ $href }}" class="shrink-0 hover:text-slate-50">{{ $label }}</a>
        @endforeach
    </div>
</nav>

<div class="mx-auto max-w-7xl px-5 sm:px-8 lg:grid lg:grid-cols-[220px_minmax(0,1fr)] lg:gap-16">

    <aside class="hidden lg:block">
        <div class="sticky top-20 py-10">
            <p class="m-0 text-[11px] uppercase tracking-widest text-slate-500">On this page</p>
            <nav class="mt-4 border-t border-slate-800">
                @foreach ($toc as $href => $label)
                    <a href="{{ $href }}"
                       class="block border-b border-slate-800 py-2.5 text-sm text-slate-400 transition-colors hover:text-slate-50">
                        {{ $label }}
                    </a>
                @endforeach
            </nav>
            <a href="{{ route('register') }}"
               class="mt-8 inline-flex bg-slate-50 px-4 py-2 text-sm font-medium text-slate-950 transition-colors hover:bg-slate-200">
                Get started
            </a>
        </div>
    </aside>

    <article class="min-w-0 py-4 lg:py-6">

        <section id="quickstart" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">01</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">Quick start</h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                sshship is a hosted platform. You don’t install our app on your VPS.
                Sign up, add your server keys, and deploy. The dashboard, API, queue, and billing run with us. Your apps run on the servers you connect.
            </p>
            <ol class="m-0 mt-10 list-none border-t border-slate-800 p-0">
                @foreach([
                    ['Create an account', 'Sign up. The Free plan gives you 1 server and 3 projects. No credit card.'],
                    ['Add your VPS', 'Go to Servers, then Add server. Paste your SSH private key in PEM format. sshship encrypts it immediately and never logs it. Use Test SSH to verify connectivity.'],
                    ['Create a project', 'Go to Projects, then Create project. Choose a server, a deploy path such as /var/www/my-app, and a deployment type: Git or .zip upload.'],
                    ['Set build commands', 'Add the shell commands that prepare your app, such as npm install or composer install. They run in order. A failure stops the deploy.'],
                    ['Deploy', 'Click Deploy now on the project page. Watch the live log as sshship clones your repo, runs your commands, and restarts your process.'],
                ] as $i => [$step, $desc])
                <li class="grid grid-cols-[2.5rem_minmax(0,1fr)] gap-4 border-b border-slate-800 py-5">
                    <span class="font-display text-slate-500">{{ $i + 1 }}</span>
                    <div class="min-w-0">
                        <p class="m-0 text-base text-slate-50">{{ $step }}</p>
                        <p class="mt-1 text-sm leading-relaxed text-slate-400">{{ $desc }}</p>
                    </div>
                </li>
                @endforeach
            </ol>
        </section>

        <section id="ssh-key" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">02</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">SSH key setup</h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                sshship is the platform you log into. Your VPS is where the app runs.
                We connect with SSH keys only. No passwords.
                The private key is saved in your sshship account.
                The public key goes in <span class="font-mono text-[0.92em] text-slate-200">~/.ssh/authorized_keys</span> on your VPS.
            </p>

            <div class="mt-8 border border-slate-800 px-5 py-5">
                <p class="m-0 text-[11px] uppercase tracking-widest text-slate-500">What happens to my SSH keys</p>
                <p class="mt-3 text-sm leading-relaxed text-slate-400">
                    They are stored encrypted at rest, isolated from other accounts.
                    They are decrypted only inside our systems when you trigger a deploy, test SSH, open a terminal, collect metrics, or run a similar action, then passed to the execution layer over a private channel to open an outbound SSH session to your server’s IP.
                    They are not written into deploy logs, they are not reusable by other accounts, and you can rotate or delete them from the dashboard.
                    This is the same trust model as any hosted CI/CD or server panel: the platform holds secrets so it can act on your infrastructure when you ask it to.
                </p>
            </div>

            <p class="mb-3 mt-10 text-[11px] uppercase tracking-widest text-slate-500">Generate a new key pair</p>
            <x-docs-snippet>
                <p><span class="text-slate-500"># Run this on your local machine</span></p>
                <p>ssh-keygen -t ed25519 -C "sshship-deploy" -f ~/.ssh/sshship_deploy</p>
                <p>&nbsp;</p>
                <p><span class="text-slate-500"># Copy the public key to your VPS</span></p>
                <p>ssh-copy-id -i ~/.ssh/sshship_deploy.pub user@your-vps-ip</p>
                <p>&nbsp;</p>
                <p><span class="text-slate-500"># Print the private key to paste into sshship</span></p>
                <p>cat ~/.ssh/sshship_deploy</p>
            </x-docs-snippet>

            <div class="mt-6 border border-slate-800 px-5 py-5">
                <p class="m-0 text-[11px] uppercase tracking-widest text-slate-500">Key requirements</p>
                <ul class="m-0 mt-3 list-none space-y-2 p-0 text-sm text-slate-400">
                    <li>PEM format, starting with <span class="font-mono text-[0.92em] text-slate-200">-----BEGIN ... PRIVATE KEY-----</span></li>
                    <li>No passphrase. sshship cannot decrypt a passphrase-protected key.</li>
                    <li>RSA, Ed25519, and ECDSA are supported.</li>
                </ul>
            </div>

            <p class="mb-3 mt-10 text-[11px] uppercase tracking-widest text-slate-500">Using an existing key</p>
            <p class="max-w-2xl text-sm leading-relaxed text-slate-400">
                If you already have a key on your server, you can paste that same private key.
                Its public counterpart must be in <span class="font-mono text-[0.92em] text-slate-200">~/.ssh/authorized_keys</span>
                for the user sshship will connect as.
            </p>
        </section>

        <section id="servers" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">03</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">Servers</h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                A server is any Linux VPS you want to deploy to: Hetzner, DigitalOcean, Vultr, Contabo, or your own hardware.
                sshship connects over SSH and runs the deployment there.
            </p>
            <div class="mt-8 border-t border-slate-800">
                @foreach([
                    ['Host', 'IP address or hostname of the VPS.'],
                    ['Port', 'SSH port. Defaults to 22.'],
                    ['SSH user', 'The remote user, such as deploy, ubuntu, or root. A dedicated deploy user is the safer choice.'],
                    ['SSH private key', 'Paste the full private key in OpenSSH or PEM form. It is stored encrypted for your account and never logged.'],
                    ['Label', 'A name shown in the dashboard, such as Production EU or Staging.'],
                ] as [$field, $desc])
                <div class="grid gap-1 border-b border-slate-800 py-4 sm:grid-cols-[10rem_minmax(0,1fr)] sm:gap-8">
                    <p class="m-0 text-sm text-slate-50">{{ $field }}</p>
                    <p class="m-0 text-sm leading-relaxed text-slate-400">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
            <p class="mt-6 text-sm leading-relaxed text-slate-400">
                Use Test SSH connection after saving a server.
                If it fails, check that the public key is in <span class="font-mono text-[0.92em] text-slate-200">~/.ssh/authorized_keys</span> and that the port is open.
            </p>
        </section>

        <section id="projects" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">04</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">Projects</h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                A project links a code source, a Git repo or a .zip, to a target server, a deploy path, and a build pipeline.
            </p>
            <div class="mt-8 border-t border-slate-800">
                @foreach([
                    ['Name', 'A human-readable identifier.'],
                    ['Server', 'Which VPS to deploy to.'],
                    ['Deploy path', 'Absolute path on the VPS where code is placed, such as /var/www/my-app or /opt/apps/api.'],
                    ['Type', 'git or upload. This is where the code comes from.'],
                    ['Build commands', 'Shell commands run after the code is prepared. See Build commands.'],
                    ['NGINX', 'Optional. sshship can write an NGINX vhost and obtain an SSL certificate with Certbot.'],
                    ['Process restart', 'Optional command to restart your app after deploy, such as systemctl restart my-app or pm2 restart all.'],
                ] as [$field, $desc])
                <div class="grid gap-1 border-b border-slate-800 py-4 sm:grid-cols-[10rem_minmax(0,1fr)] sm:gap-8">
                    <p class="m-0 text-sm text-slate-50">{{ $field }}</p>
                    <p class="m-0 text-sm leading-relaxed text-slate-400">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
        </section>

        <section id="git-deploy" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">05</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">Git deployments</h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                Choose deployment type git, then give a repository URL and a branch.
                The first deploy clones the repo. Later deploys run <span class="font-mono text-[0.92em] text-slate-200">git pull</span>.
            </p>

            <p class="mb-3 mt-10 text-[11px] uppercase tracking-widest text-slate-500">Repository URL</p>
            <x-docs-snippet>
                <p><span class="text-slate-500"># SSH, recommended for private repos</span></p>
                <p>git@github.com:your-org/your-repo.git</p>
                <p>&nbsp;</p>
                <p><span class="text-slate-500"># HTTPS, works for public repos</span></p>
                <p>https://github.com/your-org/your-repo.git</p>
            </x-docs-snippet>

            <p class="mb-3 mt-10 text-[11px] uppercase tracking-widest text-slate-500">Private repos</p>
            <p class="mb-3 max-w-2xl text-sm leading-relaxed text-slate-400">
                Generate a separate key pair for the deploy key.
            </p>
            <x-docs-snippet>
                <p>ssh-keygen -t ed25519 -C "sshship-repo-deploy" -f ~/.ssh/repo_deploy -N ""</p>
            </x-docs-snippet>
            <p class="mt-4 max-w-2xl text-sm leading-relaxed text-slate-400">
                Paste the private key, <span class="font-mono text-[0.92em] text-slate-200">~/.ssh/repo_deploy</span>, into the SSH deploy key field.
                Add the public key, <span class="font-mono text-[0.92em] text-slate-200">~/.ssh/repo_deploy.pub</span>, as a read-only
                <a href="https://docs.github.com/en/authentication/connecting-to-github-with-ssh/managing-deploy-keys" class="text-slate-50 underline decoration-slate-600 underline-offset-4 hover:decoration-slate-50" target="_blank" rel="noreferrer">deploy key on GitHub</a>
                or GitLab. The key is encrypted at rest and injected only at deploy time. It is never logged.
            </p>
        </section>

        <section id="zip-deploy" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">06</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">.zip deployments</h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                Choose deployment type upload.
                From the project page, upload a .zip of your built artefact.
                Useful for compiled binaries, pre-built frontends, or any workflow where you build locally or in CI.
            </p>
            <ol class="m-0 mt-8 list-none border-t border-slate-800 p-0">
                @foreach([
                    ['Upload', 'Drop or select your .zip from the project page. Max 100 MB.'],
                    ['Secure store', 'The archive is stored privately and is not publicly accessible.'],
                    ['Deploy', 'Click Deploy now. sshship transfers the archive to your VPS and extracts it into the deploy path.'],
                    ['Build', 'Your build commands run as usual after extraction.'],
                ] as $i => [$step, $desc])
                <li class="grid grid-cols-[2.5rem_minmax(0,1fr)] gap-4 border-b border-slate-800 py-5">
                    <span class="font-display text-slate-500">{{ $i + 1 }}</span>
                    <div class="min-w-0">
                        <p class="m-0 text-base text-slate-50">{{ $step }}</p>
                        <p class="mt-1 text-sm leading-relaxed text-slate-400">{{ $desc }}</p>
                    </div>
                </li>
                @endforeach
            </ol>
        </section>

        <section id="build-cmds" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">07</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">Build commands</h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                Each command runs in order inside your deploy path. One command per line.
                A non-zero exit code stops the pipeline and marks the deployment as failed.
                Commands already run in the deploy path, so you do not need to <span class="font-mono text-[0.92em] text-slate-200">cd</span> into it.
            </p>
            <div class="mt-10 space-y-8">
                @foreach([
                    ['Laravel / PHP', "composer install --no-dev --optimize-autoloader\nphp artisan migrate --force\nphp artisan config:cache\nphp artisan route:cache\nphp artisan view:cache"],
                    ['Node.js / Next.js', "npm ci\nnpm run build"],
                    ['Static HTML', "# No build needed. Files are served as-is\necho \"Deployed!\""],
                    ['Python / Django', "pip install -r requirements.txt\npython manage.py migrate --noinput\npython manage.py collectstatic --noinput"],
                    ['Docker Compose', "docker compose pull\ndocker compose up --build -d\ndocker compose exec app php artisan migrate --force"],
                ] as [$label, $code])
                <div>
                    <p class="mb-3 text-[11px] uppercase tracking-widest text-slate-500">{{ $label }}</p>
                    <x-docs-snippet body-class="whitespace-pre">{{ $code }}</x-docs-snippet>
                </div>
                @endforeach
            </div>
            <p class="mt-6 text-sm text-slate-500">Docker Compose deploys are on Starter and above.</p>
        </section>

        <section id="webhooks" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">08</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">Webhooks</h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                Git projects get a webhook URL. Add it to GitHub or GitLab so every push to your branch starts a deploy.
            </p>
            <div class="mt-8 border-t border-slate-800">
                @foreach([
                    ['Payload URL', 'Shown on your project page. It looks like https://your-domain.com/api/v1/webhooks/github/{project-id}'],
                    ['Content type', 'application/json'],
                    ['Secret', 'Shown once at project creation. Copy it immediately and paste it into GitHub or GitLab so deliveries can be verified.'],
                    ['Events', 'Push is the only event you need.'],
                ] as [$key, $val])
                <div class="grid gap-1 border-b border-slate-800 py-4 sm:grid-cols-[10rem_minmax(0,1fr)] sm:gap-8">
                    <p class="m-0 text-sm text-slate-50">{{ $key }}</p>
                    <p class="m-0 text-sm leading-relaxed text-slate-400">{{ $val }}</p>
                </div>
                @endforeach
            </div>
            <p class="mt-6 text-sm leading-relaxed text-slate-400">
                GitHub webhooks are on every plan. GitLab webhooks are on Starter and above.
            </p>
        </section>

        <section id="environments" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">09</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">
                Environments
                <span class="ml-3 align-middle text-[11px] font-sans font-normal uppercase tracking-widest text-slate-500">Pro</span>
            </h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                Environments keep separate configurations for the same project.
                Staging can deploy on every push. Production can deploy by hand or on a release tag.
            </p>
            <div class="mt-8 border-t border-slate-800">
                @foreach([
                    ['Branch', 'Each environment can track a different branch, such as main for production and develop for staging.'],
                    ['Server', 'Each environment can deploy to a different server, or to the same server at a different path.'],
                    ['Env variables', 'Each environment has its own variables. On deploy they are written into your application’s environment file on the server before build commands run. Many PHP frameworks use a .env file there, not sshship’s settings.'],
                    ['Deploy path', 'A different path per environment, such as /var/www/my-app-staging and /var/www/my-app.'],
                ] as [$field, $desc])
                <div class="grid gap-1 border-b border-slate-800 py-4 sm:grid-cols-[10rem_minmax(0,1fr)] sm:gap-8">
                    <p class="m-0 text-sm text-slate-50">{{ $field }}</p>
                    <p class="m-0 text-sm leading-relaxed text-slate-400">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
        </section>

        <section id="previews" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">10</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">
                Pull request previews
                <span class="ml-3 align-middle text-[11px] font-sans font-normal uppercase tracking-widest text-slate-500">Starter</span>
            </h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                Every pull request (GitHub) or merge request (GitLab) gets its own live copy on your server, at
                <code class="text-slate-300">pr-42.preview.example.com</code>. The link is posted on the pull request,
                updated on every push, and the preview is removed when the request is closed or merged.
            </p>
            <div class="mt-8 border-t border-slate-800">
                @foreach([
                    ['Setup', 'Open the project, choose PR previews, set a preview domain and add a wildcard DNS record (*.preview.example.com) pointing at the server. In the Git webhook, also send Pull request (GitHub) or Merge request (GitLab) events.'],
                    ['Isolation', 'Each preview gets its own folder next to production, its own port ($PORT), its own NGINX site and certificate, and its own Docker Compose project. The production restart command never runs for a preview.'],
                    ['Env variables', 'Production variables are not copied unless you opt in. Give previews their own values, such as a separate database. APP_URL, PORT and PREVIEW_URL are set automatically.'],
                    ['Safety', 'Pull requests from forks and drafts are never deployed. Previews idle for 7 days (configurable) are removed automatically.'],
                    ['Limits', 'Starter: 1 preview at a time per project. Pro: 5. Business: 20.'],
                ] as [$field, $desc])
                <div class="grid gap-1 border-b border-slate-800 py-4 sm:grid-cols-[10rem_minmax(0,1fr)] sm:gap-8">
                    <p class="m-0 text-sm text-slate-50">{{ $field }}</p>
                    <p class="m-0 text-sm leading-relaxed text-slate-400">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
        </section>

        <section id="monitoring" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">11</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">Monitoring</h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                Starter is for shipping code and basic health: server metrics, threshold alerts, a web SSH terminal, and a log viewer.
                Pro adds Docker and systemd monitoring, including containers, journals, live streams, and log-pattern alerts.
                The Free plan is focused on deployments.
            </p>
            <div class="mt-8 border-t border-slate-800">
                @foreach([
                    ['Server metrics', 'CPU, RAM, disk, swap, and load, plus network RX/TX, disk read/write, and CPU iowait and steal.'],
                    ['Alerts', 'Threshold and windowed alert rules. Notifications can go in-app, by email, and to Slack or Discord.'],
                    ['Docker and systemd', 'Container and service lists, journals, and live streams on the server page. Pro and above.'],
                    ['Infra notifications', 'Docker and PM2 digests, plus alerts for systemd units you watch. Grouped per account email so they do not flood the inbox. Pro and above.'],
                ] as [$label, $desc])
                <div class="grid gap-1 border-b border-slate-800 py-4 sm:grid-cols-[11rem_minmax(0,1fr)] sm:gap-8">
                    <p class="m-0 text-sm text-slate-50">{{ $label }}</p>
                    <p class="m-0 text-sm leading-relaxed text-slate-400">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
        </section>

        <section id="uptime" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">12</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">Uptime checks</h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                Uptime checks test HTTP endpoints or TCP ports and keep the results.
                An incident opens when a check fails and closes when it recovers.
            </p>
            <div class="mt-8 border-t border-slate-800">
                @foreach([
                    ['Create checks', 'Dashboard, then Uptime, then Create. Choose HTTP with a URL and expected status, or TCP with a host and port.'],
                    ['History', 'Each check has an incident list and a table of recent results.'],
                    ['Graphs', 'The check page includes a 24-hour status bar and an average latency chart.'],
                    ['Pagination', 'The results table on a check page is paginated so older results stay reachable.'],
                ] as [$label, $desc])
                <div class="grid gap-1 border-b border-slate-800 py-4 sm:grid-cols-[11rem_minmax(0,1fr)] sm:gap-8">
                    <p class="m-0 text-sm text-slate-50">{{ $label }}</p>
                    <p class="m-0 text-sm leading-relaxed text-slate-400">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
        </section>

        <section id="status-pages" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">13</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">
                Status pages
                <span class="ml-3 align-middle text-[11px] font-sans font-normal uppercase tracking-widest text-slate-500">Pro</span>
            </h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                Publish selected uptime checks on a shareable page.
                Creating and managing status pages is on the Pro plan and above.
            </p>
            <div class="mt-8 border-t border-slate-800">
                @foreach([
                    ['Manage pages', 'Dashboard, then Uptime, then Public status. Create a page, select checks, and choose public or private.'],
                    ['Public URL', 'Public pages live at /status/{slug}. Private pages need a token query parameter.'],
                    ['What people see', 'Overall status, per-service status, a 7, 30, and 90 day SLO, recent incidents, and a 24-hour history for each service.'],
                ] as [$label, $desc])
                <div class="grid gap-1 border-b border-slate-800 py-4 sm:grid-cols-[11rem_minmax(0,1fr)] sm:gap-8">
                    <p class="m-0 text-sm text-slate-50">{{ $label }}</p>
                    <p class="m-0 text-sm leading-relaxed text-slate-400">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
        </section>

        <section id="cli" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">14</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">Command line</h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                <span class="font-mono text-[0.92em] text-slate-200">ship</span> is the terminal client.
                It installs on your computer and talks to your sshship account.
                You need an API token from Settings, then API tokens. Tokens are on Starter and above.
                <span class="font-mono text-[0.92em] text-slate-200">ship commands</span> prints the full list.
            </p>
            <p class="mb-3 mt-10 text-[11px] uppercase tracking-widest text-slate-500">Install</p>
            <x-docs-snippet>
                <p><span class="text-slate-500"># macOS and Linux</span></p>
                <p>curl -fsSL https://sshship.cloud/install.sh | sh</p>
                <p>&nbsp;</p>
                <p><span class="text-slate-500"># Windows PowerShell</span></p>
                <p>irm https://sshship.cloud/install.ps1 | iex</p>
                <p>&nbsp;</p>
                <p>ship login</p>
                <p>ship commands</p>
                <p>ship update</p>
            </x-docs-snippet>
            <p class="mb-3 mt-10 text-[11px] uppercase tracking-widest text-slate-500">Everyday commands</p>
            <x-docs-snippet>
                <p>ship status</p>
                <p>ship alerts</p>
                <p>ship observatory</p>
                <p>ship servers</p>
                <p>ship deploy app</p>
                <p>ship logs app</p>
            </x-docs-snippet>
            <div class="mt-8 border-t border-slate-800">
                @foreach([
                    ['ship login', 'Save an API token on this machine'],
                    ['ship logout', 'Forget the saved token'],
                    ['ship whoami', 'Show the account for the current token'],
                    ['ship commands', 'List every command'],
                    ['ship docs', 'Print the docs address'],
                    ['ship observatory [SERVER]', 'Open Observatory in the browser'],
                    ['ship servers', 'List servers'],
                    ['ship servers add', 'Add a Linux VPS over SSH'],
                    ['ship servers test NAME', 'Test the SSH connection'],
                    ['ship status', 'CPU, memory, and disk for each server'],
                    ['ship alerts', 'Show recent alerts'],
                    ['ship alerts ack', 'Mark every alert as read'],
                    ['ship projects', 'List projects'],
                    ['ship projects add', 'Create a git project'],
                    ['ship deploy [PROJECT]', 'Start a deploy and follow the log'],
                    ['ship logs [PROJECT]', 'Print a deploy log'],
                    ['ship version', 'Print the CLI version'],
                    ['ship update', 'Install the latest ship on this machine'],
                ] as [$cmd, $desc])
                <div class="grid gap-1 border-b border-slate-800 py-4 sm:grid-cols-[16rem_minmax(0,1fr)] sm:gap-8">
                    <p class="m-0 font-mono text-[13px] text-slate-50">{{ $cmd }}</p>
                    <p class="m-0 text-sm leading-relaxed text-slate-400">{{ $desc }}</p>
                </div>
                @endforeach
            </div>
            <p class="mt-6 max-w-2xl text-sm leading-relaxed text-slate-400">
                The installer puts ship in <span class="font-mono text-[0.92em] text-slate-200">~/.local/bin</span>.
                A self-hosted control plane uses the same binary: <span class="font-mono text-[0.92em] text-slate-200">ship login --host https://your-domain</span>.
                A read token can list, follow logs, and see status. Adding a server or deploying needs a deploy or admin token.
            </p>
        </section>

        <section id="api" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">15</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">REST API</h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                Dashboard operations are available at <span class="font-mono text-[0.92em] text-slate-200">/api/v1</span>.
                Create a token in Settings, then API tokens, and send it as a Bearer token.
                API tokens are on the Starter plan and above.
            </p>
            <p class="mb-3 mt-10 text-[11px] uppercase tracking-widest text-slate-500">Trigger a deploy from CI</p>
            <x-docs-snippet>
                <p>curl -X POST https://your-domain.com/api/v1/projects/{project-id}/deployments \</p>
                <p>  -H "Authorization: Bearer sp_your_token_here" \</p>
                <p>  -H "Content-Type: application/json"</p>
            </x-docs-snippet>
            <div class="mt-8 overflow-x-auto border-t border-slate-800">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-800 text-left text-[11px] uppercase tracking-widest text-slate-500">
                            <th class="py-3 pr-6 font-medium">Endpoint</th>
                            <th class="py-3 font-medium">What it does</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach([
                            ['GET /api/v1/servers', 'List your servers'],
                            ['POST /api/v1/servers', 'Add a server'],
                            ['POST /api/v1/servers/{id}/test-ssh', 'Test SSH connectivity'],
                            ['GET /api/v1/projects', 'List projects'],
                            ['POST /api/v1/projects', 'Create a project'],
                            ['PUT /api/v1/projects/{id}', 'Update a project'],
                            ['DELETE /api/v1/projects/{id}', 'Delete a project'],
                            ['POST /api/v1/projects/{id}/deployments', 'Trigger a deployment'],
                            ['GET /api/v1/projects/{id}/deployments', 'List deployments'],
                            ['GET /api/v1/projects/{id}/deployments/{deployId}', 'Get a deployment and its log'],
                            ['POST /api/v1/webhooks/github/{id}', 'GitHub push webhook'],
                        ] as [$endpoint, $desc])
                        <tr class="border-b border-slate-800">
                            <td class="py-3 pr-6 font-mono text-[13px] text-slate-50 whitespace-nowrap">{{ $endpoint }}</td>
                            <td class="py-3 text-slate-400">{{ $desc }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section id="plans" class="scroll-mt-24 border-b border-slate-800 py-12 sm:py-16">
            <p class="m-0 font-display text-sm text-slate-500">16</p>
            <h2 class="mt-2 font-display text-3xl font-medium tracking-tight text-slate-50 sm:text-4xl">Plan limits</h2>
            <p class="mt-4 max-w-2xl text-base leading-relaxed text-slate-400">
                Every plan includes Git and .zip deployments, NGINX, SSL, and environment variables.
                Higher plans add servers and the features below.
            </p>
            <div class="mt-8 overflow-x-auto border-t border-slate-800">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-800 text-left text-[11px] uppercase tracking-widest text-slate-500">
                            <th class="py-3 pr-6 font-medium">Feature</th>
                            @foreach(['Free', 'Starter', 'Pro', 'Business'] as $plan)
                                <th class="px-3 py-3 text-center font-medium">{{ $plan }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @php
                        $rows = [
                            ['Servers', '1', '5', '∞', '∞'],
                            ['Projects', '3', '∞', '∞', '∞'],
                            ['Deployments / month', '50', '∞', '∞', '∞'],
                            ['Docker Compose', false, true, true, true],
                            ['Server metrics and alerts', false, true, true, true],
                            ['Docker and systemd monitoring', false, false, true, true],
                            ['Web SSH terminal', false, true, true, true],
                            ['Remote file browser', false, false, true, true],
                            ['Deployment rollback', false, true, true, true],
                            ['API tokens', false, true, true, true],
                            ['GitLab webhooks', false, true, true, true],
                            ['Cron job manager', false, true, true, true],
                            ['Teams and roles', false, false, true, true],
                            ['Multi-server deploy', false, false, true, true],
                            ['Status pages', false, false, true, true],
                            ['NGINX load balancing', false, false, true, true],
                            ['Environments', false, false, true, true],
                            ['Database backups', false, false, true, true],
                            ['Audit log', false, false, true, true],
                            ['Audit log export', false, false, false, true],
                        ];
                        @endphp
                        @foreach ($rows as [$label, $free, $starter, $pro, $biz])
                        <tr class="border-b border-slate-800">
                            <td class="py-3 pr-6 text-slate-400">{{ $label }}</td>
                            @foreach([$free, $starter, $pro, $biz] as $val)
                            <td class="px-3 py-3 text-center text-slate-50">
                                @if ($val === true)
                                    Yes
                                @elseif ($val === false)
                                    <span class="text-slate-600">—</span>
                                @else
                                    {{ $val }}
                                @endif
                            </td>
                            @endforeach
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-8">
                <a href="{{ route('pricing') }}" class="text-sm text-slate-50 underline decoration-slate-600 underline-offset-4 hover:decoration-slate-50">See pricing</a>
            </p>
        </section>

    </article>
</div>

@endsection
