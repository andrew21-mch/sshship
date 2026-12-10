<div align="center">

# sshship

**Deploy and monitor apps on your own servers, over SSH.**

Bring any Linux VPS. sshship deploys from Git, a `.zip` or Docker Compose, then watches CPU, memory, disk, uptime and logs, and alerts you when something breaks. Your workloads stay on your servers.

[![License: AGPL v3](https://img.shields.io/badge/license-AGPL--3.0-blue.svg)](LICENSE)
[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](control-plane/composer.json)
[![Laravel 12](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)](control-plane/composer.json)
[![Go 1.24](https://img.shields.io/badge/Go-1.24-00ADD8?logo=go&logoColor=white)](executor/go.mod)
[![PRs welcome](https://img.shields.io/badge/PRs-welcome-brightgreen.svg)](CONTRIBUTING.md)

[Hosted version](https://sshship.cloud) · [Quick start](#quick-start) · [Self-hosting](#self-hosting) · [Architecture](docs/architecture.md) · [Contributing](CONTRIBUTING.md)

</div>

---

## Contents

- [Features](#features)
- [How it works](#how-it-works)
- [Repository layout](#repository-layout)
- [Quick start](#quick-start)
- [Running tests](#running-tests)
- [Configuration](#configuration)
- [Self-hosting](#self-hosting)
- [The `ship` CLI](#the-ship-cli)
- [Contributing](#contributing)
- [Security](#security)
- [License](#license)

## Features

- 🚀 **Deploys:** Git (push-to-deploy via GitHub/GitLab webhooks), `.zip` upload or Docker Compose; zero-downtime symlink releases, rollbacks and pull request preview environments
- 📈 **Monitoring:** CPU, memory, disk and disk-growth forecasts, uptime checks, systemd service watches and log-pattern alerts
- 🔔 **Alerts:** email, Slack, Telegram, SMS, WhatsApp, push, PagerDuty, Opsgenie and webhooks, with on-call routing
- 🖥️ **Server tools:** web SSH terminal, file browser, cron jobs, database backups, env vars, one-click HTTPS with Let's Encrypt
- 👥 **Teams:** workspaces, roles, invitations, SSO, 2FA, audit log
- ⌨️ **CLI and API:** the `ship` command and a REST API for scripting and CI

## How it works

```mermaid
flowchart LR
  user([You / ship CLI]) --> cp

  subgraph cp [Control plane · Laravel]
    api[Dashboard + REST API] --> queue[(Queue)]
  end

  queue -->|HTTP + shared secret| ex

  subgraph ex [Executor · Go]
    ssh[SSH sessions]
  end

  ssh -->|git clone · unzip · docker compose| vps[(Your servers)]
  obs[Observatory · React] -->|metrics API| api
```

| Component | Stack | Role |
| --- | --- | --- |
| **Control plane** | Laravel 12, PHP 8.2+ | Dashboard, API, auth, billing, encrypted secrets, queues |
| **Executor** | Go | Holds SSH sessions to your servers and runs deploys, metrics and terminal sessions |
| **Observatory** | React + Vite | Standalone metrics and monitoring UI |
| **`ship` CLI** | Go | Terminal client for the API |

The control plane never SSHes into servers itself: it sends jobs to the executor over HTTP, and the executor does the work. Details in [docs/architecture.md](docs/architecture.md).

## Repository layout

```text
.
├── control-plane/   Laravel app: dashboard, API, billing, queues
├── executor/        Go service: SSH, deploy pipeline, metrics, web terminal
├── cli/             `ship` command-line client (Go)
├── observatory/     React metrics UI
├── deploy/          One-VPS installer, update script, systemd, nginx, Docker helpers
├── openclaw/        Optional webhook receiver for deployment events
└── docs/            Architecture and reference docs
```

## Quick start

Run the whole stack locally in about five minutes.

### Prerequisites

| Tool | Version |
| --- | --- |
| PHP | 8.2+ (with `sqlite`, `sodium`, `curl`, `mbstring` extensions) |
| Composer | 2.x |
| Node.js | 20+ |
| Go | 1.24+ |

SQLite is the default database, so you don't need Postgres or Redis to get started.

### 1. Clone

```bash
git clone https://github.com/andrew21-mch/sshship.git
cd sshship
```

### 2. Start the control plane

```bash
cd control-plane
composer setup     # install deps, create .env, generate APP_KEY, migrate, build assets
composer dev       # web server + queue worker + log tail + Vite, all in one terminal
```

Open **http://localhost:8000**.

### 3. Start the executor

Pick any random string as the shared secret and put the same value in both places:

```bash
# control-plane/.env
EXECUTOR_URL=http://127.0.0.1:9090
EXECUTOR_SHARED_SECRET=change-me-to-something-random
```

```bash
# in a second terminal
cd executor
EXECUTOR_SHARED_SECRET=change-me-to-something-random \
EXECUTOR_ADDR=127.0.0.1:9090 \
go run ./cmd/executor
```

### 4. Create an admin account

```bash
cd control-plane
php artisan sshship:admin you@example.com --password='a-strong-password'
```

Sign in, add a server with an SSH key, create a project and deploy. The admin-only **Platform health** page at `/admin/system` checks the database, queue, executor and mail.

### Optional: Observatory

```bash
cd observatory
npm install
npm run dev        # http://localhost:5173, proxies /api to http://127.0.0.1:8000
```

> [!TIP]
> Emails go to the log by default (`MAIL_MAILER=log`). Run `php artisan pail` or check `storage/logs/laravel.log` to find verification links.

## Running tests

| Component | Command |
| --- | --- |
| Control plane | `cd control-plane && composer test` |
| Control plane code style | `cd control-plane && ./vendor/bin/pint` |
| Executor | `cd executor && go test ./...` |
| CLI | `cd cli && go test ./...` |
| Observatory | `cd observatory && npm run lint && npm run build` |

Control plane tests run on in-memory SQLite and need no services. Please run the tests for the parts you touched before opening a pull request.

## Configuration

Everything is configured through `control-plane/.env`; [`.env.example`](control-plane/.env.example) documents every option. The ones you'll reach for first:

| Variable | Purpose |
| --- | --- |
| `APP_URL` | Public URL; also sets the brand host shown in emails and the default contact address |
| `EXECUTOR_URL`, `EXECUTOR_SHARED_SECRET` | Where the executor runs and the secret both sides share |
| `SSHSHIP_SECRETS_KEY` | Dedicated key for encrypting stored secrets (`php artisan sshship:generate-secrets-key`) |
| `SSHSHIP_SECRETS_KMS_KEY_ID` | Use AWS KMS envelope encryption instead |
| `SSHSHIP_SUPPORT_PUBLIC_EMAIL` | Contact address shown on public pages (defaults to `hello@<your domain>`) |
| `SSHSHIP_HIDDEN_FEATURES` | Comma-separated features to hide from the UI |
| `GITHUB_CLIENT_ID`, `GOOGLE_CLIENT_ID`, … | OAuth sign-in |
| `STRIPE_*` | Billing (optional) |

> [!NOTE]
> Older installs may use `STACKPILOT_*` names. They're still read as a fallback for every `SSHSHIP_*` setting, so existing `.env` files keep working.

## Self-hosting

The installer sets up everything on one Ubuntu/Debian VPS: Nginx, PHP-FPM, Postgres, Redis, the executor and systemd services.

### First install

```bash
git clone https://github.com/andrew21-mch/sshship.git /var/www/sshship
cd /var/www/sshship
sudo bash deploy/install-one-vps.sh --domain your-domain.com --db-password 'a-strong-db-password'
```

This provisions Nginx + PHP-FPM, Postgres and Redis, builds the app and the executor (listening on `127.0.0.1:9090`), installs the `sshship-queue`, `sshship-scheduler` and `sshship-executor` services, and saves settings to `/etc/sshship/deploy.conf`. Add `--with-observatory` to also build Observatory.

Then create your admin account:

```bash
cd /var/www/sshship/control-plane
php artisan sshship:admin you@example.com --password='a-strong-password'
```

### Updating

Production uses two directories: a **git checkout** that you pull into, and the **live app** at `/var/www/sshship`, which is updated by rsync and keeps its `.env` and `storage/`.

```bash
cd /path/to/your/git-checkout
sudo bash deploy/update-production.sh
```

The script pulls, syncs, installs dependencies, migrates, rebuilds caches, publishes the CLI downloads and restarts services. It never asks for the domain again and never wipes the database. Pass `--no-pull` if you've already pulled.

More in [deploy/README.md](deploy/README.md) and [observatory/README.md](observatory/README.md#production).

> [!IMPORTANT]
> Keep the executor on loopback or a private network. If you move it to another host, firewall it and set `EXECUTOR_ALLOWED_SOURCE_CIDRS`. See [Security model](docs/architecture.md#security-model).

## The `ship` CLI

```bash
curl -fsSL https://sshship.cloud/install.sh | sh     # macOS / Linux
irm https://sshship.cloud/install.ps1 | iex          # Windows PowerShell

ship login                       # hosted
ship login --host https://your-domain.com   # self-hosted
```

| Command | What it does |
| --- | --- |
| `ship login` · `logout` · `whoami` | Save a token, forget it, or show the account |
| `ship servers` · `servers add` · `servers test NAME` | List, add or test a server |
| `ship status` | CPU, memory and disk |
| `ship alerts` · `alerts ack` | Recent alerts, or mark them read |
| `ship projects` · `projects add` | List projects, or create a Git project |
| `ship deploy [PROJECT]` | Start a deploy and follow the log |
| `ship logs [PROJECT]` | Print a deploy log |
| `ship observatory [SERVER]` | Open Observatory, already signed in |
| `ship update` · `version` · `commands` · `docs` | Self-update, version, list commands, docs link |

In CI, set `SSHSHIP_HOST` and `SSHSHIP_TOKEN` instead of running `ship login`. Self-hosted installs serve the installer at `https://<your-domain>/install.sh`.

**Build from source:** `cd cli && go build -o ship .`

**Release a new version:** bump `cli/VERSION`, commit and deploy; the deploy publishes the archives that `ship update` downloads. Tagging the commit `ship-vX.Y.Z` also runs [`.github/workflows/ship.yml`](.github/workflows/ship.yml), which attaches them to a GitHub release.

## Contributing

Contributions are welcome: bug reports, docs fixes and pull requests alike.

1. Fork the repo and create a branch from `main`.
2. Get the stack running with the [Quick start](#quick-start).
3. Make your change, with tests where it makes sense.
4. Run the [tests](#running-tests) for what you touched.
5. Open a pull request describing what changed and why.

See [CONTRIBUTING.md](CONTRIBUTING.md) for details and [docs/architecture.md](docs/architecture.md) for how the pieces fit together.

## Security

Please **don't** open public issues for vulnerabilities. Report them privately as described in [SECURITY.md](SECURITY.md).

## License

sshship is free software under the [GNU Affero General Public License v3.0 or later](LICENSE). If you run a modified version as a network service, the AGPL requires you to offer your users the corresponding source code.

“sshship” and “sshship.cloud” are the names of the project and the hosted service. The license doesn't grant permission to use them in a way that implies endorsement or affiliation.
