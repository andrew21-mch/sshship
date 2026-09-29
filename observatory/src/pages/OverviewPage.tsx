import { useQuery } from '@tanstack/react-query';
import { useMemo } from 'react';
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
  const { data, error, isLoading, isFetching, dataUpdatedAt } = useQuery({
    queryKey: ['overview'],
    queryFn: fetchOverview,
    refetchInterval: refreshMs,
  });

  const toolbar = useMemo(
    () => <RefreshControl value={refreshSec} onChange={setRefreshSec} />,
    [refreshSec, setRefreshSec],
  );
  usePageToolbar(toolbar);

  return (
    <div className="page fade-in">
      <div>
        <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Overview</h1>
        <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-500">
          All servers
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
            {data.servers.map((s) => (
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
    </div>
  );
}
