# StackPilot — deployment platform (control plane + executor)

This repository implements a **strictly separated** architecture for the hosted StackPilot product:

- **Control plane** (`control-plane/`): Laravel 12 — auth, CRUD, encrypted secrets, queue jobs, billing, calls the executor over HTTP with a shared secret.
- **Execution engine** (`executor/`): Go service — SSH to customer VPS, unified **Source → Prepare → Execute** pipeline, structured JSON logs, retries, concurrency limits.

Customers use StackPilot as a **hosted web app**; they connect **their** servers over SSH. This repo is for engineering, operations, and contributors — not an end-user install guide.

## High-level architecture

```mermaid
flowchart LR
  subgraph cp [Control plane Laravel]
    API[REST API]
    Q[Redis queue]
    J[ExecuteDeploymentJob]
    API --> Q --> J
  end
  subgraph ex [Executor Go]
    H[HTTP :9090]
    S[SSH sessions]
    H --> S
  end
  J -->|Bearer shared secret| H
  H -->|git clone or unzip| VPS[VPS target]
```

1. User registers / logs in (Sanctum personal access token).
2. User defines **servers** (SSH private key only) and **projects** (Git, `.zip` upload, or **Docker Compose**).
3. Deploy triggers enqueue `ExecuteDeploymentJob`, which builds a **validated payload** (`App\DataTransferObjects\DeployPayload`) and `POST`s to the executor.
4. Executor connects with the server key, prepares source (Git via deploy key written remotely, or `.zip` via signed `file_url`), runs **build commands sequentially**, then (for Docker projects) ensures Docker/Compose when possible and runs `docker compose up --build -d`, returns logs.
5. Laravel persists deployment status and log text.

**Implemented in the control plane (high level):** workspaces/teams, Stripe billing (Cashier), plan-gated features (metrics, web SSH, file browser, cron, DB backups, environments, audit log + Business CSV export, API tokens, GitHub/GitLab webhooks), deployment rollback to a previous Git SHA, zero-downtime symlink deploys (non-Docker), team invitations by email, dashboard onboarding checklist, **admin-only platform health** page (`/admin/system`) for DB/Redis/executor/mail/Stripe checks.

**Not implemented / future:** true blue/green with traffic switching, building container images on the control plane (images build on the VPS via Compose), Prometheus scraping, automatic VPS provisioning (customers bring their own servers).

## Database schema (minimal)

| Table | Purpose |
| --- | --- |
| `users` | Accounts |
| `personal_access_tokens` | Sanctum API tokens |
| `servers` | VPS connection: `host`, `port`, `ssh_user`, `ssh_private_key` (**encrypted**), optional `ssh_known_hosts` (host key pinning) |
| `projects` | `deployment_type` (`git` \| `upload` \| `docker`), `repo_url`, `branch`, `upload_path`, `deploy_path`, `build_commands` (JSON), `git_deploy_key` (**encrypted**), `webhook_secret` (**encrypted**, Git projects only) |
| `deployments` | `status`, `executor_job_id`, `log`, `error_message`, timestamps |

## API surface (control plane)

Base URL: `/api/v1`. Authenticated routes use `Authorization: Bearer <sanctum-token>`.

| Method | Path | Description |
| --- | --- | --- |
| POST | `/register`, `/login` | Create user / token |
| POST | `/logout` | Revoke current token |
| CRUD | `/servers` | VPS management |
| POST | `/servers/{id}/test-ssh` | SSH handshake via executor |
| CRUD | `/projects` | Project config |
| POST | `/projects/{id}/artifact` | `.zip` upload (validated: `mimes:zip`, max size from `UPLOAD_MAX_KB`) |
| POST | `/projects/{id}/deployments` | Queue deployment |
| GET | `/projects/{id}/deployments`, `/projects/{id}/deployments/{deployment}` | History + logs |
| POST | `/webhooks/github/{project}` | GitHub `push` hook (HMAC SHA-256) |

Signed artifact download for the executor: `GET /internal/artifacts/{project}` (Laravel **signed URL**, short TTL), generated when dispatching upload deploys.

## Laravel ↔ executor contract

Shared authentication: `Authorization: Bearer <EXECUTOR_SHARED_SECRET>` (or `X-Executor-Secret`).

**Git deploy body (subset):**

Optional field `ssh_known_hosts`: OpenSSH `known_hosts` text (e.g. output of `ssh-keyscan -p PORT HOST`). When present, the executor verifies the server host key; omit for backward-compatible behavior.

```json
{
  "deployment_id": "1",
  "host": "203.0.113.10",
  "port": 22,
  "ssh_user": "deploy",
  "ssh_private_key": "-----BEGIN OPENSSH PRIVATE KEY-----\n...",
  "type": "git",
  "repo": "git@github.com:org/app.git",
  "branch": "main",
  "git_deploy_key": "-----BEGIN OPENSSH PRIVATE KEY-----\n...",
  "deploy_path": "/var/www/app",
  "commands": ["composer install --no-dev -o"],
  "wait": true
}
```

**Upload deploy body (subset):**

```json
{
  "deployment_id": "2",
  "type": "upload",
  "file_url": "https://control.example.com/internal/artifacts/1?expires=...&signature=...",
  "deploy_path": "/var/www/app",
  "commands": ["npm ci"],
  "ssh_user": "deploy",
  "ssh_private_key": "...",
  "host": "203.0.113.10",
  "port": 22,
  "wait": true
}
```

**Executor responses:**

- `POST /deploy` → `{ "job_id", "status": "success"|"failed", "logs", "error" }`
- `GET /status/{id}` → last known status (in-memory on executor; use deployment record in Laravel as source of truth for audits)
- `GET /logs/{id}` → plain text logs
- `POST /ssh-test` → `{ "ok": true }` or `{ "ok": false, "message": "..." }`
- `GET /health` → `200 ok` (no auth; bind to loopback / private network only)

## Security notes

- **SSH passwords are not supported** — keys only.
- **At rest:** Laravel `encrypted` casts for SSH keys, Git deploy keys, webhook secrets.
- **Executor network:** bind to `127.0.0.1:9090` or a private interface; firewall from the public internet. The Go process logs a warning at startup if `EXECUTOR_ADDR` binds all interfaces (`:9090`, `0.0.0.0:9090`, etc.).
- **Laravel-only API (optional):** set `EXECUTOR_ALLOWED_SOURCE_CIDRS` to a comma-separated list of CIDRs (or single IPs) for the control plane’s outbound address(es), e.g. `127.0.0.1/32` when Laravel and the executor share a host, or `10.0.2.5/32` for a private app server. The executor then returns **403** for `/deploy`, `/exec`, `/ssh-test`, `/status`, and `/logs` from any other client IP. **`GET /health` and `GET /ws/terminal` are not filtered** — the terminal WebSocket is opened from the user’s browser, so its source IP is not Laravel’s; rely on the one-time token + loopback/private bind for that path.
- **POST /exec:** arbitrary remote shell via JSON `script`. Set `EXECUTOR_EXEC_ENABLED=false` on the executor and `EXECUTOR_EXEC_ENABLED=false` in Laravel to disable it (returns 403 / short-circuits). Deployments still use `POST /deploy`. Disabling exec turns off metrics collection, file browser, and other features that run commands over SSH through this endpoint.
- **Commands:** transported as JSON string array; executor enforces max length and rejects null bytes. Owners choose arbitrary shell commands on their VPS (trusted-tenant model); avoid piping untrusted input into this field from other services.
- **Host keys:** optional per-server `ssh_known_hosts` (OpenSSH format, e.g. `ssh-keyscan` output). When set, the executor verifies the remote host key on every SSH connection; when empty, it still accepts any host key (backward compatible).

## Local development (contributors)

### Control plane

```bash
cd control-plane
cp .env.example .env   # set APP_KEY, DB, REDIS, EXECUTOR_*, MAIL_*
php artisan migrate
php artisan serve
php artisan queue:work redis
```

Set `EXECUTOR_URL` and `EXECUTOR_SHARED_SECRET` to match the Go process. Staff accounts can open **Platform health** under the admin area (`/admin/system`) to verify database, Redis, executor `/health`, mail driver, and Stripe. Use a real mail transport (not `log`) when testing team invitation emails locally.

### Executor

```bash
cd executor
export EXECUTOR_SHARED_SECRET=same-as-laravel
export EXECUTOR_ADDR=127.0.0.1:9090
go run ./cmd/executor
```

Use `EXECUTOR_ADDR=:9090` only when you intend to listen on every interface (e.g. executor on a separate host); pair with firewall or mTLS.

Build: `go build -o stackpilot-executor ./cmd/executor`

## Operational expectations

- Queue workers must run for async deploys (`QUEUE_CONNECTION=redis` recommended).
- Upload deploys require the VPS to reach the **signed** `file_url` (the control plane URL must be routable from the target server).
- Git deploys require `git`, `curl`, and `unzip` on the VPS image as used by the scripts.

## Engineering layout (Laravel)

- `app/Services/*` — orchestration (no fat controllers).
- `app/DataTransferObjects/DeployPayload.php` — executor payload shape.
- `app/Jobs/ExecuteDeploymentJob.php` — queue worker → executor HTTP call.
- `config/executor.php` — URL, secret, timeouts, upload limits.

## Engineering layout (Go)

- `cmd/executor/main.go` — HTTP server, auth, job store, `/health`.
- `internal/deploy` — payload validation + pipeline.
- `internal/sshclient` — SSH dial with retries, `bash -se` script execution.
- `internal/config` — environment-driven settings.
