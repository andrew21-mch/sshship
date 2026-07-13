# Deploy assets

Install scripts, systemd units, nginx config, and Docker helpers for running StackPilot on your own infrastructure.

Part of [StackPilot / sshship.cloud](../README.md). Licensed under [AGPL-3.0-or-later](../LICENSE).

## One-VPS install (recommended for self-hosting)

From a fresh Ubuntu/Debian VPS:

```bash
sudo mkdir -p /var/www/sshship
sudo chown -R "$USER":"$USER" /var/www/sshship
git clone https://github.com/andrew21-mch/sshship.dev.git /var/www/sshship
cd /var/www/sshship
sudo bash deploy/install-one-vps.sh --domain sshship.cloud --db-password 'your-strong-db-password'
```

Settings are saved under `/etc/sshship/deploy.conf`. Later full redeploys can omit `--domain`.

### Routine updates (preferred — same two-dir layout)

```bash
cd /path/to/your-git-checkout
git pull origin main
sudo bash deploy/update-production.sh --repo-dir "$PWD" --app-dir /var/www/sshship
```

Pulls (optional), rsyncs into the live app dir, builds, migrates, restarts. Never asks for a domain. Never deletes DB / `.env` / storage.

Full redeploy (also nginx/Docker refresh):

```bash
sudo bash deploy/install-one-vps.sh --repo-dir "$PWD" --app-dir /var/www/sshship
```

## Contents

| Path | Purpose |
| --- | --- |
| [`install-one-vps.sh`](install-one-vps.sh) | Wrapper → full installer (`scripts/install-one-vps.sh`) |
| [`scripts/install-one-vps.sh`](scripts/install-one-vps.sh) | First install + heavy redeploy (Docker DB, nginx, systemd) |
| [`update-production.sh`](update-production.sh) | **Daily deploys** — pull, build, migrate, restart |
| [`systemd/`](systemd/) | `sshship-executor`, `sshship-queue`, `sshship-scheduler` units and env examples |
| [`nginx/sshship.conf`](nginx/sshship.conf) | Site config for the Laravel app |
| [`docker/`](docker/) | Optional Postgres + Redis in Docker ([readme](docker/README.md)) |
| [`supervisor/`](supervisor/) | Legacy supervisor configs (prefer systemd) |

## Dockerized database only

If you prefer Postgres and Redis in containers while running the app on the host, see [`docker/README.md`](docker/README.md).

## Production checklist

- [ ] Executor bound to loopback or private network; firewall in place
- [ ] `EXECUTOR_SHARED_SECRET` set to a long random value in Laravel and executor env
- [ ] `EXECUTOR_ALLOWED_SOURCE_CIDRS` set if executor is not on localhost
- [ ] Queue worker and scheduler systemd units enabled
- [ ] TLS terminated at nginx with a valid certificate
- [ ] Stripe/OAuth/mail env vars configured in `control-plane/.env`

## License

[AGPL-3.0-or-later](../LICENSE)
