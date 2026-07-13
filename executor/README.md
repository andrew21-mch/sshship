# StackPilot executor

Go HTTP service that connects to customer VPS instances over SSH and runs the deploy pipeline: **Source → Prepare → Execute**.

Part of [StackPilot / sshship.cloud](../README.md). Licensed under [AGPL-3.0-or-later](../LICENSE).

## Responsibilities

- `POST /deploy` — Git clone, `.zip` fetch, build commands, Docker Compose
- `POST /ssh-test` — verify SSH credentials
- `POST /exec` — remote shell scripts (metrics, file browser, migrations; optional)
- `GET /ws/terminal` — browser web SSH (token-gated)
- `GET /health` — liveness (no auth; bind to loopback only)

The Laravel control plane authenticates with `Authorization: Bearer <EXECUTOR_SHARED_SECRET>`.

## Local development

```bash
cd executor
export EXECUTOR_SHARED_SECRET=same-as-laravel
export EXECUTOR_ADDR=127.0.0.1:9090
go run ./cmd/executor
```

Build a binary:

```bash
go build -o sshship-executor ./cmd/executor
```

## Configuration (environment)

| Variable | Description |
| --- | --- |
| `EXECUTOR_SHARED_SECRET` | Shared bearer token (required) |
| `EXECUTOR_ADDR` | Listen address (default `127.0.0.1:9090`) |
| `EXECUTOR_ALLOWED_SOURCE_CIDRS` | Comma-separated CIDRs allowed to call protected routes |
| `EXECUTOR_EXEC_ENABLED` | Set `false` to disable `/exec` (and dependent control-plane features) |
| `EXECUTOR_MAX_CONCURRENT_JOBS` | Deploy concurrency limit |

See [deploy/systemd/sshship-executor.env.example](../deploy/systemd/sshship-executor.env.example) for production examples.

## Layout

| Path | Purpose |
| --- | --- |
| `cmd/executor/main.go` | HTTP server, auth, routes, job store |
| `internal/deploy/` | Payload validation and deploy pipeline |
| `internal/sshclient/` | SSH dial, retries, script execution |
| `internal/config/` | Environment-driven settings |

## Security

- Bind to `127.0.0.1` or a private interface; never expose unauthenticated endpoints to the public internet.
- Set `EXECUTOR_ALLOWED_SOURCE_CIDRS` when the control plane is on a different host.
- Disabling `EXECUTOR_EXEC_ENABLED` reduces attack surface; deployments still work via `/deploy`.

Full notes: [root README — Security](../README.md#security-notes).

## Tests

```bash
go test ./...
go vet ./...
```

## License

[AGPL-3.0-or-later](../LICENSE)
