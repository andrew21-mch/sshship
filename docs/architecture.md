# Architecture & reference

Deep-dive reference for contributors. For setup, start with the [README](../README.md).

- [How a deploy flows](#how-a-deploy-flows)
- [Control plane API](#control-plane-api)
- [Control plane ↔ executor contract](#control-plane--executor-contract)
- [Database schema (core tables)](#database-schema-core-tables)
- [Security model](#security-model)
- [Code layout](#code-layout)
- [Operational expectations](#operational-expectations)
- [Status: what exists and what doesn't](#status-what-exists-and-what-doesnt)

---

## How a deploy flows

```mermaid
sequenceDiagram
    participant U as User / ship CLI
    participant CP as Control plane (Laravel)
    participant Q as Queue
    participant EX as Executor (Go)
    participant VPS as User's server

    U->>CP: POST /api/v1/projects/{id}/deployments
    CP->>Q: enqueue ExecuteDeploymentJob
    Q->>EX: POST /deploy (Bearer shared secret)
    EX->>VPS: SSH: fetch source (git clone or signed .zip)
    EX->>VPS: SSH: run build commands in order
    EX->>VPS: SSH: docker compose up --build -d (Docker projects)
    EX-->>CP: status + logs
    CP-->>U: deployment status, live log
```

1. A user registers, verifies their email, and signs in (web session, or a Sanctum token for the API and CLI).
2. They add **servers** (SSH key auth only) and **projects** (Git, `.zip` upload, or Docker Compose).
3. A deploy enqueues `ExecuteDeploymentJob`, which builds a validated payload (`App\DataTransferObjects\DeployPayload`) and `POST`s it to the executor.
4. The executor connects with the server's key, prepares the source (Git via a deploy key written on the server, or `.zip` via a signed `file_url`), runs the build commands **sequentially**, and for Docker projects runs `docker compose up --build -d`.
5. The control plane stores the deployment status and log.

## Control plane API

Base URL: `/api/v1`. Authenticated routes take `Authorization: Bearer <token>` (create tokens under **Settings → API tokens**).

| Method | Path | Description |
| --- | --- | --- |
| `POST` | `/register` | Create an unverified account (HTTP 202); verify email before API access |
| `POST` | `/login` | Issue an API token for a verified account |
| `GET` | `/me` | Current user and plan features |
| `POST` | `/logout` | Revoke the current token |
| `GET` | `/monitoring/overview` | All servers with their latest metrics |
| `GET` | `/servers/{id}/metrics?range=1h\|6h\|24h\|7d\|30d` | Time series for charts |
| CRUD | `/servers` | Manage servers |
| `POST` | `/servers/{id}/test-ssh` | SSH handshake through the executor |
| CRUD | `/projects` | Manage projects |
| `POST` | `/projects/{id}/artifact` | Upload a `.zip` (max size from `UPLOAD_MAX_KB`) |
| `POST` | `/projects/{id}/deployments` | Queue a deployment |
| `GET` | `/projects/{id}/deployments[/{deployment}]` | Deployment history and logs |
| `POST` | `/webhooks/github/{project}` | GitHub `push` hook (HMAC SHA-256) |
| `POST` | `/webhooks/gitlab/{project}` | GitLab push hook (`X-Gitlab-Token`) |

The executor downloads upload artifacts from `GET /internal/artifacts/{project}`, a short-lived Laravel **signed URL** generated per deploy.

The full route list lives in [`control-plane/routes/api.php`](../control-plane/routes/api.php).

## Control plane ↔ executor contract

Every call carries `Authorization: Bearer <EXECUTOR_SHARED_SECRET>` (or `X-Executor-Secret`).

### `POST /deploy` (Git)

```json
{
  "deployment_id": "1",
  "host": "203.0.113.10",
  "port": 22,
  "ssh_user": "deploy",
  "ssh_private_key": "-----BEGIN OPENSSH PRIVATE KEY-----\n...",
  "ssh_known_hosts": "203.0.113.10 ssh-ed25519 AAAA...",
  "type": "git",
  "repo": "git@github.com:org/app.git",
  "branch": "main",
  "git_deploy_key": "-----BEGIN OPENSSH PRIVATE KEY-----\n...",
  "deploy_path": "/var/www/app",
  "commands": ["composer install --no-dev -o"],
  "wait": true
}
```

`ssh_known_hosts` is optional OpenSSH `known_hosts` text (for example `ssh-keyscan -p PORT HOST` output). When present, the executor pins the server's host key.

### `POST /deploy` (upload)

```json
{
  "deployment_id": "2",
  "type": "upload",
  "file_url": "https://control.example.com/internal/artifacts/1?expires=...&signature=...",
  "deploy_path": "/var/www/app",
  "commands": ["npm ci"],
  "host": "203.0.113.10",
  "port": 22,
  "ssh_user": "deploy",
  "ssh_private_key": "...",
  "wait": true
}
```

### Executor endpoints

| Endpoint | Returns |
| --- | --- |
| `POST /deploy` | `{ "job_id", "status": "success" \| "failed", "logs", "error" }` |
| `GET /status/{id}` | Last known status (in memory; the control plane's deployment record is the source of truth) |
| `GET /logs/{id}` | Plain-text log |
| `POST /ssh-test` | `{ "ok": true }` or `{ "ok": false, "message": "..." }` |
| `POST /exec` | Runs a script over SSH (metrics, file browser, etc.); disable with `EXECUTOR_EXEC_ENABLED=false` |
| `GET /ws/terminal` | Web terminal WebSocket (one-time token) |
| `GET /health` | `200 ok`, no auth |

## Database schema (core tables)

| Table | Purpose |
| --- | --- |
| `users` | Accounts |
| `personal_access_tokens` | Sanctum API tokens |
| `servers` | `host`, `port`, `ssh_user`, `ssh_private_key` (**encrypted**), optional `ssh_known_hosts` |
| `projects` | `deployment_type` (`git` \| `upload` \| `docker`), `repo_url`, `branch`, `upload_path`, `deploy_path`, `build_commands` (JSON), `git_deploy_key` (**encrypted**), `webhook_secret` (**encrypted**) |
| `deployments` | `status`, `executor_job_id`, `log`, `error_message`, timestamps |

Teams, billing, monitoring, alerts, backups and the rest live in [`control-plane/database/migrations`](../control-plane/database/migrations).

## Security model

- **SSH keys only.** Password authentication to servers is not supported.
- **Secrets at rest** (SSH keys, deploy keys, webhook secrets, env vars, backup credentials) are encrypted by `App\Casts\SecretsEncrypted`. New writes use the first available option:
  1. AWS KMS envelope encryption when `SSHSHIP_SECRETS_KMS_KEY_ID` is set
  2. libsodium with `SSHSHIP_SECRETS_KEY` (generate with `php artisan sshship:generate-secrets-key`)
  3. Laravel `Crypt` with `APP_KEY`

  Reads support every older format; `php artisan sshship:reencrypt-secrets` migrates existing rows.
- **Executor network.** Bind to `127.0.0.1:9090` or a private interface and firewall it from the internet. The executor logs a warning if `EXECUTOR_ADDR` binds all interfaces.
- **Restrict who can call the executor.** `EXECUTOR_ALLOWED_SOURCE_CIDRS` (comma-separated CIDRs or IPs, e.g. `127.0.0.1/32`) makes `/deploy`, `/exec`, `/ssh-test`, `/status` and `/logs` return **403** for any other source. `/health` and `/ws/terminal` are not filtered: the terminal is opened from the user's browser and is protected by a one-time token.
- **Remote exec.** `POST /exec` runs arbitrary shell on the user's server. Set `EXECUTOR_EXEC_ENABLED=false` on **both** the executor and the control plane to turn it off; deploys keep working, but metrics, the file browser and other SSH-driven features stop.
- **Build commands** are sent as a JSON string array; the executor enforces a maximum length and rejects null bytes. Owners run their own commands on their own servers (trusted-tenant model).
- **Host keys.** With `ssh_known_hosts` set on a server, every SSH connection verifies the host key; without it, any host key is accepted.
- **Optional mTLS** between the control plane and the executor: see the `EXECUTOR_TLS_*` settings in [`control-plane/.env.example`](../control-plane/.env.example).

Report vulnerabilities privately: see [SECURITY.md](../SECURITY.md).

## Code layout

### Control plane (`control-plane/`)

| Path | What lives there |
| --- | --- |
| `app/Services/` | Business logic and orchestration (controllers stay thin) |
| `app/DataTransferObjects/DeployPayload.php` | Shape of the payload sent to the executor |
| `app/Jobs/ExecuteDeploymentJob.php` | Queue job that calls the executor |
| `app/Casts/SecretsEncrypted.php` | Encryption for stored secrets |
| `config/sshship.php` | Product settings: secrets, security, support, metrics, billing |
| `config/executor.php` | Executor URL, secret, timeouts, upload limits |
| `routes/web.php`, `routes/api.php` | Dashboard and API routes |

### Executor (`executor/`)

| Path | What lives there |
| --- | --- |
| `cmd/executor/main.go` | HTTP server, auth, job store, `/health` |
| `internal/deploy` | Payload validation and the deploy pipeline |
| `internal/sshclient` | SSH dialing with retries, `bash -se` script execution |
| `internal/config` | Environment-driven settings |

## Operational expectations

- A queue worker must be running for deploys (`QUEUE_CONNECTION=redis` recommended in production).
- Upload deploys need the user's server to reach the control plane's signed `file_url`.
- Git deploys need `git`, `curl` and `unzip` on the user's server.

## Status: what exists and what doesn't

**Built:** teams and workspaces, Stripe billing (Cashier) plus local payment providers, plan-gated features (metrics, web SSH terminal, file browser, cron, database backups, environments, audit log with CSV export, API tokens, GitHub/GitLab webhooks), pull request preview environments, rollback to a previous Git SHA, zero-downtime symlink deploys (non-Docker), team invitations, onboarding checklist, and an admin-only platform health page at `/admin/system`.

**Not built yet:** blue/green deploys with traffic switching, building container images on the control plane (images build on the server via Compose), Prometheus scraping, automatic server provisioning (users bring their own servers).
