# Contributing to StackPilot

Thank you for your interest in StackPilot (sshship.cloud). This project is open source under the [GNU Affero General Public License v3.0](LICENSE).

## Getting started

1. Fork the repository and clone your fork.
2. Read the [root README](README.md) for architecture and local development setup.
3. Pick an area to work in:
   - [`control-plane/`](control-plane/) — Laravel app (API, dashboard, billing, queues)
   - [`executor/`](executor/) — Go SSH/deployment engine
   - [`cli/`](cli/) — `ship` command-line client
   - [`observatory/`](observatory/) — React metrics UI
   - [`deploy/`](deploy/) — install scripts, systemd, nginx, Docker helpers
   - [`openclaw/`](openclaw/) — optional webhook receiver

### Local development (quick)

**Control plane**

```bash
cd control-plane
cp .env.example .env
composer install
npm install && npm run build
php artisan key:generate
php artisan migrate
php artisan serve
# in another terminal:
php artisan queue:work redis
```

**Executor**

```bash
cd executor
export EXECUTOR_SHARED_SECRET=same-as-laravel
export EXECUTOR_ADDR=127.0.0.1:9090
go run ./cmd/executor
```

Set matching `EXECUTOR_URL` and `EXECUTOR_SHARED_SECRET` in `control-plane/.env`.

## Pull requests

- Keep changes focused; one logical change per PR when possible.
- Match existing code style (Laravel conventions in PHP, standard Go formatting in the executor).
- Do not commit secrets, `.env` files, or customer data.
- Update documentation when you change behavior, config, or APIs.
- Run relevant checks before opening a PR:
  - PHP: `./vendor/bin/pint` (if installed) and tests via `php artisan test`
  - Go: `go test ./...` and `go vet ./...` from `executor/` and from `cli/`

## License of contributions

By submitting a pull request, you agree that your contribution is licensed under the same [AGPL-3.0-or-later](LICENSE) terms as the rest of the project.

## Questions

For bugs and feature ideas, open a GitHub issue. For security issues, see [SECURITY.md](SECURITY.md) — please do not report vulnerabilities in public issues.
