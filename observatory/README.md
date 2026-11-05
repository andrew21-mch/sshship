# Observatory

Standalone React app for sshship **server metrics** — Grafana-style charts and multi-server overview. It talks to the Laravel control plane over `/api/v1` (Sanctum bearer tokens). The dashboard “Open Observatory” button and `ship observatory` both open this app through a one-time sign-in link.

## Prerequisites

- Node 20+
- Running control plane (`control-plane/`) with metrics collection enabled on your plan

## Local development

1. Start Laravel (from `control-plane/`):

   ```bash
   php artisan serve
   ```

2. Allow Observatory origin in Laravel `.env` (if not using the Vite proxy):

   ```env
   CORS_ALLOWED_ORIGINS=http://localhost:5173,http://127.0.0.1:5173
   ```

3. Install and run Observatory:

   ```bash
   cd observatory
   cp .env.example .env
   npm install
   npm run dev
   ```

4. Open http://localhost:5173 and sign in with the same **email and password** as the main dashboard.

   Optional in `.env`: `VITE_DASHBOARD_URL=http://127.0.0.1:8000` for “Forgot password?” and dashboard links.

   **After `php artisan db:seed`:** `test@example.com` / `password` (factory default — see `DatabaseSeeder`).

## Authentication behavior

- Sign-in calls `POST /api/v1/login`; Sanctum **Bearer** token is stored in `localStorage`.
- **`GET /api/v1/me`** validates the session on load and when the tab regains focus.
- **`POST /api/v1/logout`** revokes the token and clears local storage.
- **401** responses clear the session and send you back to sign-in.

## Production

Build static assets and serve them with nginx (subdomain preferred). Vite bakes `VITE_*` at build time.

```bash
cd observatory
cp .env.example .env.production   # or let deploy/scripts/build-observatory.sh write it
# .env.production
#   VITE_API_BASE_URL=https://sshship.cloud
#   VITE_DASHBOARD_URL=https://sshship.cloud
npm ci
npm run build
```

Publish `dist/` (one-VPS layout: `/var/www/sshship/observatory/dist`). On the control plane:

```env
CORS_ALLOWED_ORIGINS=https://observatory.sshship.cloud
OBSERVATORY_URL=https://observatory.sshship.cloud
```

Observatory uses Sanctum **Bearer** tokens — `SANCTUM_STATEFUL_DOMAINS` is not required. Enable CORS for the Observatory origin, then `php artisan config:clear`.

### Deploy with the one-VPS scripts (opt-in)

Default installs **skip** Observatory. Pass `--with-observatory` (persisted in `/etc/sshship/deploy.conf` as `SSHSHIP_WITH_OBSERVATORY=true`):

```bash
sudo bash deploy/install-one-vps.sh --domain sshship.cloud --db-password '...' --with-observatory
# later:
sudo bash deploy/update-production.sh --with-observatory
```

Self-hosted: use `--domain yourdomain.com` instead of `sshship.cloud`.

Then enable nginx using [`deploy/nginx/observatory.conf.example`](../deploy/nginx/observatory.conf.example) (`observatory.sshship.cloud`, or `observatory.<your-domain>`). Path `/observatory/` needs a custom Vite `base` — prefer subdomain.

Full notes: [`deploy/README.md`](../deploy/README.md#observatory-optional).

## Premium / Grafana-style features

Visual language follows **Grafana** / **Prometheus** dark dashboards (not generic admin UI):

- **Canvas** — Deep charcoal base (`#0b0c0e`) with a subtle dot grid behind the main content; chart panels use a light line grid.
- **Panels** — `DashboardPanel` cards with thin top accent lines (CPU/RAM/disk/I/O colors), uppercase panel titles, optional subtitle, and a panel menu placeholder.
- **Stat row** — Server detail opens with Grafana-style **stat panels** (`StatPanel`): monospace values, unit suffixes, green/yellow/red threshold coloring, and mini sparklines.
- **Time & refresh** — **TopBar** holds breadcrumb (left) and **time range + refresh** (right, Grafana pattern). `TimeRangeBar`: Last 1h → 30d; `RefreshControl`: 15s / 30s / 60s / **Off** (persisted in `localStorage`).
- **Charts** — Lazy-loaded ECharts with the global **`observatory-dark`** theme: inside + slider **dataZoom**, crosshair tooltips for all series, legend toggle, toolbox (restore, save PNG). Smooth updates on refresh (`lazyUpdate`, no flicker). **Fullscreen** modal on server detail charts.
- **Overview** — Stat-style cards (large CPU + sparkline, RAM/disk peek), hover elevation, quick CPU/RAM/Disk overlay, shimmer skeletons while loading.
- **Compare** — Two utilization panels side-by-side with **linked dataZoom** (brush/zoom one chart to sync the other).

Shared building blocks live under `src/components/`: `DashboardPanel`, `StatPanel`, `TimeRangeBar`, `RefreshControl`, `MetricChart`, `ChartFullscreenModal`. Page toolbars register via `src/context/ToolbarContext.tsx`.

## Interactive features (summary)

- **Live refresh** — Overview and server detail (1h/6h ranges) honor the refresh control; “Last updated” pulses when new data arrives.
- **Performance** — `echarts-for-react` is lazy-loaded; ECharts is split into its own chunk.

## Feature matrix

| Area | Observatory | Control plane (manage) |
|------|-------------|-------------------------|
| **Auth** | Email + password (`POST /api/v1/login`) | Same user account |
| **Metrics overview** | Server cards, sparklines, live refresh | Monitoring index |
| **Server detail** | Charts, runtime, **alert rules**, **systemd watches**, **log alerts**, **setup wizard**, collect-now | SSH / files / deploys; deep-links into Observatory when `OBSERVATORY_URL` is set |
| **Compare** | Side-by-side utilization, linked dataZoom | — |
| **Uptime** | Check list + detail (24h status bar, latency chart, probe log) | `/uptime` CRUD |
| **Alerts** | Recent notifications + per-server infra/log rules | Alert delivery preferences |
| **Servers index** | Grid of overview cards | Servers list |
| **Account** | Plan, session, dashboard links | Account settings |

Deep-links from the dashboard server page: `/servers/{public_id}#rules`, `#watches`, `#setup`, `#log-alerts`.

## API surface used

| Method | Path |
|--------|------|
| POST | `/api/v1/login` |
| POST | `/api/v1/logout` |
| GET | `/api/v1/me` |
| GET | `/api/v1/monitoring/overview` |
| GET | `/api/v1/monitoring/alerts/recent?limit=20` |
| GET | `/api/v1/monitoring/uptime` |
| GET | `/api/v1/monitoring/uptime/{id}` |
| GET | `/api/v1/servers/{id}/metrics?range=1h\|6h\|24h\|7d\|30d` |
| GET | `/api/v1/servers/{id}/runtime` | Docker, PM2, systemd watches, top processes |
| GET/POST/PUT/DELETE | `/api/v1/servers/{id}/alert-rules` | Infra alert rules |
| GET/POST/PUT/DELETE | `/api/v1/servers/{id}/systemd-watches` | systemd watches |
| GET/POST/PUT/DELETE | `/api/v1/servers/{id}/log-alerts` | Log-pattern alerts |
| POST | `/api/v1/servers/{id}/collect-metrics` | Collect metrics now |
| GET/POST | `/api/v1/servers/{id}/monitoring/suggestions` · `…/apply` | Setup wizard |
| GET | `/api/v1/servers/{id}/runtime/journal-logs` | systemd journal peek |
| GET | `/api/v1/servers/{id}/runtime/{docker,pm2,journal}-logs/download` | Download log snapshot |
| GET | `/api/v1/servers/{id}/runtime/{docker,pm2,journal}-logs/stream` | Live SSE stream (`deploy`/`admin`) |

## Demo steps

1. Seed or use an account with at least one server and metrics on a paid plan (`starter`+).
2. `php artisan serve` in `control-plane/`; optional: create uptime checks under **Monitoring → Uptime**.
3. `npm run dev` in `observatory/`; sign in with the same email/password.
4. **Overview** — confirm server cards, refresh interval, and **Recent alerts** panel.
5. Open a **server** — stat row, charts, time range bar, refresh (1h/6h), fullscreen, **Runtime** (Docker / PM2 / systemd / top processes; live SSH on Pro+ `docker_monitoring`).
6. **Compare** — pick two servers; zoom one chart and confirm the other follows.
7. **Uptime** — list checks; open one for 24h bar + latency chart.
8. **Servers** — alternate entry to server dashboards.
9. **Account** — plan label matches API `/me`.

## License

AGPL-3.0-or-later (same as the rest of sshship).
