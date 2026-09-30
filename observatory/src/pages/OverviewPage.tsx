import { useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { fetchOverview, fetchRecentAlerts } from '../api/client';
import { AlertsPanel } from '../components/AlertsPanel';
import { FleetHealthStrip } from '../components/FleetHealthStrip';
import { LastUpdated } from '../components/LastUpdated';
import { RefreshControl } from '../components/RefreshControl';
import { ServerOverviewCard } from '../components/ServerOverviewCard';
import { CardSkeleton } from '../components/Skeleton';
import { useAuth } from '../context/AuthContext';
import { usePageToolbar } from '../context/ToolbarContext';
import { useRefreshInterval } from '../hooks/useRefreshInterval';

export function OverviewPage() {
  const { metricsEnabled } = useAuth();
  const { refreshMs, refreshSec, setRefreshSec } = useRefreshInterval();
  const [groupId, setGroupId] = useState<number | 'all' | 'ungrouped'>('all');

  const { data, error, isLoading, isFetching, dataUpdatedAt } = useQuery({
    queryKey: ['overview'],
    queryFn: fetchOverview,
    refetchInterval: refreshMs,
  });

  const alerts = useQuery({
    queryKey: ['alerts', 'recent', 20],
    queryFn: () => fetchRecentAlerts(20),
    staleTime: 30_000,
  });

  const groups = data?.groups ?? [];
  const filteredServers = useMemo(() => {
    const servers = data?.servers ?? [];
    if (groupId === 'all') return servers;
    if (groupId === 'ungrouped') return servers.filter((s) => !s.group);
    return servers.filter((s) => s.group?.id === groupId);
  }, [data?.servers, groupId]);

  const unreadAlerts = (alerts.data?.alerts ?? []).filter((a) => !a.read_at).length;

  const toolbar = useMemo(
    () => (
      <div className="flex flex-wrap items-center gap-2">
        {groups.length > 0 || (data?.servers.some((s) => s.group) ?? false) ? (
          <label className="inline-flex items-center gap-1.5">
            <span className="hidden text-[11px] uppercase tracking-wide text-slate-600 sm:inline">Group</span>
            <select
              className="field !w-auto !min-w-[8rem] !py-1 !text-xs"
              value={String(groupId)}
              onChange={(e) => {
                const v = e.target.value;
                if (v === 'all' || v === 'ungrouped') setGroupId(v);
                else setGroupId(Number(v));
              }}
              aria-label="Server group"
            >
              <option value="all">All groups</option>
              <option value="ungrouped">Ungrouped</option>
              {groups.map((g) => (
                <option key={g.id} value={g.id}>
                  {g.name}
                </option>
              ))}
            </select>
          </label>
        ) : null}
        <RefreshControl value={refreshSec} onChange={setRefreshSec} />
      </div>
    ),
    [groups, groupId, data?.servers, refreshSec, setRefreshSec],
  );
  usePageToolbar(toolbar);

  const scopeLabel =
    groupId === 'all'
      ? 'All servers'
      : groupId === 'ungrouped'
        ? 'Ungrouped servers'
        : (groups.find((g) => g.id === groupId)?.name ?? 'Filtered');

  return (
    <div className="page fade-in">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <p className="m-0 text-[11px] font-semibold uppercase tracking-[0.14em] text-sky-500/80">Observatory</p>
          <h1 className="font-display m-0 mt-1 text-2xl font-semibold tracking-tight text-slate-50 sm:text-3xl">
            Fleet overview
          </h1>
          <p className="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-500">
            <span>{scopeLabel}</span>
            <LastUpdated dataUpdatedAt={dataUpdatedAt} isFetching={isFetching && !isLoading} />
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Link to="/uptime/incidents" className="btn-secondary-sm no-underline hover:no-underline">
            Incidents
          </Link>
          <Link to="/dashboards" className="btn-secondary-sm no-underline hover:no-underline">
            Dashboards
          </Link>
          <Link to="/servers" className="btn-primary-sm no-underline hover:no-underline">
            All servers
          </Link>
        </div>
      </div>

      {!metricsEnabled ? (
        <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300">
          Metrics are not enabled on your plan. Upgrade in the main sshship dashboard to use Observatory.
        </div>
      ) : null}

      {error ? (
        <div className="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
          {(error as Error).message}
        </div>
      ) : null}

      {data ? <FleetHealthStrip servers={filteredServers} alertCount={unreadAlerts} /> : null}

      {isLoading ? (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {Array.from({ length: 3 }).map((_, i) => (
            <CardSkeleton key={i} />
          ))}
        </div>
      ) : null}

      {data ? (
        <div className="grid gap-5 xl:grid-cols-3">
          <div className="grid gap-4 sm:grid-cols-2 xl:col-span-2 xl:grid-cols-2">
            {filteredServers.map((s, i) => (
              <ServerOverviewCard key={s.id} server={s} index={i} />
            ))}
          </div>
          <div className="xl:sticky xl:top-4 xl:self-start">
            <AlertsPanel compact />
          </div>
        </div>
      ) : null}

      {data && !data.servers.length ? (
        <div className="panel text-center">
          <p className="font-display m-0 text-lg text-slate-200">No servers yet</p>
          <p className="mt-2 text-sm text-slate-500">Add a server in the main dashboard, then come back for live metrics.</p>
        </div>
      ) : null}

      {data && data.servers.length > 0 && filteredServers.length === 0 ? (
        <div className="panel">
          <p className="m-0 text-sm text-slate-400">No servers in this group.</p>
        </div>
      ) : null}
    </div>
  );
}
