# Deploy assets

Install scripts, systemd units, nginx config, and Docker helpers for running StackPilot on your own infrastructure.

Part of [StackPilot / sshship.cloud](../README.md). Licensed under [AGPL-3.0-or-later](../LICENSE).

## One-VPS install (recommended for self-hosting)

From a fresh Ubuntu/Debian VPS:

```bash
sudo mkdir -p /var/www/sshship
sudo chown -R "$USER":"$USER" /var/www/sshship
git clone https://github.com/andrew21-mch/sshship.cloud.git /var/www/sshship
cd /var/www/sshship
sudo bash deploy/install-one-vps.sh --domain sshship.cloud --db-password 'your-strong-db-password'
```

Settings are saved under `/etc/sshship/deploy.conf`. Later full redeploys can omit `--domain`.

### Routine updates (preferred — same two-dir layout)

```bash
cd /path/to/your-git-checkout
sudo bash deploy/update-production.sh --repo-dir "$PWD" --app-dir /var/www/sshship
# already pulled? add --no-pull
```

Pulls `REPO_DIR` once (unless `--no-pull`), rsyncs into the live app dir (APP_DIR is not git-pulled), builds, migrates, restarts. Never asks for a domain. Never deletes DB / `.env` / storage.

Full redeploy (also nginx/Docker refresh):

```bash
sudo bash deploy/install-one-vps.sh --repo-dir "$PWD" --app-dir /var/www/sshship
```

## Contents

| Path | Purpose |
| --- | --- |
| [`install-one-vps.sh`](install-one-vps.sh) | Wrapper → full installer (`scripts/install-one-vps.sh`) |
| [`scripts/install-one-vps.sh`](scripts/install-one-vps.sh) | First install + heavy redeploy (Docker DB, nginx, systemd) |
| [`scripts/build-observatory.sh`](scripts/build-observatory.sh) | Opt-in Observatory SPA build → `observatory/dist` |
| [`update-production.sh`](update-production.sh) | **Daily deploys** — pull, build, migrate, restart |
| [`systemd/`](systemd/) | `sshship-executor`, `sshship-queue`, `sshship-scheduler` units and env examples |
| [`nginx/sshship.conf`](nginx/sshship.conf) | Site config for the Laravel app |
| [`nginx/observatory.conf.example`](nginx/observatory.conf.example) | Optional Observatory subdomain SPA |
| [`docker/`](docker/) | Optional Postgres + Redis in Docker ([readme](docker/README.md)) |
| [`supervisor/`](supervisor/) | Legacy supervisor configs (prefer systemd) |

## Observatory (optional)

Observatory is **not** required for a working one-VPS install. Pass `--with-observatory` (or set `SSHSHIP_WITH_OBSERVATORY=true` in `/etc/sshship/deploy.conf`) to build the SPA during install/update:

```bash
# First install (hosted example)
sudo bash deploy/install-one-vps.sh --domain sshship.cloud --db-password '...' --with-observatory

# Routine production updates (preferred)
cd /path/to/git-checkout
sudo bash deploy/update-production.sh --repo-dir "$PWD" --app-dir /var/www/sshship --with-observatory
```

Once enabled, later updates keep building Observatory automatically via `SSHSHIP_WITH_OBSERVATORY=true` in deploy.conf (no flag needed). Use `--skip-observatory` to turn it off again.

Self-hosted installs use their own domain via `--domain yourdomain.com` (same flag as the rest of the installer). `update-production.sh` derives the domain from `APP_URL` / `SSHSHIP_DOMAIN`, falling back to `sshship.cloud`.

That writes `observatory/.env.production`, runs `npm ci && npm run build`, upserts `CORS_ALLOWED_ORIGINS` + `OBSERVATORY_URL` for `https://observatory.<domain>`, and leaves assets in `$APP_DIR/observatory/dist`. With `--with-observatory` / conf enabled, a missing Observatory tree or npm **fails** the update (clear error) instead of silently skipping.

Enable nginx with [`nginx/observatory.conf.example`](nginx/observatory.conf.example) (`observatory.sshship.cloud`). Then confirm `control-plane/.env`:

```env
CORS_ALLOWED_ORIGINS=https://observatory.sshship.cloud
OBSERVATORY_URL=https://observatory.sshship.cloud
```

Auth is Sanctum Bearer tokens — no `SANCTUM_STATEFUL_DOMAINS` change needed. See [`observatory/README.md`](../observatory/README.md#production).

## Dockerized database only

If you prefer Postgres and Redis in containers while running the app on the host, see [`docker/README.md`](docker/README.md).

## Production checklist

- [ ] Executor bound to loopback or private network; firewall in place
- [ ] `EXECUTOR_SHARED_SECRET` set to a long random value in Laravel and executor env
- [ ] `EXECUTOR_ALLOWED_SOURCE_CIDRS` set if executor is not on localhost
- [ ] Queue worker and scheduler systemd units enabled
- [ ] TLS terminated at nginx with a valid certificate
- [ ] Stripe/OAuth/mail env vars configured in `control-plane/.env`
- [ ] (Optional) Observatory: `--with-observatory`, nginx subdomain, `CORS_ALLOWED_ORIGINS` + `OBSERVATORY_URL`

## License

[AGPL-3.0-or-later](../LICENSE)
