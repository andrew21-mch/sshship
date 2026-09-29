import { Link } from 'react-router-dom';
import type { OverviewServer } from '../api/types';
import { usageColor } from '../lib/colors';
import { MiniSparkline } from './MiniSparkline';

interface Props {
  server: OverviewServer;
}

function StatPeek({ label, value }: { label: string; value: number }) {
  return (
    <div className="rounded border border-[#2a2d33] bg-[#0b0c0e]/90 px-2 py-2 text-center">
      <div className="text-[10px] uppercase tracking-wide text-slate-600">{label}</div>
      <div className="font-mono text-sm font-semibold tabular-nums" style={{ color: usageColor(value) }}>
        {value.toFixed(0)}%
      </div>
    </div>
  );
}

export function ServerOverviewCard({ server }: Props) {
  const latest = server.latest;

  return (
    <Link
      to={`/servers/${server.id}`}
      className="group dashboard-panel card-hover relative block overflow-hidden rounded-lg border border-[#2a2d33] bg-[#111214]/90 text-inherit no-underline outline-none hover:no-underline focus-visible:ring-2 focus-visible:ring-sky-500/40 focus-visible:ring-offset-2 focus-visible:ring-offset-[#0b0c0e]"
    >
      <div className="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-sky-500/80 via-sky-500/30 to-transparent" aria-hidden />
      <div className="border-b border-[#2a2d33]/80 px-4 py-2.5">
        <div className="flex justify-between gap-2">
          <div className="min-w-0">
            <div className="truncate font-semibold text-slate-100 transition-colors group-hover:text-sky-100">{server.name}</div>
            <div className="font-mono truncate text-[11px] text-slate-600">
              {server.host}:{server.port}
            </div>
          </div>
          {latest ? (
            <div className="shrink-0 text-right text-[10px] text-slate-600">
              {new Date(latest.recorded_at).toLocaleTimeString()}
            </div>
          ) : null}
        </div>
      </div>

      <div className="px-4 py-3">
        {latest ? (
          <>
            <div className="flex items-end justify-between gap-3">
              <div>
                <p className="m-0 text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-600">CPU</p>
                <p className="font-mono m-0 text-2xl font-semibold tabular-nums text-slate-50" style={{ color: usageColor(latest.cpu) }}>
                  {latest.cpu.toFixed(0)}
                  <span className="text-sm text-slate-600">%</span>
                </p>
              </div>
              <div className="text-right text-[11px] text-slate-600">
                <div>
                  RAM{' '}
                  <span className="font-mono font-medium tabular-nums" style={{ color: usageColor(latest.ram_pct) }}>
                    {latest.ram_pct.toFixed(0)}%
                  </span>
                </div>
                <div>
                  Disk{' '}
                  <span className="font-mono font-medium tabular-nums" style={{ color: usageColor(latest.disk_pct) }}>
                    {latest.disk_pct.toFixed(0)}%
                  </span>
                </div>
              </div>
            </div>
          </>
        ) : (
          <p className="m-0 text-sm text-slate-500">No metrics yet — ensure the scheduler is collecting on this server.</p>
        )}

        <div className="mt-3 border-t border-[#2a2d33]/60 pt-2">
          <MiniSparkline points={server.sparkline} height={52} />
        </div>
      </div>

      {latest ? (
        <div
          className="pointer-events-none absolute inset-0 flex items-end justify-center bg-gradient-to-t from-[#0b0c0e]/95 via-[#0b0c0e]/35 to-transparent p-4 opacity-0 transition-opacity duration-200 group-hover:opacity-100 group-focus-visible:opacity-100"
          aria-hidden
        >
          <div className="grid w-full grid-cols-3 gap-2 text-xs">
            <StatPeek label="CPU" value={latest.cpu} />
            <StatPeek label="RAM" value={latest.ram_pct} />
            <StatPeek label="Disk" value={latest.disk_pct} />
          </div>
        </div>
      ) : null}
    </Link>
  );
}
