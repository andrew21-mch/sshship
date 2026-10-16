import { useQuery } from '@tanstack/react-query';
import { fetchServerFilesystems, fetchServerRuntime } from '../api/client';
import type { FilesystemMount, RuntimeDockerItem } from '../api/types';
import { useAuth } from '../context/AuthContext';
import { usageColor } from '../lib/colors';
import { DashboardPanel } from './DashboardPanel';

interface Props {
  serverRef: string;
  refreshMs: number | false;
}

function formatGb(n: number | null | undefined): string {
  if (n == null || Number.isNaN(n)) return '—';
  return n >= 100 ? `${Math.round(n)} GB` : `${n.toFixed(1)} GB`;
}

function formatGrowth(n: number | null | undefined): string {
  if (n == null || Number.isNaN(n)) return '—';
  const sign = n > 0 ? '+' : '';
  return `${sign}${n.toFixed(2)} GB/day`;
}

function formatEta(days: number | null | undefined): string {
  if (days == null || Number.isNaN(days)) return '—';
  if (days < 1) return '< 1 day';
  if (days < 2) return `${days.toFixed(1)} days`;
  if (days >= 100) return `${Math.round(days)} days`;
  return `${days.toFixed(1)} days`;
}

function etaColor(days: number | null | undefined, trend: string | null | undefined): string {
  if (trend !== 'growing' || days == null) return '#64748b';
  if (days <= 7) return '#ef4444';
  if (days <= 14) return '#f59e0b';
  return '#94a3b8';
}

function trendLabel(trend: string | null | undefined): string {
  switch (trend) {
    case 'growing':
      return 'Growing';
    case 'stable':
      return 'Stable';
    case 'shrinking':
      return 'Shrinking';
    case 'insufficient_data':
      return 'Collecting';
    default:
      return trend ? trend.replace(/_/g, ' ') : '—';
  }
}

function sortMounts(mounts: FilesystemMount[]): FilesystemMount[] {
  return [...mounts].sort((a, b) => {
    const aEta = a.days_until_full;
    const bEta = b.days_until_full;
    if (aEta != null || bEta != null) {
      if (aEta == null) return 1;
      if (bEta == null) return -1;
      if (aEta !== bEta) return aEta - bEta;
    }
    return String(a.mount ?? '').localeCompare(String(b.mount ?? ''));
  });
}

function containerName(c: RuntimeDockerItem): string {
  return (c.name ?? '').replace(/^\//, '') || '—';
}

export function FilesystemPanel({ serverRef, refreshMs }: Props) {
  const { features } = useAuth();
  const dockerMonitoring = Boolean(features?.docker_monitoring);

  const { data, isLoading, error } = useQuery({
    queryKey: ['filesystems', serverRef],
    queryFn: () => fetchServerFilesystems(serverRef),
    enabled: Boolean(serverRef),
    refetchInterval: refreshMs,
    staleTime: 30_000,
  });

  const runtime = useQuery({
    queryKey: ['runtime', serverRef],
    queryFn: () => fetchServerRuntime(serverRef),
    enabled: Boolean(serverRef && dockerMonitoring),
    refetchInterval: refreshMs,
    staleTime: 30_000,
  });

  const mounts = sortMounts(data?.filesystems ?? []);
  const growingSoon = mounts.filter(
    (m) => m.trend === 'growing' && m.days_until_full != null && m.days_until_full <= 14,
  );

  const dockerItems = runtime.data?.docker?.items ?? [];
  const diskSummary = runtime.data?.docker?.disk_summary ?? [];
  const showDockerDisk =
    dockerMonitoring && runtime.data?.live && runtime.data.docker.installed && dockerItems.length > 0;

  return (
    <DashboardPanel
      title="Filesystems"
      subtitle={
        data?.recorded_at
          ? `as of ${new Date(data.recorded_at).toLocaleString()} · growth forecast`
          : 'per-mount usage + growth forecast'
      }
      accent="disk"
    >
      {error ? (
        <p className="m-0 text-sm text-red-300">{(error as Error).message}</p>
      ) : isLoading ? (
        <div className="space-y-3">
          {Array.from({ length: 3 }).map((_, i) => (
            <div key={i} className="h-10 animate-pulse rounded bg-[#15171a]" />
          ))}
        </div>
      ) : mounts.length === 0 ? (
        <p className="m-0 text-sm text-slate-500">
          No filesystem samples yet — wait for the next metrics collect. Growth forecasts appear after a few daily
          snapshots.
        </p>
      ) : (
        <>
          {growingSoon.length > 0 ? (
            <div className="mb-3 rounded-lg border border-amber-500/30 bg-amber-500/5 px-3 py-2">
              <p className="m-0 text-[11px] font-medium text-amber-200">
                {growingSoon.length === 1
                  ? `${growingSoon[0].mount} may fill in ~${formatEta(growingSoon[0].days_until_full)}`
                  : `${growingSoon.length} mounts projected to fill within 14 days`}
              </p>
            </div>
          ) : null}

          <p className="mb-2 m-0 text-[10px] uppercase tracking-wider text-slate-600">Host mounts</p>
          <ul className="m-0 list-none space-y-3 p-0">
            {mounts.map((m, i) => {
              const pct = m.use_percent ?? 0;
              const key = `${m.mount ?? m.fs ?? i}`;
              const hasGrowth = m.growth_gb_per_day != null || m.trend != null;
              return (
                <li key={key}>
                  <div className="mb-1 flex flex-wrap items-baseline justify-between gap-2">
                    <div className="min-w-0">
                      <span className="font-mono text-xs font-medium text-slate-200">{m.mount ?? '—'}</span>
                      {m.fs ? (
                        <span className="ml-2 truncate font-mono text-[10px] text-slate-600">{m.fs}</span>
                      ) : null}
                    </div>
                    <span className="font-mono text-xs tabular-nums text-slate-400">
                      {formatGb(m.used_gb)} / {formatGb(m.size_gb)}
                      <span className="ml-2 font-semibold" style={{ color: usageColor(pct) }}>
                        {pct.toFixed(0)}%
                      </span>
                    </span>
                  </div>
                  <div className="h-1.5 overflow-hidden rounded-full bg-[#1a1c20]">
                    <span
                      className="block h-full rounded-full transition-[width] duration-500 ease-out"
                      style={{ width: `${Math.min(Math.max(pct, 0), 100)}%`, background: usageColor(pct) }}
                    />
                  </div>
                  <div className="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 font-mono text-[10px] text-slate-600">
                    {m.avail_gb != null ? <span>{formatGb(m.avail_gb)} available</span> : null}
                    {hasGrowth ? (
                      <>
                        {m.growth_gb_per_day != null ? (
                          <span className="text-slate-500">{formatGrowth(m.growth_gb_per_day)}</span>
                        ) : null}
                        <span style={{ color: etaColor(m.days_until_full ?? null, m.trend) }}>
                          {m.trend === 'growing' && m.days_until_full != null
                            ? `~${formatEta(m.days_until_full)} to full`
                            : trendLabel(m.trend)}
                        </span>
                        {m.full_at && m.trend === 'growing' ? (
                          <span className="text-slate-600">~{m.full_at}</span>
                        ) : null}
                        {m.confidence && m.trend !== 'insufficient_data' ? (
                          <span className="uppercase tracking-wider text-slate-700">· {m.confidence}</span>
                        ) : null}
                      </>
                    ) : (
                      <span className="text-slate-700">Collecting daily history…</span>
                    )}
                  </div>
                  {m.message && m.trend === 'growing' ? (
                    <p className="m-0 mt-1 text-[10px] leading-snug text-slate-600">{m.message}</p>
                  ) : null}
                </li>
              );
            })}
          </ul>

          {showDockerDisk ? (
            <div className="mt-5 border-t border-[#2a2d33] pt-4">
              <p className="m-0 text-[10px] uppercase tracking-wider text-slate-600">Docker containers</p>
              <p className="mt-1 mb-3 m-0 text-[11px] leading-snug text-slate-500">
                Containers share the host mounts above. Writable = unique data; virtual includes image layers
                (shared, so totals can exceed the disk).
              </p>

              {diskSummary.length > 0 ? (
                <div className="mb-3 flex flex-wrap gap-2">
                  {diskSummary.map((row) => (
                    <div
                      key={row.type}
                      className="rounded-md border border-[#2a2d33] bg-[#0b0c0e]/80 px-2.5 py-1.5"
                    >
                      <p className="m-0 text-[10px] uppercase tracking-wider text-slate-600">{row.type}</p>
                      <p className="m-0 mt-0.5 font-mono text-xs text-slate-200">{row.size ?? '—'}</p>
                      {row.reclaimable ? (
                        <p className="m-0 mt-0.5 text-[10px] text-slate-600">reclaim {row.reclaimable}</p>
                      ) : null}
                    </div>
                  ))}
                </div>
              ) : null}

              <div className="observatory-scroll overflow-x-auto">
                <table className="w-full min-w-[420px] border-collapse text-left text-xs">
                  <thead>
                    <tr className="border-b border-slate-800 text-[10px] uppercase tracking-wide text-slate-500">
                      <th className="px-1 py-2 font-medium">Container</th>
                      <th className="px-1 py-2 font-medium">State</th>
                      <th className="px-1 py-2 font-medium text-right">Writable</th>
                      <th className="px-1 py-2 font-medium text-right">Virtual</th>
                    </tr>
                  </thead>
                  <tbody>
                    {dockerItems.map((c, i) => {
                      const name = containerName(c);
                      return (
                        <tr key={c.id ?? `${name}-${i}`} className="border-b border-slate-800/50">
                          <td className="px-1 py-2">
                            <div className="font-medium text-slate-200">{name}</div>
                            <div className="truncate font-mono text-[10px] text-slate-600">{c.image ?? ''}</div>
                          </td>
                          <td className="px-1 py-2 text-slate-400">{c.state ?? c.status ?? '—'}</td>
                          <td className="px-1 py-2 text-right font-mono tabular-nums text-slate-300">
                            {c.size_rw ?? '—'}
                          </td>
                          <td className="px-1 py-2 text-right font-mono tabular-nums text-slate-500">
                            {c.size_virtual ?? '—'}
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            </div>
          ) : dockerMonitoring && runtime.isFetching ? (
            <p className="mt-4 m-0 text-[11px] text-slate-600">Loading container disk usage…</p>
          ) : null}
        </>
      )}
    </DashboardPanel>
  );
}
