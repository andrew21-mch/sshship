import { Link } from 'react-router-dom';
import type { OverviewServer } from '../api/types';
import { asMetricNumber, formatPct, usageColor } from '../lib/colors';
import { MiniSparkline } from './MiniSparkline';

interface Props {
  server: OverviewServer;
  index?: number;
}

function healthOf(server: OverviewServer): { label: string; className: string } {
  if (!server.latest) return { label: 'Quiet', className: 'status-pill-muted' };
  const m = Math.max(
    asMetricNumber(server.latest.cpu) ?? 0,
    asMetricNumber(server.latest.ram_pct) ?? 0,
    asMetricNumber(server.latest.disk_pct) ?? 0,
  );
  if (m >= 85) return { label: 'Critical', className: 'status-pill-crit' };
  if (m >= 60) return { label: 'Elevated', className: 'status-pill-warn' };
  return { label: 'Healthy', className: 'status-pill-ok' };
}

export function ServerOverviewCard({ server, index = 0 }: Props) {
  const latest = server.latest;
  const health = healthOf(server);
  const href = `/servers/${server.public_id || server.id}`;

  return (
    <article
      className="group server-card card-hover relative overflow-hidden rounded-xl border border-[#2a2d33] bg-[#111214]/90 outline-none"
      style={{ animationDelay: `${Math.min(index, 8) * 45}ms` }}
    >
      <div className="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-sky-400/90 via-cyan-500/40 to-transparent" aria-hidden />
      <div className="border-b border-[#2a2d33]/80 px-4 py-3">
        <div className="flex items-start justify-between gap-2">
          <div className="min-w-0">
            <Link
              to={href}
              className="block truncate font-display text-[15px] font-semibold tracking-tight text-slate-100 no-underline transition-colors hover:text-sky-100 hover:no-underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40"
            >
              {server.name}
            </Link>
            <div className="mt-0.5 font-mono truncate text-[11px] text-slate-600">
              {server.host}:{server.port}
            </div>
            {server.provider_label && server.provider_label !== 'Unknown' ? (
              <div className="mt-1 text-[11px] text-slate-500">{server.provider_label}</div>
            ) : null}
          </div>
          <span className={`status-pill shrink-0 ${health.className}`}>{health.label}</span>
        </div>
        {server.group ? (
          <p className="m-0 mt-2 text-[10px] font-medium uppercase tracking-wider text-slate-600">{server.group.name}</p>
        ) : null}
      </div>

      <Link to={href} className="block px-4 py-3 text-inherit no-underline hover:no-underline">
        {latest ? (
          <div className="grid grid-cols-3 gap-2">
            {(
              [
                ['CPU', latest.cpu],
                ['RAM', latest.ram_pct],
                ['Disk', latest.disk_pct],
              ] as const
            ).map(([label, raw]) => {
              const value = asMetricNumber(raw) ?? 0;
              return (
              <div key={label} className="rounded-lg border border-[#2a2d33]/80 bg-[#0b0c0e]/70 px-2 py-2 text-center">
                <div className="text-[10px] uppercase tracking-wide text-slate-600">{label}</div>
                <div className="font-mono mt-0.5 text-lg font-semibold tabular-nums" style={{ color: usageColor(value) }}>
                  {formatPct(value)}
                  <span className="text-[11px] text-slate-600">%</span>
                </div>
                <div className="mt-1.5 h-1 overflow-hidden rounded-full bg-[#1a1c20]">
                  <span
                    className="block h-full rounded-full transition-[width] duration-500"
                    style={{ width: `${Math.min(value, 100)}%`, background: usageColor(value) }}
                  />
                </div>
              </div>
              );
            })}
          </div>
        ) : (
          <p className="m-0 text-sm text-slate-500">No metrics yet — ensure the scheduler is collecting.</p>
        )}

        <div className="mt-3 border-t border-[#2a2d33]/60 pt-2">
          <MiniSparkline points={server.sparkline} height={44} />
        </div>
      </Link>

      <div className="flex flex-wrap items-center justify-between gap-2 border-t border-[#2a2d33]/60 px-4 py-2.5">
        {latest ? (
          <p className="m-0 text-[10px] text-slate-600">
            Sampled {new Date(latest.recorded_at).toLocaleTimeString()}
          </p>
        ) : (
          <span />
        )}
        <div className="flex flex-wrap gap-1">
          <Link to={`${href}#setup`} className="quick-chip">
            Setup
          </Link>
          <Link to={`${href}#rules`} className="quick-chip">
            Rules
          </Link>
          <Link to={`${href}#watches`} className="quick-chip">
            Watches
          </Link>
        </div>
      </div>
    </article>
  );
}
