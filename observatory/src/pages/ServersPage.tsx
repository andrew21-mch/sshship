import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { fetchOverview } from '../api/client';
import { ServerOverviewCard } from '../components/ServerOverviewCard';
import { CardSkeleton } from '../components/Skeleton';
import { useAuth } from '../context/AuthContext';

export function ServersPage() {
  const { metricsEnabled } = useAuth();
  const { data, error, isLoading } = useQuery({
    queryKey: ['overview'],
    queryFn: fetchOverview,
  });

  return (
    <div className="page fade-in">
      <div>
        <h1 className="font-display m-0 text-xl font-semibold text-slate-50">Servers</h1>
        <p className="mt-1 text-sm text-slate-500">Jump to per-server metrics dashboards</p>
      </div>

      {!metricsEnabled ? (
        <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300">
          Metrics are not enabled on your plan.
        </div>
      ) : null}

      {error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{(error as Error).message}</div>
      ) : null}

      {isLoading ? (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {Array.from({ length: 6 }).map((_, i) => (
            <CardSkeleton key={i} />
          ))}
        </div>
      ) : null}

      {data ? (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {data.servers.map((s) => (
            <ServerOverviewCard key={s.id} server={s} />
          ))}
        </div>
      ) : null}

      {data && !data.servers.length ? (
        <div className="panel">
          <p className="m-0 text-sm text-slate-400">
            No servers yet.{' '}
            <Link to="/" className="text-sky-400 no-underline hover:underline">
              Overview
            </Link>
          </p>
        </div>
      ) : null}
    </div>
  );
}
