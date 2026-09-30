import { useQuery } from '@tanstack/react-query';
import { useEffect, useMemo, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { fetchUptimeIncidents } from '../api/client';
import { DashboardPanel } from '../components/DashboardPanel';
import { RefreshControl } from '../components/RefreshControl';
import { CardSkeleton } from '../components/Skeleton';
import { usePageToolbar } from '../context/ToolbarContext';
import { useRefreshInterval } from '../hooks/useRefreshInterval';

type StatusFilter = 'all' | 'open' | 'resolved';

function formatDuration(seconds: number | null): string {
  if (seconds == null) return '—';
  if (seconds < 60) return `${seconds}s`;
  if (seconds < 3600) return `${Math.round(seconds / 60)}m`;
  const h = Math.floor(seconds / 3600);
  const m = Math.round((seconds % 3600) / 60);
  return m > 0 ? `${h}h ${m}m` : `${h}h`;
}

function formatWhen(iso: string | null): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString(undefined, {
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

export function UptimeIncidentsPage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const statusFromQs = searchParams.get('status');
  const initial: StatusFilter =
    statusFromQs === 'open' || statusFromQs === 'resolved' || statusFromQs === 'all' ? statusFromQs : 'all';
  const [status, setStatus] = useState<StatusFilter>(initial);
  const { refreshMs, refreshSec, setRefreshSec } = useRefreshInterval();

  useEffect(() => {
    if (status === 'all') {
      if (searchParams.has('status')) {
        searchParams.delete('status');
        setSearchParams(searchParams, { replace: true });
      }
      return;
    }
    if (searchParams.get('status') !== status) {
      setSearchParams({ status }, { replace: true });
    }
  }, [status, searchParams, setSearchParams]);

  const { data, error, isLoading } = useQuery({
    queryKey: ['uptime-incidents', status],
    queryFn: () => fetchUptimeIncidents(status),
    refetchInterval: refreshMs,
  });

  const toolbar = useMemo(
    () => (
      <div className="flex flex-wrap items-center gap-2">
        <div className="inline-flex rounded-md border border-[#2a2d33] bg-[#0b0c0e]/90 p-0.5">
          {(['all', 'open', 'resolved'] as const).map((s) => (
            <button
              key={s}
              type="button"
              className={`rounded px-2 py-1 text-xs font-medium capitalize transition-colors ${
                status === s
                  ? 'bg-[#1f2937] text-sky-300 ring-1 ring-sky-500/20'
                  : 'text-slate-500 hover:bg-[#15171a] hover:text-slate-300'
              }`}
              onClick={() => setStatus(s)}
            >
              {s}
            </button>
          ))}
        </div>
        <RefreshControl value={refreshSec} onChange={setRefreshSec} />
      </div>
    ),
    [status, refreshSec, setRefreshSec],
  );
  usePageToolbar(toolbar);

  const incidents = data?.incidents ?? [];
  const openCount = incidents.filter((i) => i.status === 'open').length;

  return (
    <div className="page fade-in">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Incidents</h1>
          <p className="mt-1 text-sm text-slate-500">
            {status === 'open' && openCount
              ? `${openCount} open right now`
              : 'Open and resolved uptime incidents with duration'}
          </p>
        </div>
        <Link to="/uptime" className="text-xs font-medium text-sky-400 no-underline hover:text-sky-300 hover:no-underline">
          ← Checks
        </Link>
      </div>

      {error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
          {(error as Error).message}
        </div>
      ) : null}

      {isLoading ? (
        <div className="grid gap-3">
          {Array.from({ length: 3 }).map((_, i) => (
            <CardSkeleton key={i} />
          ))}
        </div>
      ) : null}

      {!isLoading && incidents.length === 0 ? (
        <DashboardPanel title="Incidents" accent="neutral">
          <p className="m-0 text-sm text-slate-500">
            {status === 'open' ? 'No open incidents — all clear.' : 'No incidents in this filter.'}
          </p>
        </DashboardPanel>
      ) : null}

      {incidents.length > 0 ? (
        <DashboardPanel title={`${incidents.length} incident${incidents.length === 1 ? '' : 's'}`} accent="disk" noPadding>
          <div className="observatory-scroll overflow-x-auto">
            <table className="w-full min-w-[640px] border-collapse text-left text-xs">
              <thead>
                <tr className="border-b border-slate-800 text-[10px] uppercase tracking-wide text-slate-500">
                  <th className="px-3 py-2 font-medium">Check</th>
                  <th className="px-3 py-2 font-medium">Status</th>
                  <th className="px-3 py-2 font-medium">Started</th>
                  <th className="px-3 py-2 font-medium">Duration</th>
                  <th className="px-3 py-2 font-medium">Error</th>
                </tr>
              </thead>
              <tbody>
                {incidents.map((inc) => (
                  <tr
                    key={inc.id}
                    className={`border-b border-slate-800/60 ${inc.status === 'open' ? 'bg-red-500/[0.03]' : ''}`}
                  >
                    <td className="px-3 py-2">
                      {inc.check ? (
                        <Link
                          to={`/uptime/${inc.check.id}`}
                          className="font-medium text-slate-200 no-underline hover:text-sky-300 hover:no-underline"
                        >
                          {inc.check.name}
                        </Link>
                      ) : (
                        '—'
                      )}
                      {inc.check?.target ? (
                        <div className="font-mono text-[10px] text-slate-600">{inc.check.target}</div>
                      ) : null}
                    </td>
                    <td className="px-3 py-2">
                      <span
                        className={`inline-flex rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide ${
                          inc.status === 'open'
                            ? 'bg-red-500/15 text-red-300'
                            : 'bg-emerald-500/15 text-emerald-300'
                        }`}
                      >
                        {inc.status}
                      </span>
                    </td>
                    <td className="px-3 py-2 font-mono text-slate-400">{formatWhen(inc.started_at)}</td>
                    <td className="px-3 py-2 font-mono text-slate-300">{formatDuration(inc.duration_seconds)}</td>
                    <td className="max-w-[220px] truncate px-3 py-2 text-slate-500" title={inc.last_error_message ?? ''}>
                      {inc.last_error_message ?? '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </DashboardPanel>
      ) : null}
    </div>
  );
}
