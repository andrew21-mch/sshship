import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { deleteUptimeCheck, fetchUptimeCheck } from '../api/client';
import { DashboardPanel } from '../components/DashboardPanel';
import { RefreshControl } from '../components/RefreshControl';
import { StatPanel } from '../components/StatPanel';
import { StatRowSkeleton } from '../components/Skeleton';
import { UptimeLatencyChart } from '../components/UptimeLatencyChart';
import { UptimeStatusBar } from '../components/UptimeStatusBar';
import { usePageToolbar } from '../context/ToolbarContext';
import { useRefreshInterval } from '../hooks/useRefreshInterval';
import { useMemo, useState } from 'react';
import { ApiError } from '../api/errors';

export function UptimeDetailPage() {
  const { checkId } = useParams();
  const id = Number(checkId);
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const { refreshMs, refreshSec, setRefreshSec } = useRefreshInterval();
  const [deleteError, setDeleteError] = useState<string | null>(null);

  const { data, error, isLoading } = useQuery({
    queryKey: ['uptime', id],
    queryFn: () => fetchUptimeCheck(id),
    enabled: Number.isFinite(id) && id > 0,
    refetchInterval: refreshMs,
  });

  const deleteMutation = useMutation({
    mutationFn: () => deleteUptimeCheck(id),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['uptime'] });
      navigate('/uptime');
    },
    onError: (err) => {
      setDeleteError(err instanceof ApiError ? err.message : (err as Error).message);
    },
  });

  const toolbar = useMemo(
    () => <RefreshControl value={refreshSec} onChange={setRefreshSec} />,
    [refreshSec, setRefreshSec],
  );
  usePageToolbar(toolbar);

  if (!Number.isFinite(id) || id <= 0) {
    return <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">Invalid check id.</div>;
  }

  const check = data?.check;
  const latest = data?.recent_results?.[0];

  return (
    <div className="page fade-in space-y-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <Link to="/uptime" className="text-xs font-medium text-sky-400 no-underline hover:text-sky-300">
            ← Checks
          </Link>
          <h1 className="font-display m-0 mt-1 text-xl font-semibold text-slate-50">{check?.name ?? `Check #${id}`}</h1>
          {check ? (
            <p className="mt-1 font-mono text-xs text-slate-500">
              {check.target} · {check.type.toUpperCase()}
              {check.vantage && check.vantage !== 'auto' ? ` · ${check.vantage}` : ''}
              {check.server ? ` · ${check.server.name}` : ''}
              {!check.enabled ? ' · disabled' : ''}
            </p>
          ) : null}
          {check?.type === 'heartbeat' && check.heartbeat_url ? (
            <p className="mt-2 break-all font-mono text-xs text-sky-400/90">{check.heartbeat_url}</p>
          ) : null}
        </div>
        <div className="flex flex-wrap gap-2">
          <Link to={`/uptime/${id}/edit`} className="btn-secondary text-xs">
            Edit
          </Link>
          <button
            type="button"
            className="btn-secondary text-xs text-red-300 hover:text-red-200"
            disabled={deleteMutation.isPending}
            onClick={() => {
              if (window.confirm(`Delete uptime check “${check?.name ?? id}”?`)) {
                setDeleteError(null);
                deleteMutation.mutate();
              }
            }}
          >
            {deleteMutation.isPending ? 'Deleting…' : 'Delete'}
          </button>
        </div>
      </div>

      {deleteError ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{deleteError}</div>
      ) : null}

      {error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{(error as Error).message}</div>
      ) : null}

      {isLoading ? <StatRowSkeleton /> : null}

      {latest && check ? (
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
          <StatPanel
            title="Status"
            value={check.open_incident ? 'DOWN' : (latest.status === 'up' ? 'UP' : latest.status.toUpperCase())}
            accent={latest.status === 'up' && !check.open_incident ? 'cpu' : 'disk'}
            thresholdPct={latest.status === 'up' ? 20 : 90}
          />
          <StatPanel
            title="Latency"
            value={latest.latency_ms ?? '—'}
            unit={latest.latency_ms != null ? 'ms' : undefined}
            accent="ram"
          />
          <StatPanel
            title="HTTP"
            value={latest.http_status ?? '—'}
            accent="neutral"
            subtitle={check.expected_status ? `expect ${check.expected_status}` : undefined}
          />
          <StatPanel
            title="Interval"
            value={check.interval_seconds}
            unit="s"
            accent="neutral"
            subtitle={`timeout ${check.timeout_seconds}s`}
          />
        </div>
      ) : null}

      {data ? (
        <>
          <DashboardPanel title="24h availability" subtitle="Green = up · Red = down" accent="cpu">
            <UptimeStatusBar
              buckets={data.history_24h.buckets}
              bucketMinutes={data.history_24h.bucket_minutes}
              since={data.history_24h.since}
            />
          </DashboardPanel>

          <UptimeLatencyChart
            since={data.latency_24h.since}
            bucketMinutes={data.latency_24h.bucket_minutes}
            buckets={data.latency_24h.buckets}
          />

          {check?.open_incident ? (
            <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-200">
              Open incident since {new Date(check.open_incident.started_at).toLocaleString()}
              {check.open_incident.last_error_message ? (
                <span className="mt-1 block font-mono text-xs text-red-300/80">{check.open_incident.last_error_message}</span>
              ) : null}
              <Link to="/uptime/incidents?status=open" className="mt-2 inline-block text-xs text-sky-300 hover:text-sky-200">
                All open incidents →
              </Link>
            </div>
          ) : null}

          <DashboardPanel title="Recent probes" subtitle="Last 30 results" accent="neutral">
            <div className="overflow-x-auto">
              <table className="w-full min-w-[480px] text-left text-xs text-slate-400">
                <thead>
                  <tr className="border-b border-[#2a2d33] text-[10px] uppercase tracking-wider text-slate-600">
                    <th className="py-2 pr-3 font-semibold">Time</th>
                    <th className="py-2 pr-3 font-semibold">Status</th>
                    <th className="py-2 pr-3 font-semibold">Latency</th>
                    <th className="py-2 font-semibold">Detail</th>
                  </tr>
                </thead>
                <tbody>
                  {data.recent_results.map((r, i) => (
                    <tr key={i} className="border-b border-[#2a2d33]/60">
                      <td className="py-2 pr-3 font-mono text-slate-500">{new Date(r.checked_at).toLocaleString()}</td>
                      <td className={`py-2 pr-3 ${r.status === 'up' ? 'text-emerald-400' : 'text-red-400'}`}>{r.status}</td>
                      <td className="py-2 pr-3 font-mono">{r.latency_ms ?? '—'}</td>
                      <td className="py-2 text-slate-500">{r.error_message ?? r.http_status ?? '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </DashboardPanel>
        </>
      ) : null}
    </div>
  );
}
