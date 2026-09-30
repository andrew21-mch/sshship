import { useQuery } from '@tanstack/react-query';
import { useMemo } from 'react';
import { Link } from 'react-router-dom';
import { fetchUptimeChecks } from '../api/client';
import { DashboardPanel } from '../components/DashboardPanel';
import { RefreshControl } from '../components/RefreshControl';
import { CardSkeleton } from '../components/Skeleton';
import { usePageToolbar } from '../context/ToolbarContext';
import { useRefreshInterval } from '../hooks/useRefreshInterval';

function statusBadge(status: string | undefined, incident: boolean): string {
  if (incident || status === 'down') return 'bg-red-500/15 text-red-300 ring-red-500/30';
  if (status === 'up') return 'bg-emerald-500/15 text-emerald-300 ring-emerald-500/30';
  return 'bg-slate-500/15 text-slate-400 ring-slate-500/30';
}

export function UptimeListPage() {
  const { refreshMs, refreshSec, setRefreshSec } = useRefreshInterval();
  const { data, error, isLoading } = useQuery({
    queryKey: ['uptime'],
    queryFn: fetchUptimeChecks,
    refetchInterval: refreshMs,
  });

  const toolbar = useMemo(
    () => <RefreshControl value={refreshSec} onChange={setRefreshSec} />,
    [refreshSec, setRefreshSec],
  );
  usePageToolbar(toolbar);

  const openIncidents = data?.checks.filter((c) => c.open_incident).length ?? 0;
  const downCount = data?.checks.filter((c) => c.latest?.status === 'down' || c.open_incident).length ?? 0;

  return (
    <div className="page fade-in">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Uptime</h1>
          <p className="mt-1 text-sm text-slate-500">
            {data
              ? `${data.checks.length} check${data.checks.length === 1 ? '' : 's'}${
                  openIncidents ? ` · ${openIncidents} open incident${openIncidents === 1 ? '' : 's'}` : ''
                }`
              : 'HTTP and TCP checks for this workspace'}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <Link
            to="/uptime/incidents"
            className="text-xs font-medium text-sky-400 no-underline hover:text-sky-300 hover:no-underline"
          >
            Incidents →
          </Link>
          <Link to="/uptime/new" className="btn-primary text-xs">
            New check
          </Link>
        </div>
      </div>

      {downCount > 0 ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-200">
          {downCount} check{downCount === 1 ? '' : 's'} currently down or in incident.
          <Link to="/uptime/incidents?status=open" className="ml-2 text-sky-300 hover:text-sky-200">
            View open incidents
          </Link>
        </div>
      ) : null}

      {error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{(error as Error).message}</div>
      ) : null}

      {isLoading ? (
        <div className="grid gap-4 lg:grid-cols-2">
          {Array.from({ length: 4 }).map((_, i) => (
            <CardSkeleton key={i} />
          ))}
        </div>
      ) : null}

      {data?.checks.length ? (
        <div className="grid gap-4 lg:grid-cols-2">
          {data.checks.map((c) => {
            const st = c.latest?.status;
            const incident = Boolean(c.open_incident);
            return (
              <Link key={c.id} to={`/uptime/${c.id}`} className="no-underline hover:no-underline">
                <DashboardPanel
                  title={c.name}
                  subtitle={c.target}
                  accent={st === 'down' || incident ? 'cpu' : 'ram'}
                  className="transition-shadow hover:ring-1 hover:ring-sky-500/20"
                >
                  <div className="flex flex-wrap items-center gap-2">
                    <span
                      className={`inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider ring-1 ring-inset ${statusBadge(st, incident)}`}
                    >
                      {incident ? 'Incident' : st ?? 'unknown'}
                    </span>
                    {!c.enabled ? (
                      <span className="text-[10px] uppercase tracking-wider text-slate-600">Disabled</span>
                    ) : null}
                    <span className="font-mono text-xs text-slate-500">{c.type}</span>
                  </div>
                  <div className="mt-3 flex flex-wrap gap-4 text-xs text-slate-500">
                    {c.latest?.latency_ms != null ? (
                      <span>
                        Latency{' '}
                        <span className="font-mono text-slate-300">{c.latest.latency_ms} ms</span>
                      </span>
                    ) : null}
                    {c.server ? <span>Server {c.server.name}</span> : null}
                    <span>Every {c.interval_seconds}s</span>
                  </div>
                </DashboardPanel>
              </Link>
            );
          })}
        </div>
      ) : null}

      {data && !data.checks.length ? (
        <DashboardPanel title="No checks yet" subtitle="Create your first HTTP or TCP probe">
          <p className="m-0 mb-4 text-sm text-slate-400">
            Track public endpoints and server ports from Observatory — no need to leave for the dashboard.
          </p>
          <Link to="/uptime/new" className="btn-primary inline-flex text-xs">
            New check
          </Link>
        </DashboardPanel>
      ) : null}
    </div>
  );
}
