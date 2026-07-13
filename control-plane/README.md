# StackPilot control plane

Laravel 12 application: authentication, dashboard, REST API, billing (Stripe/Cashier), encrypted secrets, Redis queues, and HTTP calls to the Go executor.

Part of [StackPilot / sshship.cloud](../README.md). Licensed under [AGPL-3.0-or-later](../LICENSE).

## Responsibilities

- User accounts, teams/workspaces, OAuth (Google/GitHub), 2FA
- Server and project CRUD (SSH keys, Git/upload/Docker deploy configs)
- Deployment orchestration via `ExecuteDeploymentJob` → executor HTTP API
- Plan-gated features: metrics, web SSH, file browser, cron, DB backups, audit log, API tokens, webhooks
- Stripe billing and admin platform health checks

## Local development

```bash
cd control-plane
cp .env.example .env
composer install
npm install
npm run build
php artisan key:generate
php artisan migrate
php artisan serve
```

In another terminal:

```bash
cd control-plane
php artisan queue:work redis
```

Configure executor connectivity in `.env`:

```env
EXECUTOR_URL=http://127.0.0.1:9090
EXECUTOR_SHARED_SECRET=your-shared-secret
QUEUE_CONNECTION=redis
```

Start the [executor](../executor/) with the same shared secret.

Create a staff/admin user:

```bash
php artisan stackpilot:admin you@example.com --password='your-password' --name='Your Name'
```

## Key paths

| Path | Purpose |
| --- | --- |
| `app/Services/` | Business logic (servers, projects, deploys, billing) |
| `app/Jobs/ExecuteDeploymentJob.php` | Queue worker → executor deploy |
| `app/DataTransferObjects/DeployPayload.php` | Validated executor payload |
| `config/executor.php` | Executor URL, secret, timeouts |
| `config/stackpilot.php` | Product settings, secrets encryption, support email |

## API

REST API base: `/api/v1` (Sanctum bearer tokens). See the [root README](../README.md#api-surface-control-plane) for the endpoint table and executor contract.

## Tests

```bash
php artisan test
./vendor/bin/pint   # optional formatting
```

## License

[AGPL-3.0-or-later](../LICENSE) — see the [root README](../README.md#license) for trademark and network-use notes.
