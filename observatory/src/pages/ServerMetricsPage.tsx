import { useQuery } from '@tanstack/react-query';
import { useEffect, useMemo, useState } from 'react';
import { useParams, useSearchParams } from 'react-router-dom';
import { fetchOverview, fetchServerAnnotations, fetchServerMetrics } from '../api/client';
import type { MetricRange } from '../api/types';
import { AlertsPanel } from '../components/AlertsPanel';
import { FilesystemPanel } from '../components/FilesystemPanel';
import { LastUpdated } from '../components/LastUpdated';
import { MetricChart } from '../components/MetricChart';
import { MiniSparkline } from '../components/MiniSparkline';
import { ServerRuntimePanels } from '../components/ServerRuntimePanels';
import { StatPanel } from '../components/StatPanel';
import { StatRowSkeleton } from '../components/Skeleton';
import { VariablesBar } from '../components/VariablesBar';
import { usePageToolbar } from '../context/ToolbarContext';
import { useRefreshInterval, type RefreshChoice } from '../hooks/useRefreshInterval';
import { downloadMetricsCsv } from '../lib/export';
import { rememberLastServerId } from '../lib/lastServer';

const RANGES: MetricRange[] = ['1h', '6h', '24h', '7d', '30d'];

function parseLoad(load: string | null | undefined): number | null {
  if (!load) return null;
  const first = load.split(/\s+/)[0];
  const n = Number(first);
  return Number.isFinite(n) ? n : null;
}

function parseRange(raw: string | null): MetricRange | null {
  if (!raw) return null;
  return RANGES.includes(raw as MetricRange) ? (raw as MetricRange) : null;
}

export function ServerMetricsPage() {
  const { serverId } = useParams();
  const id = Number(serverId);
  const [searchParams, setSearchParams] = useSearchParams();
  const initialRange = parseRange(searchParams.get('range')) ?? '1h';
  const [range, setRange] = useState<MetricRange>(initialRange);
  const { refreshMs, refreshSec, setRefreshSec } = useRefreshInterval();

  useEffect(() => {
    if (Number.isFinite(id) && id > 0) rememberLastServerId(id);
  }, [id]);

  useEffect(() => {
    const fromUrl = parseRange(searchParams.get('range'));
    if (fromUrl && fromUrl !== range) setRange(fromUrl);
    const refreshRaw = searchParams.get('refresh');
    if (refreshRaw != null && refreshRaw !== '') {
      const n = Number(refreshRaw);
      if ([0, 15, 30, 60].includes(n) && n !== refreshSec) setRefreshSec(n as RefreshChoice);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [searchParams]);

  const syncParams = (nextRange: MetricRange, nextRefresh: RefreshChoice) => {
    const nextParams = new URLSearchParams(searchParams);
    nextParams.set('range', nextRange);
    nextParams.set('refresh', String(nextRefresh));
    setSearchParams(nextParams, { replace: true });
  };

  const onRangeChange = (next: MetricRange) => {
    setRange(next);
    syncParams(next, refreshSec);
  };

  const onRefreshChange = (sec: RefreshChoice) => {
    setRefreshSec(sec);
    syncParams(range, sec);
  };

  const overview = useQuery({
    queryKey: ['overview'],
    queryFn: fetchOverview,
  });

  const server = overview.data?.servers.find((s) => s.id === id);

  const liveRange = range === '1h' || range === '6h';

  const metrics = useQuery({
    queryKey: ['metrics', id, range],
    queryFn: () => fetchServerMetrics(id, range),
    enabled: Number.isFinite(id) && id > 0,
    refetchInterval: liveRange ? refreshMs : false,
  });

  const annotations = useQuery({
    queryKey: ['annotations', id, range],
    queryFn: () => fetchServerAnnotations(id, range),
    enabled: Number.isFinite(id) && id > 0,
    staleTime: 30_000,
    refetchInterval: liveRange ? (typeof refreshMs === 'number' ? Math.max(refreshMs, 60_000) : 60_000) : false,
  });

  const latest = useMemo(() => {
    const points = metrics.data?.points ?? [];
    return points.length ? points[points.length - 1] : null;
  }, [metrics.data]);

  const chartAnnotations = annotations.data?.annotations ?? [];

  const toolbar = useMemo(
    () => (
      <VariablesBar
        serverId={id}
        showServerPicker
        range={range}
        onRangeChange={onRangeChange}
        refreshSec={refreshSec}
        onRefreshChange={onRefreshChange}
        showRefresh={liveRange}
        extra={
          metrics.data?.points.length ? (
            <button
              type="button"
              className="rounded-lg px-2.5 py-1.5 text-xs font-medium text-slate-500 transition-colors hover:bg-[#15171a] hover:text-sky-300"
              onClick={() =>
                downloadMetricsCsv(metrics.data!.points, { serverId: id, range })
              }
            >
              CSV
            </button>
          ) : null
        }
      />
    ),
    [id, range, refreshSec, liveRange, metrics.data],
  );
  usePageToolbar(toolbar);

  if (!Number.isFinite(id) || id <= 0) {
    return <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">Invalid server id.</div>;
  }

  const loadVal = latest ? parseLoad(latest.load) : null;
  const resolution = metrics.data?.resolution ?? '…';

  return (
    <div className="page fade-in">
      <div>
        <h1 className="font-display m-0 text-xl font-semibold text-slate-50">{server?.name ?? `Server #${id}`}</h1>
        {server ? (
          <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-500">
            <span className="font-mono text-xs text-slate-600">
              {server.host}:{server.port}
            </span>
            {liveRange ? <LastUpdated dataUpdatedAt={metrics.dataUpdatedAt} isFetching={metrics.isFetching && !metrics.isLoading} /> : null}
          </p>
        ) : null}
      </div>

      {metrics.error ? (
        <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-300">{(metrics.error as Error).message}</div>
      ) : null}

      {metrics.isLoading ? (
        <StatRowSkeleton />
      ) : latest ? (
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
          <StatPanel
            title="CPU"
            value={latest.cpu}
            unit="%"
            accent="cpu"
            thresholdPct={latest.cpu}
            deltaLabel="Utilization"
            sparkline={<MiniSparkline points={(metrics.data?.points ?? []).slice(-48)} metric="cpu" height={48} />}
          />
          <StatPanel
            title="Memory"
            value={latest.ram_pct}
            unit="%"
            accent="ram"
            thresholdPct={latest.ram_pct}
            deltaLabel="RAM used"
            sparkline={<MiniSparkline points={(metrics.data?.points ?? []).slice(-48)} metric="ram" height={48} />}
          />
          <StatPanel
            title="Disk"
            value={latest.disk_pct}
            unit="%"
            accent="disk"
            thresholdPct={latest.disk_pct}
            deltaLabel="Root volume"
            sparkline={<MiniSparkline points={(metrics.data?.points ?? []).slice(-48)} metric="disk" height={48} />}
          />
          <StatPanel
            title="Load"
            value={loadVal ?? latest.load ?? '—'}
            unit={loadVal != null ? '' : undefined}
            accent="neutral"
            subtitle="1m · 5m · 15m"
            deltaLabel={latest.load ? `avg ${latest.load}` : 'No load data'}
          />
        </div>
      ) : null}

      <AlertsPanel serverId={id} compact />

      <FilesystemPanel serverId={id} refreshMs={liveRange ? refreshMs : false} />

      {annotations.isFetched && chartAnnotations.length === 0 && (metrics.data?.points.length ?? 0) > 0 ? (
        <p className="m-0 text-xs text-slate-600">
          No deploy or alert markers in this {range} window — try a longer range, or trigger a deploy / threshold alert.
        </p>
      ) : null}

      <div className="space-y-4">
        <MetricChart
          title="Utilization"
          subtitle={`${resolution} · ${range}`}
          points={metrics.data?.points ?? []}
          series="utilization"
          annotations={chartAnnotations}
          loading={metrics.isLoading}
          enableDataZoom
          enableToolbox
          enableFullscreen
          accent="cpu"
        />
        <MetricChart
          title="Network & disk I/O"
          subtitle="KB/s"
          points={metrics.data?.points ?? []}
          series="io"
          annotations={chartAnnotations}
          loading={metrics.isLoading}
          enableDataZoom
          enableToolbox
          enableFullscreen
          accent="io"
        />
      </div>

      {metrics.data ? (
        <p className="font-mono text-xs text-slate-600">
          {metrics.data.points.length} points · {new Date(metrics.data.from).toLocaleString()} →{' '}
          {new Date(metrics.data.to).toLocaleString()}
        </p>
      ) : null}

      <ServerRuntimePanels serverId={id} refreshMs={liveRange ? refreshMs : false} />
    </div>
  );
}
