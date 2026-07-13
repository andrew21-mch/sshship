# Dockerized DB + Redis (Option A)

Part of [StackPilot / sshship.cloud](../../README.md). Licensed under [AGPL-3.0-or-later](../../LICENSE).

This runs **Postgres + Redis** in Docker, while you run nginx + PHP-FPM + the Go executor on the host (systemd).

## Start containers (server)

From repo root:

```bash
cd deploy/docker
cp .env.example .env
sudo docker compose -f compose.db-redis.yml --env-file .env up -d
sudo docker compose -f compose.db-redis.yml --env-file .env ps
```

## Laravel `.env` (host)

Set these in `control-plane/.env` on the server:

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432   # if you changed POSTGRES_PORT, match it here
DB_DATABASE=sshship
DB_USERNAME=sshship
DB_PASSWORD=THE_SAME_AS_POSTGRES_PASSWORD

REDIS_HOST=127.0.0.1
REDIS_PORT=6379   # if you changed REDIS_PORT, match it here
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis
```

Then run:

```bash
cd /var/www/sshship/control-plane
php artisan migrate --force
```

## Notes

- The containers bind to `127.0.0.1` only (not public).
- Backups: Postgres data is in the `sshship_postgres_data` Docker volume.

See also [`../README.md`](../README.md) for the full deploy layout and one-VPS install.
