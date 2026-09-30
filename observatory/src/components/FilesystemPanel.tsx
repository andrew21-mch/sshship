import { useQuery } from '@tanstack/react-query';
import { fetchServerFilesystems } from '../api/client';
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

export function FilesystemPanel({ serverRef, refreshMs }: Props) {
  const { data, isLoading, error } = useQuery({
    queryKey: ['filesystems', serverRef],
    queryFn: () => fetchServerFilesystems(serverRef),
    enabled: Boolean(serverRef),
    refetchInterval: refreshMs,
    staleTime: 30_000,
  });

  const mounts = data?.filesystems ?? [];

  return (
    <DashboardPanel
      title="Filesystems"
      subtitle={
        data?.recorded_at
          ? `as of ${new Date(data.recorded_at).toLocaleString()}`
          : 'per-mount usage'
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
        <p className="m-0 text-sm text-slate-500">No filesystem samples yet — wait for the next metrics collect.</p>
      ) : (
        <ul className="m-0 list-none space-y-3 p-0">
          {mounts.map((m, i) => {
            const pct = m.use_percent ?? 0;
            const key = `${m.mount ?? m.fs ?? i}`;
            return (
              <li key={key}>
                <div className="mb-1 flex flex-wrap items-baseline justify-between gap-2">
                  <div className="min-w-0">
                    <span className="font-mono text-xs font-medium text-slate-200">{m.mount ?? '—'}</span>
                    {m.fs ? <span className="ml-2 truncate font-mono text-[10px] text-slate-600">{m.fs}</span> : null}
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
                {m.avail_gb != null ? (
                  <p className="m-0 mt-1 font-mono text-[10px] text-slate-600">{formatGb(m.avail_gb)} available</p>
                ) : null}
              </li>
            );
          })}
        </ul>
      )}
    </DashboardPanel>
  );
}
