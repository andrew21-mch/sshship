import { useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { fetchOverview } from '../api/client';
import { LastUpdated } from '../components/LastUpdated';
import { RefreshControl } from '../components/RefreshControl';
import { AlertsPanel } from '../components/AlertsPanel';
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

  const groups = data?.groups ?? [];
  const filteredServers = useMemo(() => {
    const servers = data?.servers ?? [];
    if (groupId === 'all') return servers;
    if (groupId === 'ungrouped') return servers.filter((s) => !s.group);
    return servers.filter((s) => s.group?.id === groupId);
  }, [data?.servers, groupId]);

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

  return (
    <div className="page fade-in">
      <div>
        <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Overview</h1>
        <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-500">
          {groupId === 'all'
            ? 'All servers'
            : groupId === 'ungrouped'
              ? 'Ungrouped servers'
              : groups.find((g) => g.id === groupId)?.name ?? 'Filtered'}
          <LastUpdated dataUpdatedAt={dataUpdatedAt} isFetching={isFetching && !isLoading} />
        </p>
      </div>

      {!metricsEnabled ? (
        <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300">
          Metrics are not enabled on your plan. Upgrade in the main sshship dashboard to use Observatory.
        </div>
      ) : null}

      {error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{(error as Error).message}</div>
      ) : null}

      {isLoading ? (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {Array.from({ length: 3 }).map((_, i) => (
            <CardSkeleton key={i} />
          ))}
        </div>
      ) : null}

      {data ? (
        <div className="grid gap-4 xl:grid-cols-3">
          <div className="grid gap-4 sm:grid-cols-2 xl:col-span-2 xl:grid-cols-2">
            {filteredServers.map((s) => (
              <ServerOverviewCard key={s.id} server={s} />
            ))}
          </div>
          <AlertsPanel compact />
        </div>
      ) : null}

      {data && !data.servers.length ? (
        <div className="panel">
          <p className="m-0 text-sm text-slate-400">No servers in this workspace. Add one in the main dashboard first.</p>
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
