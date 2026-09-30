import { usageColor } from '../lib/colors';
import type { OverviewServer } from '../api/types';

interface Props {
  servers: OverviewServer[];
  alertCount?: number;
}

function healthOf(server: OverviewServer): 'ok' | 'warn' | 'crit' | 'unknown' {
  if (!server.latest) return 'unknown';
  const m = Math.max(server.latest.cpu, server.latest.ram_pct, server.latest.disk_pct);
  if (m >= 85) return 'crit';
  if (m >= 60) return 'warn';
  return 'ok';
}

export function FleetHealthStrip({ servers, alertCount = 0 }: Props) {
  const withMetrics = servers.filter((s) => s.latest);
  const avgCpu =
    withMetrics.length > 0
      ? withMetrics.reduce((sum, s) => sum + (s.latest?.cpu ?? 0), 0) / withMetrics.length
      : null;
  const avgRam =
    withMetrics.length > 0
      ? withMetrics.reduce((sum, s) => sum + (s.latest?.ram_pct ?? 0), 0) / withMetrics.length
      : null;
  const hottest = withMetrics
    .slice()
    .sort(
      (a, b) =>
        Math.max(b.latest!.cpu, b.latest!.ram_pct, b.latest!.disk_pct) -
        Math.max(a.latest!.cpu, a.latest!.ram_pct, a.latest!.disk_pct),
    )[0];
  const hotPct = hottest?.latest
    ? Math.max(hottest.latest.cpu, hottest.latest.ram_pct, hottest.latest.disk_pct)
    : null;

  const counts = { ok: 0, warn: 0, crit: 0, unknown: 0 };
  for (const s of servers) counts[healthOf(s)] += 1;

  return (
    <div className="fleet-strip grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
      <div className="fleet-tile" style={{ animationDelay: '0ms' }}>
        <p className="fleet-label">Fleet</p>
        <p className="fleet-value font-display">
          {servers.length}
          <span className="fleet-unit">servers</span>
        </p>
        <div className="mt-3 flex flex-wrap gap-1.5">
          {counts.crit > 0 ? (
            <span className="status-pill status-pill-crit">{counts.crit} critical</span>
          ) : null}
          {counts.warn > 0 ? (
            <span className="status-pill status-pill-warn">{counts.warn} elevated</span>
          ) : null}
          {counts.ok > 0 ? <span className="status-pill status-pill-ok">{counts.ok} healthy</span> : null}
          {counts.unknown > 0 ? (
            <span className="status-pill status-pill-muted">{counts.unknown} quiet</span>
          ) : null}
        </div>
      </div>

      <div className="fleet-tile" style={{ animationDelay: '60ms' }}>
        <p className="fleet-label">Avg CPU</p>
        <p className="fleet-value font-mono" style={avgCpu != null ? { color: usageColor(avgCpu) } : undefined}>
          {avgCpu != null ? avgCpu.toFixed(0) : '—'}
          {avgCpu != null ? <span className="fleet-unit">%</span> : null}
        </p>
        <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-[#1a1c20]">
          <span
            className="block h-full rounded-full transition-[width] duration-700 ease-out"
            style={{
              width: `${Math.min(avgCpu ?? 0, 100)}%`,
              background: avgCpu != null ? usageColor(avgCpu) : '#334155',
            }}
          />
        </div>
      </div>

      <div className="fleet-tile" style={{ animationDelay: '120ms' }}>
        <p className="fleet-label">Avg memory</p>
        <p className="fleet-value font-mono" style={avgRam != null ? { color: usageColor(avgRam) } : undefined}>
          {avgRam != null ? avgRam.toFixed(0) : '—'}
          {avgRam != null ? <span className="fleet-unit">%</span> : null}
        </p>
        <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-[#1a1c20]">
          <span
            className="block h-full rounded-full transition-[width] duration-700 ease-out"
            style={{
              width: `${Math.min(avgRam ?? 0, 100)}%`,
              background: avgRam != null ? usageColor(avgRam) : '#334155',
            }}
          />
        </div>
      </div>

      <div className="fleet-tile" style={{ animationDelay: '180ms' }}>
        <p className="fleet-label">{alertCount > 0 ? 'Open pressure' : 'Hottest host'}</p>
        {alertCount > 0 ? (
          <p className="fleet-value font-display text-amber-300">
            {alertCount}
            <span className="fleet-unit">alerts</span>
          </p>
        ) : hottest && hotPct != null ? (
          <>
            <p className="fleet-value font-mono truncate" style={{ color: usageColor(hotPct) }}>
              {hotPct.toFixed(0)}
              <span className="fleet-unit">%</span>
            </p>
            <p className="m-0 mt-2 truncate text-xs text-slate-500">{hottest.name}</p>
          </>
        ) : (
          <p className="fleet-value font-display text-slate-500">—</p>
        )}
      </div>
    </div>
  );
}
