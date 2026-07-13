# OpenClaw (webhook receiver) deployment

Optional integration: a small HTTPS service that StackPilot can send deployment events to.

Part of [StackPilot / sshship.cloud](../README.md). Licensed under [AGPL-3.0-or-later](../LICENSE).

It implements:
- `GET /health` (200 OK)
- `POST /webhooks/sshship` (verifies `Authorization: Bearer $OPENCLAW_SHARED_SECRET`)

## Deploy on a separate server (recommended)

1) Copy this folder to the server:

```bash
scp -r openclaw user@openclaw-server:/opt/openclaw
```

2) On the server, install Docker + Compose plugin (Ubuntu/Debian):

```bash
sudo apt update
sudo apt install -y docker.io docker-compose-plugin
sudo systemctl enable --now docker
```

3) Configure env vars:

```bash
cd /opt/openclaw
cp .env.example .env
```

Edit `.env`:
- `PUBLIC_HOSTNAME`: the domain you point to this server (e.g. `openclaw.example.com`)
- `OPENCLAW_SHARED_SECRET`: a long random secret

4) Start:

```bash
docker compose up -d
```

5) Verify:

```bash
curl -i "https://$PUBLIC_HOSTNAME/health"
```

6) Configure sshship (control-plane `.env`):
- `OPENCLAW_BASE_URL="https://openclaw.example.com"`
- `OPENCLAW_SHARED_SECRET="same secret"`

Then enable **Admin → OpenClaw**.

## Event format

sshship sends:

```json
{
  "type": "deployment.started|deployment.succeeded|deployment.failed",
  "payload": { "..." : "..." }
}
```

## License

[AGPL-3.0-or-later](../LICENSE)
