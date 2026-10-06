import { useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { fetchFleetDiskGrowth } from '../api/client';
import type { FleetDiskGrowthItem } from '../api/types';
import { useAuth } from '../context/AuthContext';

type Filter = 'all' | 'at_risk' | 'growing' | 'stable';

function formatGb(n: number | null | undefined): string {
  if (n == null || Number.isNaN(n)) return '—';
  return n >= 100 ? `${Math.round(n)} GB` : `${n.toFixed(1)} GB`;
}

function formatGrowth(n: number | null | undefined): string {
  if (n == null || Number.isNaN(n)) return '—';
  const sign = n > 0 ? '+' : '';
  return `${sign}${n.toFixed(2)} GB/d`;
}

function formatEta(days: number | null | undefined): string {
  if (days == null || Number.isNaN(days)) return '—';
  if (days < 1) return '< 1 day';
  return `${days.toFixed(1)} days`;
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

function etaClass(item: FleetDiskGrowthItem, alertEta: number): string {
  if (item.trend !== 'growing' || item.days_until_full == null) return 'text-slate-500';
  if (item.days_until_full <= 7) return 'text-red-300';
  if (item.days_until_full <= alertEta) return 'text-amber-300';
  return 'text-slate-200';
}

function matchesFilter(item: FleetDiskGrowthItem, filter: Filter, alertEta: number): boolean {
  if (filter === 'all') return true;
  if (filter === 'growing') return item.trend === 'growing';
  if (filter === 'stable') return item.trend === 'stable' || item.trend === 'shrinking';
  return (
    item.trend === 'growing' &&
    item.days_until_full != null &&
    item.days_until_full <= alertEta
  );
}

export function DiskGrowthPage() {
  const { metricsEnabled } = useAuth();
  const [filter, setFilter] = useState<Filter>('all');
  const [q, setQ] = useState('');

  const { data, error, isLoading, dataUpdatedAt, refetch, isFetching } = useQuery({
    queryKey: ['fleet-disk-growth'],
    queryFn: fetchFleetDiskGrowth,
    enabled: metricsEnabled,
    staleTime: 60_000,
    refetchInterval: 120_000,
  });

  const alertEta = data?.alert_eta_days ?? 14;
  const items = useMemo(() => {
    const list = data?.items ?? [];
    const needle = q.trim().toLowerCase();
    return list.filter((item) => {
      if (!matchesFilter(item, filter, alertEta)) return false;
      if (!needle) return true;
      return (
        item.server_name.toLowerCase().includes(needle) ||
        String(item.mount ?? '')
          .toLowerCase()
          .includes(needle)
      );
    });
  }, [data?.items, filter, q, alertEta]);

  return (
    <div className="page fade-in">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <p className="m-0 text-[11px] font-semibold uppercase tracking-[0.14em] text-amber-500/80">
            Capacity
          </p>
          <h1 className="font-display m-0 mt-1 text-2xl font-semibold tracking-tight text-slate-50">
            Disk growth
          </h1>
          <p className="mt-1.5 max-w-2xl text-sm text-slate-500">
            Predictions from daily mount history (past ~{data?.lookback_days ?? 14} days). Sorted by soonest fill
            risk across your fleet.
          </p>
        </div>
        <button
          type="button"
          onClick={() => void refetch()}
          disabled={isFetching}
          className="rounded-lg border border-[#2a2d33] bg-[#15171a] px-3 py-1.5 text-xs font-medium text-slate-300 hover:border-slate-600 hover:text-slate-100 disabled:opacity-50"
        >
          {isFetching ? 'Refreshing…' : 'Refresh'}
        </button>
      </div>

      {!metricsEnabled ? (
        <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-300">
          Metrics are not enabled on your plan.
        </div>
      ) : null}

      {error ? (
        <div className="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">
          {(error as Error).message}
        </div>
      ) : null}

      {data ? (
        <div className="grid gap-3 sm:grid-cols-3">
          <div className="rounded-xl border border-[#2a2d33] bg-[#111214]/90 px-4 py-3">
            <p className="m-0 text-[10px] uppercase tracking-wider text-slate-600">Servers scanned</p>
            <p className="font-display m-0 mt-1 text-2xl font-semibold text-slate-100">
              {data.servers_scanned}
            </p>
          </div>
          <div className="rounded-xl border border-[#2a2d33] bg-[#111214]/90 px-4 py-3">
            <p className="m-0 text-[10px] uppercase tracking-wider text-slate-600">Mounts tracked</p>
            <p className="font-display m-0 mt-1 text-2xl font-semibold text-slate-100">
              {data.items.length}
            </p>
          </div>
          <div
            className={`rounded-xl border px-4 py-3 ${
              data.at_risk > 0
                ? 'border-amber-500/30 bg-amber-500/5'
                : 'border-[#2a2d33] bg-[#111214]/90'
            }`}
          >
            <p className="m-0 text-[10px] uppercase tracking-wider text-slate-600">
              At risk (≤{data.alert_eta_days}d)
            </p>
            <p
              className={`font-display m-0 mt-1 text-2xl font-semibold ${
                data.at_risk > 0 ? 'text-amber-200' : 'text-slate-100'
              }`}
            >
              {data.at_risk}
            </p>
          </div>
        </div>
      ) : null}

      <div className="flex flex-wrap items-center gap-2">
        {(
          [
            ['all', 'All'],
            ['at_risk', 'At risk'],
            ['growing', 'Growing'],
            ['stable', 'Stable'],
          ] as const
        ).map(([id, label]) => (
          <button
            key={id}
            type="button"
            onClick={() => setFilter(id)}
            className={`rounded-lg px-3 py-1.5 text-xs font-medium transition-colors ${
              filter === id
                ? 'bg-sky-500/15 text-sky-200 ring-1 ring-inset ring-sky-500/30'
                : 'text-slate-500 hover:bg-slate-800 hover:text-slate-200'
            }`}
          >
            {label}
          </button>
        ))}
        <input
          type="search"
          value={q}
          onChange={(e) => setQ(e.target.value)}
          placeholder="Filter server or mount…"
          className="ml-auto min-w-[12rem] rounded-lg border border-[#2a2d33] bg-[#0b0c0e] px-3 py-1.5 text-xs text-slate-200 outline-none placeholder:text-slate-600 focus:border-sky-500/40"
        />
      </div>

      {isLoading ? (
        <div className="space-y-2">
          {Array.from({ length: 6 }).map((_, i) => (
            <div key={i} className="h-12 animate-pulse rounded-lg bg-[#15171a]" />
          ))}
        </div>
      ) : null}

      {data && items.length === 0 ? (
        <div className="panel text-center">
          <p className="font-display m-0 text-lg text-slate-200">No growth data yet</p>
          <p className="mt-2 text-sm text-slate-400">
            Daily mount snapshots build while the scheduler collects metrics. After a few days, predictions appear
            here from past usage.
          </p>
        </div>
      ) : null}

      {items.length > 0 ? (
        <div className="overflow-x-auto rounded-xl border border-[#2a2d33] bg-[#111214]/90">
          <table className="w-full min-w-[720px] text-left text-xs">
            <thead className="border-b border-[#2a2d33] text-[10px] uppercase tracking-wider text-slate-600">
              <tr>
                <th className="px-4 py-3 font-medium">Server</th>
                <th className="px-4 py-3 font-medium">Mount</th>
                <th className="px-4 py-3 font-medium text-right">Used</th>
                <th className="px-4 py-3 font-medium text-right">Growth</th>
                <th className="px-4 py-3 font-medium text-right">Days to full</th>
                <th className="px-4 py-3 font-medium">Trend</th>
                <th className="hidden px-4 py-3 font-medium lg:table-cell">Based on</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#2a2d33]/80">
              {items.map((item) => {
                const href = `/servers/${item.server_public_id || item.server_id}`;
                return (
                  <tr key={`${item.server_id}:${item.mount}`} className="hover:bg-[#15171a]/80">
                    <td className="px-4 py-3">
                      <Link
                        to={href}
                        className="font-medium text-slate-200 no-underline hover:text-sky-300 hover:underline"
                      >
                        {item.server_name}
                      </Link>
                    </td>
                    <td className="px-4 py-3 font-mono text-slate-300">
                      {item.mount}
                      {item.fs ? (
                        <span className="mt-0.5 block truncate text-[10px] text-slate-600">{item.fs}</span>
                      ) : null}
                    </td>
                    <td className="px-4 py-3 text-right font-mono tabular-nums text-slate-400">
                      {formatGb(item.used_gb)}
                      <span className="text-slate-600"> / </span>
                      {formatGb(item.size_gb)}
                      {item.use_percent != null ? (
                        <span className="mt-0.5 block text-[10px] text-slate-600">{item.use_percent}%</span>
                      ) : null}
                    </td>
                    <td className="px-4 py-3 text-right font-mono tabular-nums text-slate-400">
                      {formatGrowth(item.growth_gb_per_day)}
                    </td>
                    <td className={`px-4 py-3 text-right font-mono font-medium tabular-nums ${etaClass(item, alertEta)}`}>
                      {item.trend === 'growing' ? formatEta(item.days_until_full) : '—'}
                      {item.full_at && item.trend === 'growing' ? (
                        <span className="mt-0.5 block text-[10px] font-normal text-slate-600">
                          ~{item.full_at}
                        </span>
                      ) : null}
                    </td>
                    <td className="px-4 py-3">
                      <span
                        className={`text-[10px] uppercase tracking-wider ${
                          item.trend === 'growing'
                            ? 'text-amber-300'
                            : item.trend === 'shrinking'
                              ? 'text-emerald-400'
                              : 'text-slate-500'
                        }`}
                      >
                        {trendLabel(item.trend)}
                      </span>
                      {item.confidence && item.trend !== 'insufficient_data' ? (
                        <span className="ml-1 text-[10px] text-slate-600">· {item.confidence}</span>
                      ) : null}
                    </td>
                    <td className="hidden px-4 py-3 text-slate-500 lg:table-cell">
                      {item.samples != null && item.span_days != null
                        ? `${item.samples} samples · ${item.span_days}d history`
                        : item.message ?? '—'}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      ) : null}

      {dataUpdatedAt ? (
        <p className="m-0 text-[10px] text-slate-600">
          Updated {new Date(dataUpdatedAt).toLocaleString()}
        </p>
      ) : null}
    </div>
  );
}
